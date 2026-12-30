<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Support\Collection;

/**
 * The page of one patient: written, signed, said back, and asked about. Nothing here keeps anybody in hospital, and nothing gives points.
 *
 * @phpstan-import-type Line from HomeText
 */
final readonly class HomeDesk
{
    public const string UPDATE = 'going-home';

    public function __construct(private WardBook $book, private Updates $updates, private HomeRules $rules, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  list<Line>  $lines */
    public function write(string $stayId, ?string $sheet, array $lines, ?string $asksUntil, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $sheet, $lines, $asksUntil, $key, $me): void {
            $stay = Stay::query()->findOrFail($stayId);
            self::goes($stay) || throw new Refusal('This page is for somebody who goes home.');

            if (HomePaper::query()->where('key', $key)->exists()) {
                return;
            }

            $sheet === null || HomeSheet::query()->whereNotNull('signed_at')->findOrFail($sheet);
            HomePaper::query()->where('stay_id', $stay->id)->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            HomePaper::create(['stay_id' => $stay->id, 'sheet_id' => $sheet, 'key' => $key, 'lines' => $lines, 'asks_until' => $asksUntil, 'made_by' => $me->id]);
            $this->log->centre($me, 'gohome.written', [], patientId: $stay->patient_id);
        });
    }

    /** @return bool Whether a message went out */
    public function sign(string $id, Centre $centre, StaffMember $me): bool
    {
        $stay = $this->book->alone(function () use ($id, $me): Stay {
            $paper = HomePaper::query()->whereNull('off_at')->findOrFail($id);
            $paper->signed_at === null || throw new Refusal('This is signed already.');
            $stay = self::stay($paper);
            self::goes($stay) || throw new Refusal('This page is for somebody who goes home.');
            HomePaper::query()->where('stay_id', $stay->id)->whereNotNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $paper->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'gohome.signed', [], patientId: $stay->patient_id);

            return $stay;
        });

        return $this->message($stay, 'home_paper', $centre);
    }

    /**
     * The patient at the phone: says something back, has read it, or asks.
     *
     * @param  'said'|'read'|'ask'  $kind
     * @param  array<string, mixed>  $body
     */
    public function say(string $id, string $kind, array $body, string $by, string $key, Centre $centre): void
    {
        $this->book->alone(function () use ($id, $kind, $body, $by, $key, $centre): void {
            $paper = $this->counts($id);

            if (HomeTold::query()->where('key', $key)->exists()) {
                return;
            }

            $many = HomeTold::query()->where(['paper_id' => $paper->id, 'kind' => $kind])->count();

            if ($kind === 'ask') {
                self::mayAsk($paper, self::stay($paper), $centre) || throw new Refusal('Please call the hospital. The number stands on this page.');
                $many >= $this->rules->number('mostQuestions') && throw new Refusal('That are many questions. Please call the hospital.');
            } elseif ($many >= $this->rules->number('mostSaid')) {
                throw new Refusal('That is written down often enough. Please talk with somebody of the hospital.');
            }

            $this->add($paper, $kind, $body, $by, $key);
        });
    }

    /** Somebody of the hospital has listened. "Explain it once more" is about our words, not about the patient. */
    public function heard(string $id, string $topic, string $words, string $who, bool $right, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $topic, $words, $who, $right, $key, $me): void {
            $paper = $this->counts($id);

            if (! HomeTold::query()->where('key', $key)->exists()) {
                $this->add($paper, 'heard', ['topic' => $topic, 'words' => $words, 'who' => $who, 'right' => $right], $me->name, $key, $me);
                $this->log->centre($me, $right ? 'gohome.heard' : 'gohome.again', ['what' => mb_strtolower($this->rules->topics[$topic]['title'])], patientId: self::stay($paper)->patient_id);
            }
        });
    }

    public function given(string $id, string $who, string $lang, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $who, $lang, $key, $me): void {
            $paper = $this->counts($id);

            if (! HomeTold::query()->where('key', $key)->exists()) {
                $this->add($paper, 'given', ['words' => $who, 'lang' => $lang], $me->name, $key, $me);
                $this->log->centre($me, 'gohome.given', [], patientId: self::stay($paper)->patient_id);
            }
        });
    }

    /**
     * @param  ?string  $words  Null: they have talked about it
     * @return bool Whether a message went out
     */
    public function reply(string $stayId, int $line, ?string $words, string $key, Centre $centre, StaffMember $me): bool
    {
        $stay = $this->book->alone(function () use ($stayId, $line, $words, $key, $me): ?Stay {
            $stay = Stay::query()->findOrFail($stayId);
            // A question to an older version waits too.
            $of = HomeTold::query()->where('kind', 'ask')->whereIn('paper_id', HomePaper::query()->where('stay_id', $stay->id)->select('id'))->findOrFail($line);
            $there = HomeTold::query()->where(['paper_id' => $of->paper_id, 'kind' => 'reply'])->get()->first(fn (HomeTold $l): bool => $l->body['of'] === $of->id);

            if ($there !== null) {
                return $there->key === $key ? null : throw new Refusal('Somebody has answered this already.');
            }

            $this->add(HomePaper::query()->findOrFail($of->paper_id), 'reply', ['of' => $of->id, 'words' => $words], $me->name, $key, $me);
            $this->log->centre($me, 'gohome.replied', [], patientId: $stay->patient_id);

            return $stay;
        });

        return $stay !== null && $words !== null && $this->message($stay, 'home_answer', $centre);
    }

    /** Somebody who has died, or was never here, does not go home. */
    public static function goes(Stay $stay): bool
    {
        return $stay->state === 'in' || ($stay->state === 'gone' && ! in_array($stay->way, ['died', 'mistake'], true));
    }

    public static function stay(HomePaper $paper): Stay
    {
        return Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($paper->stay_id);
    }

    /** Nobody may write into a box that nobody reads any more. */
    public static function mayAsk(HomePaper $paper, Stay $stay, Centre $centre): bool
    {
        return self::goes($stay) && $paper->asks_until !== null && $paper->asks_until >= Country::of($centre->country)->today()->toDateString();
    }

    /** @return Collection<int, HomeTold> In the order in which they were said */
    public static function lines(string ...$papers): Collection
    {
        return HomeTold::query()->whereIn('paper_id', $papers)->orderBy('id')->get()->toBase();
    }

    private function counts(string $id): HomePaper
    {
        $paper = HomePaper::query()->whereNotNull('signed_at')->findOrFail($id);
        $paper->off_at === null || throw new Refusal('There is a new page. Read it first.');
        self::goes(self::stay($paper)) || throw new Refusal('This page is for somebody who goes home.');

        return $paper;
    }

    /** @param  array<string, mixed>  $body */
    private function add(HomePaper $paper, string $kind, array $body, string $by, string $key, ?StaffMember $me = null): void
    {
        HomeTold::create(['paper_id' => $paper->id, 'key' => $key, 'kind' => $kind, 'body' => $body, 'by' => $by, 'staff_id' => $me?->id]);
    }

    /** The message does not say that it is a hospital, and nothing about health. */
    private function message(Stay $stay, string $template, Centre $centre): bool
    {
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);

        if (! app(HomePages::class)->inApp([$patient->id])->has($patient->id)) {
            return false;
        }

        try {
            $this->messenger->toPatient($template, ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.gohome')], $patient);

            return true;
        } catch (Refusal) {
            return false;
        }
    }
}
