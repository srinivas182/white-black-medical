<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Access\Ability;
use App\Care\CareBook;
use App\Care\Treatment;
use App\Care\WhoSaidYes;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Specialists\SpecialistBook;
use App\Specialists\SpecialistRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Goals, sessions and exercises. The therapist writes every word and sets the limit for pain. We only compare with it. */
final readonly class TherapyBook
{
    public const string UPDATE = 'therapy';

    public function __construct(private SpecialistRules $rules, private SpecialistBook $book, private CareBook $care, private Messenger $messenger, private Looks $looks) {}

    /**
     * @param  array{kind: string, problem: string, goal: string, measure: string, unit: string, start: float, target: float}  $about
     * @param  array{by: string, because: string}  $agreed
     */
    public function start(Patient $patient, array $about, array $agreed, int $sessions, int $stopAt, bool $inApp, string $key, Country $country, StaffMember $me): TherapyPlan
    {
        $first = TherapyPlan::query()->where('key', $key)->first();

        if ($first !== null) {
            return $first;
        }

        $about['start'] === $about['target'] && throw ValidationException::withMessages(['target' => 'The goal is the same as now. Choose another number.']);
        WhoSaidYes::check($patient, $agreed, $country->today()->toDateString());
        $plan = TherapyPlan::create(['patient_id' => $patient->id, 'about' => $about, 'agreed' => $agreed, 'sessions' => $sessions, 'stop_at' => $stopAt, 'in_app' => $inApp, 'made_by' => $me->id, 'key' => $key]);
        $this->book->wrote('therapy', $patient, "{$this->rules->therapy['kinds'][$about['kind']]} begins. Goal: {$about['goal']}", $me);

        return $plan;
    }

    /** @param  array{value: ?float, pain: ?int, words: string}  $body */
    public function session(TherapyPlan $plan, string $day, array $body, ?string $service, string $key, Country $country, StaffMember $me): string
    {
        if (TherapySession::query()->where('key', $key)->exists()) {
            return 'With your name and the time.';
        }

        return DB::transaction(function () use ($plan, $day, $body, $service, $key, $country, $me): string {
            $now = $this->open($plan);
            $today = $country->today()->toDateString();
            $day > $today && throw ValidationException::withMessages(['day' => 'This day has not come yet.']);
            $service !== null && $day !== $today && throw ValidationException::withMessages(['service' => 'Only for a session of today. Tell the desk about an older one.']);
            $said = 'With your name and the time.';
            $treatment = null;

            if ($service !== null) {
                $said = $this->care->treat($now->patient, $service, '', [], $key, $country, $me);
                $treatment = Treatment::query()->where('key', $key)->valueOrFail('id');
            }

            TherapySession::create(['patient_id' => $now->patient_id, 'plan_id' => $now->id, 'day' => $day, 'body' => $body, 'treatment_id' => $treatment, 'made_by' => $me->id, 'key' => $key]);
            $this->book->wrote('therapy', $now->patient, 'Session'.($body['value'] === null ? '' : ": {$now->about['measure']} {$body['value']} {$now->about['unit']}"), $me);

            return $said;
        });
    }

    public function takeBack(TherapyPlan $plan, string $id, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $id, $why, $me): void {
            $now = $this->open($plan);
            $old = TherapySession::query()->where('plan_id', $now->id)->whereNull('undoes_id')->findOrFail($id);
            TherapySession::query()->where('undoes_id', $old->id)->exists() && throw new Refusal('This was taken back already.');
            TherapySession::create(['patient_id' => $old->patient_id, 'plan_id' => $now->id, 'day' => $old->day, 'body' => ['value' => null, 'pain' => null, 'words' => $why], 'undoes_id' => $old->id, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);
            $old->treatment_id === null || $this->care->undo($old->treatment_id, $now->patient, $why, $me);
            $this->book->wrote('therapy', $now->patient, "Session of {$old->day} taken back. {$why}", $me);
        });
    }

    /**
     * @param  array{title: string, how: string, amount: string}  $about
     * @param  list<int>  $days
     * @param  ?string  $instead  The one that this replaces
     */
    public function exercise(TherapyPlan $plan, array $about, array $days, ?string $instead, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $about, $days, $instead, $country, $me): void {
            $now = $this->open($plan);
            $today = $country->today()->toDateString();
            $instead === null || $this->endExercise($now, $instead, $today);
            $this->running($now, $today)->count() < (int) $this->rules->therapy['mostExercises'] || throw new Refusal("{$this->rules->therapy['mostExercises']} exercises are the most. Nobody does more at home. Take one out first.");
            TherapyExercise::create(['patient_id' => $now->patient_id, 'plan_id' => $now->id, 'about' => $about, 'days' => $days, 'from_on' => $today, 'made_by' => $me->id]);
            $this->book->wrote('therapy', $now->patient, ($instead === null ? 'New exercise: ' : 'Exercise changed: ').$about['title'], $me);
        });
    }

    public function endOf(TherapyPlan $plan, string $id, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $id, $country, $me): void {
            $now = $this->open($plan);
            $old = $this->endExercise($now, $id, $country->today()->toDateString());
            $this->book->wrote('therapy', $now->patient, "Exercise ended: {$old->about['title']}", $me);
        });
    }

    public function settings(TherapyPlan $plan, int $stopAt, bool $inApp, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $stopAt, $inApp, $me): void {
            $now = $this->open($plan);
            $now->update(['stop_at' => $stopAt, 'in_app' => $inApp]);
            $this->book->wrote('therapy', $now->patient, "The patient stops at pain {$stopAt}. ".($inApp ? 'In the app' : 'Not in the app'), $me);
        });
    }

    /** Somebody looked at the pain at home. The exercises open again in the app. */
    public function looked(TherapyPlan $plan, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $words, $me): void {
            $now = $this->open($plan);
            $now->alert === null && throw new Refusal('Somebody has looked at it already.');
            $now->update(['alert' => null, 'alert_at' => null]);
            $this->book->wrote('therapy', $now->patient, "Looked at the pain at home. {$words}", $me);
        });
    }

    public function end(TherapyPlan $plan, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($plan, $words, $me): void {
            $now = $this->open($plan);
            $now->update(['state' => 'ended', 'ended' => $words, 'ended_at' => now(), 'alert' => null, 'alert_at' => null]);
            $this->book->wrote('therapy', $now->patient, "Ended. {$words}", $me);
        });
    }

    /** A tap of the patient. The time of the tap counts, not the time when the phone had internet again. */
    public function tick(TherapyPlan $plan, string $exercise, string $day, string $state, ?int $pain, string $note, string $key, Carbon $at, Country $country): void
    {
        DB::transaction(function () use ($plan, $exercise, $day, $state, $pain, $note, $key, $at, $country): void {
            if (TherapyTick::query()->where('key', $key)->exists()) {
                return;
            }

            $now = TherapyPlan::query()->with('patient')->where('in_app', true)->lockForUpdate()->findOrFail($plan->id);
            $now->state === 'on' || ($now->ended_at !== null && $at->lt($now->ended_at)) || throw new Refusal('Your therapist has closed this plan. You do not need to do it any more.');
            $one = TherapyExercise::query()->where('plan_id', $now->id)->findOrFail($exercise);
            $today = $country->today();
            $on = Carbon::parse($day);
            ($day > $today->toDateString() || $day < $today->copy()->subDays((int) $this->rules->therapy['lateDays'])->toDateString()) && throw new Refusal("You can write down today and the last {$this->rules->therapy['lateDays']} days.");
            $one->isFor($on) || throw new Refusal('This exercise was not for that day.');
            TherapyTick::create(['patient_id' => $now->patient_id, 'plan_id' => $now->id, 'exercise_id' => $one->id, 'day' => $day, 'body' => ['state' => $state, 'pain' => $pain, 'note' => $note], 'key' => $key, 'at' => $at->min(now())]);

            if ($now->state === 'on' && $pain !== null && $pain >= $now->stop_at) {
                $first = $now->alert === null;
                $now->update(['alert' => ['day' => $day, 'pain' => $pain, 'exercise' => $one->about['title']], 'alert_at' => now()]);
                $this->book->wrote('therapy', $now->patient, "Pain {$pain} with: {$one->about['title']}", null);
                $first && $this->tellTherapist($now);
            }
        });
    }

    /** Once, until somebody has looked. The words say nothing about whom or what. */
    private function tellTherapist(TherapyPlan $plan): void
    {
        $one = StaffMember::query()->where('status', 'active')->find($plan->made_by);
        $people = $one !== null && $one->may(Ability::GiveTherapy) ? [$one] : StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::GiveTherapy))->all();
        $centre = Centre::query()->whereKey($plan->getAttribute('centre_id'))->firstOrFail();

        foreach ($people as $person) {
            $this->messenger->toStaff('care_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.therapy')], $person->phone);
        }
    }

    /** @return Collection<int, TherapyExercise> */
    public function running(TherapyPlan $plan, string $today): Collection
    {
        return $plan->exercises()->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $today))->get();
    }

    private function endExercise(TherapyPlan $plan, string $id, string $today): TherapyExercise
    {
        $old = TherapyExercise::query()->where('plan_id', $plan->id)->whereNull('until_on')->findOrFail($id);
        // One of today was never done here. An older one ends with yesterday.
        $old->update(['until_on' => Carbon::parse($today)->subDay()->toDateString()]);

        return $old;
    }

    private function open(TherapyPlan $plan): TherapyPlan
    {
        $now = TherapyPlan::query()->with('patient')->lockForUpdate()->findOrFail($plan->id);

        return $now->state === 'on' ? $now : throw new Refusal('This plan is closed.');
    }
}
