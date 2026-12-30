<?php

declare(strict_types=1);

namespace App\FamilySays;

use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\HospitalApp\AppRules;
use App\Identity\Account;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Support\Asker;
use App\Support\HelpDesk;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Families say how it was. The centre looks, answers, and asks HQ when the program has to change.
 * The words of a family never leave the centre: what goes to HQ, a person writes anew, without a name.
 */
final readonly class SayDesk
{
    public const string UPDATE = 'family-says';

    public function __construct(private Updates $updates, private SayRules $rules, private ActivityLog $log, private HelpDesk $help, private CentreContext $context, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{about: string, hard: int, words: string, name: ?string, key: string}  $said */
    public function tell(array $said, string $link): void
    {
        $this->alone(function () use ($said, $link): void {
            if (FamilySay::query()->where('key', $said['key'])->exists()) {
                return;
            }

            FamilySay::query()->where('link_id', $link)->where('created_at', '>', now()->subDay())->count() < $this->rules->number('mostEachDay') || throw new Refusal('You have told us a lot today. Thank you. Please go on tomorrow, or talk with somebody at the centre.');
            FamilySay::create([...$said, 'link_id' => $link]);
        });
    }

    /** Somebody without a phone says it to a person here. */
    public function wrote(string $about, int $hard, string $words, ?string $name, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($about, $hard, $words, $name, $key, $me): void {
            if (FamilySay::query()->where('key', $key)->exists()) {
                return;
            }

            FamilySay::create(['about' => $about, 'hard' => $hard, 'words' => $words, 'name' => $name, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'says.wrote', []);
        });
    }

    public function look(string $id, string $key, StaffMember $me): void
    {
        $this->line($id, ['kind' => 'look', 'key' => $key], $me, 'says.look');
    }

    /** @return bool A message has gone out */
    public function answer(string $id, string $words, string $key, StaffMember $me, Centre $centre): bool
    {
        $say = $this->line($id, ['kind' => 'answer', 'words' => $words, 'key' => $key], $me, 'says.answered');

        // A message stands in the file of the patient. Without a name it would tell everybody here who wrote it.
        if ($say?->link_id === null || $say->name === null || ! $this->updates->has(AppRules::UPDATE, $centre)) {
            return false;
        }

        $patient = Patient::query()->find(CareLink::query()->find($say->link_id)?->patient_id);

        try {
            $patient !== null && $this->messenger->toPatient('says_answer', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.says')], $patient);

            return $patient !== null;
        } catch (Refusal) {
            return false;
        }
    }

    public function toHq(string $id, string $words, string $key, Centre $centre, Account $account, StaffMember $me): void
    {
        $this->alone(function () use ($id, $words, $key, $centre, $account, $me): void {
            $say = FamilySay::query()->with('lines')->findOrFail($id);

            if ($say->lines->contains(fn (FamilySayLine $l): bool => $l->kind === 'hq')) {
                return;
            }

            $say->answer() === null || throw new Refusal('This is answered already.');
            $say->name !== null && self::hasName($words, $say->name) && throw new Refusal('The name of this person stands in it. HQ must not get it. Take it out.');
            $question = $this->help->ask(new Asker('centre', $account, $me->name, $centre->id), 'broken', $words, false, null);
            FamilySayLine::create(['say_id' => $say->id, 'kind' => 'hq', 'words' => $words, 'help_id' => $question->id, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'says.hq', ['number' => (string) $question->number]);
        });
    }

    /** A whole word of the name, also in small letters. */
    private static function hasName(string $words, string $name): bool
    {
        $parts = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($name)) ?: [], fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, ['parent', 'mother', 'father', 'the', 'son', 'daughter'], true));

        return array_intersect($parts, preg_split('/[^\p{L}]+/u', mb_strtolower($words)) ?: []) !== [];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return ?FamilySay Null: it stands there already
     */
    private function line(string $id, array $line, StaffMember $me, string $action): ?FamilySay
    {
        $done = null;
        $this->alone(function () use ($id, $line, $me, $action, &$done): void {
            $say = FamilySay::query()->with('lines')->findOrFail($id);

            if (FamilySayLine::query()->where('key', $line['key'])->exists() || ($line['kind'] === 'look' && $say->lines->isNotEmpty())) {
                return;
            }

            $say->answer() === null || throw new Refusal('Somebody has answered this already. Load the page again.');
            FamilySayLine::create([...$line, 'say_id' => $say->id, 'made_by' => $me->id]);
            $this->log->centre($me, $action, []);
            $done = $say;
        });

        return $done;
    }

    /** @param  Closure(): void  $work */
    private function alone(Closure $work): void
    {
        DB::transaction(function () use ($work): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['says:'.$this->context->requireCentreId()]);
            $work();
        });
    }
}
