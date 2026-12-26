<?php

declare(strict_types=1);

namespace App\Rounds;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Visits at home: a nurse plans, a health worker goes, and says if the clinic is needed. The person judges, never the phone. */
final readonly class RoundBook
{
    public const string UPDATE = 'rounds';

    public function __construct(private PeopleCareRules $rules, private SpecialistBook $book, private Messenger $messenger, private Looks $looks) {}

    /** @param  array{address: string, why: string, careful: string, tasks: list<array{key: string, title: string}>}  $about */
    public function plan(Patient $patient, string $who, string $day, array $about, string $key, Country $country, StaffMember $me): void
    {
        if (Round::query()->where('key', $key)->exists()) {
            return;
        }

        $walker = $this->walker($who);
        $this->checkDay($day, $country);
        Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
        Round::query()->where(['patient_id' => $patient->id, 'day' => $day, 'state' => 'plan'])->exists() && throw new Refusal("Somebody goes to {$patient->first_name} on this day already.");
        Round::create(['patient_id' => $patient->id, 'staff_member_id' => $walker->id, 'day' => $day, 'state' => 'plan', 'need' => 'none', 'about' => $about, 'made_by' => $me->id, 'key' => $key]);
        $this->book->wrote('rounds', $patient, 'Visit at home on '.Carbon::parse($day)->format('j F Y')." by {$walker->name}", $me);
    }

    public function move(Round $round, string $who, string $day, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($round, $who, $day, $country, $me): void {
            $now = $this->open($round);
            $walker = $this->walker($who);
            $this->checkDay($day, $country);
            $now->update(['staff_member_id' => $walker->id, 'day' => $day]);
            $this->book->wrote('rounds', $now->patient, 'Visit moved to '.Carbon::parse($day)->format('j F Y').", {$walker->name}", $me);
        });
    }

    public function off(Round $round, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($round, $why, $me): void {
            $now = $this->open($round);
            $now->update(['state' => 'off']);
            $this->book->wrote('rounds', $now->patient, "Visit cancelled. {$why}", $me);
        });
    }

    /**
     * From the phone, perhaps hours later. The time of the tap counts. Whoever planned gets a message when somebody is needed now.
     *
     * @param  array{state: string, tasks: array<string, string>, words: string, need: string}  $body
     */
    public function answer(string $id, array $body, string $key, Carbon $at, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $body, $key, $at, $centre, $me): void {
            // Sent twice on a bad line: it counts once.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["round:{$key}"]);

            if (RoundLine::query()->where('key', $key)->exists()) {
                return;
            }

            $now = Round::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('staff_member_id', $me->id)->lockForUpdate()->find($id)
                ?? throw new Refusal('This visit is not yours any more. Tell the clinic what you saw.');
            // The clock of a phone can be wrong.
            $at = $at->isFuture() ? now() : $at;
            $at->lt(now()->subDays((int) $this->rules->rounds['lateDays'])) && throw new Refusal("This is older than {$this->rules->rounds['lateDays']} days. Tell the clinic what you saw.");
            $titles = array_column($now->about['tasks'], 'title', 'key');
            $body['tasks'] = array_intersect_key($body['tasks'], $titles);
            $body['state'] === 'done' && count($body['tasks']) < count($titles) && throw new Refusal('Say for each task if you did it.');
            $body['need'] !== 'none' && mb_strlen($body['words']) < 5 && throw new Refusal('Write in a few words what the clinic has to know.');
            RoundLine::create(['round_id' => $now->id, 'body' => $body, 'made_by' => $me->id, 'key' => $key, 'at' => $at]);
            // A second answer can say more, but it never makes a cry for help silent.
            $rank = ['none' => 0, 'soon' => 1, 'now' => 2];
            $more = $rank[$body['need']] > 0 && ($now->seen_at !== null || $rank[$body['need']] > $rank[$now->need]);
            $now->update(['state' => $body['state'], ...($more ? ['need' => $body['need'], 'seen_at' => null, 'answer' => null] : [])]);
            $this->book->wrote('rounds', $now->patient, $this->rules->rounds['states'][$body['state']].($body['need'] === 'none' ? '' : ". {$this->rules->rounds['needs'][$body['need']]}"), $me);

            if ($more && $body['need'] === 'now') {
                $boss = StaffMember::query()->findOrFail($now->made_by);
                $boss->id === $me->id || $this->messenger->toStaff('round_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.rounds')], $boss->phone);
            }
        });
    }

    /** The clinic has read it and says what happens. */
    public function seen(Round $round, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($round, $words, $me): void {
            $now = Round::query()->with('patient')->lockForUpdate()->findOrFail($round->id);
            ($now->need === 'none' || $now->seen_at !== null) && throw new Refusal('Somebody has answered it already.');
            $now->update(['seen_at' => now(), 'answer' => $words]);
            $this->book->wrote('rounds', $now->patient, "Answer to the visit at home: {$words}", $me);
        });
    }

    private function walker(string $id): StaffMember
    {
        $who = StaffMember::query()->where('status', 'active')->findOrFail($id);

        return $who->may(Ability::GoRound) ? $who : throw new Refusal('This colleague does not go to homes.');
    }

    private function checkDay(string $day, Country $country): void
    {
        $today = $country->today();
        ($day < $today->toDateString() || $day > $today->copy()->addDays((int) $this->rules->rounds['aheadDays'])->toDateString()) && throw ValidationException::withMessages(['day' => "Choose a day within {$this->rules->rounds['aheadDays']} days."]);
    }

    private function open(Round $round): Round
    {
        $now = Round::query()->with('patient')->lockForUpdate()->findOrFail($round->id);

        return $now->state === 'plan' ? $now : throw new Refusal('This visit has an answer already.');
    }
}
