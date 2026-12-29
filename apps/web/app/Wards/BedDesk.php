<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;

/**
 * What a bed has, for whom it is held, and who cleans it. The program shows what fits. A person decides, and no line here stops care.
 */
final readonly class BedDesk
{
    public const string UPDATE = 'bed-board';

    public function __construct(private WardBook $book, private WardRules $rules, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function mark(string $name, StaffMember $me): void
    {
        $this->book->alone(function () use ($name, $me): void {
            BedMark::query()->where('active', true)->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw new Refusal('This stands on the list already.');
            BedMark::query()->where('active', true)->count() < $this->rules->mostMarks || throw new Refusal("At most {$this->rules->mostMarks} words. Nobody reads more.");
            BedMark::create(['name' => $name, 'made_by' => $me->id]);
            $this->log->centre($me, 'bed.mark', ['what' => $name]);
        });
    }

    public function markOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $mark = BedMark::query()->where('active', true)->findOrFail($id);
            $mark->update(['active' => false]);
            $this->log->centre($me, 'bed.mark_off', ['what' => $mark->name]);
        });
    }

    /** @param  list<string>  $beds  All beds that have it. The others do not */
    public function marked(string $id, array $beds, StaffMember $me): int
    {
        return $this->book->alone(function () use ($id, $beds, $me): int {
            $mark = BedMark::query()->where('active', true)->findOrFail($id);
            $many = 0;

            foreach (Bed::query()->where('active', true)->orderBy('id')->get() as $bed) {
                $has = in_array($bed->id, $beds, true);
                $many += $has ? 1 : 0;
                $rest = array_values(array_diff($bed->marks, [$mark->id]));
                in_array($mark->id, $bed->marks, true) === $has || $bed->update(['marks' => $has ? [...$rest, $mark->id] : $rest]);
            }

            $this->log->centre($me, 'bed.marked', ['what' => $mark->name, 'many' => (string) $many]);

            return $many;
        });
    }

    /** @param  list<string>  $marks */
    public function wish(Stay|StayPlan $for, array $marks): void
    {
        $this->book->alone(function () use ($for, $marks): void {
            in_array($for->refresh()->state, ['asked', 'in', 'planned'], true) || throw new Refusal('This is over. Nobody looks for a bed any more.');
            // In the order of the list, and only words that are still on it.
            $for->update(['wishes' => BedMark::query()->where('active', true)->whereKey($marks)->orderBy('name')->orderBy('id')->pluck('id')->all()]);
        });
    }

    public function likely(string $id, ?string $day, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $day, $centre, $me): void {
            $stay = Stay::query()->findOrFail($id);
            $stay->state === 'in' || throw new Refusal('This person has no bed now.');
            $day === null || $day >= Country::of($centre->country)->today()->toDateString() || throw new Refusal('This day is over. Choose today or a later day.');
            $stay->update(['likely_on' => $day]);
            $this->log->centre($me, 'stay.likely', ['number' => (string) $stay->number, 'day' => $day ?? ''], patientId: $stay->patient_id);
        });
    }

    public function hold(string $plan, string $bed, bool $atOnce, StaffMember $me): string
    {
        return $this->book->alone(function () use ($plan, $bed, $atOnce, $me): string {
            $of = StayPlan::query()->findOrFail($plan);
            $of->state === 'planned' || throw new Refusal('This planned day is over.');
            $to = Bed::query()->where('active', true)->findOrFail($bed);
            in_array($to->state, ['repair', 'closed'], true) && throw new Refusal('This bed cannot be used now. Choose another one.');
            $old = BedHold::query()->where('bed_id', $to->id)->whereNull('ended_at')->first();

            if ($old !== null && $old->plan_id !== $of->id) {
                $this->lives($old) === null || throw new Refusal('This bed is held for somebody else already. Choose another one.');
                $this->stop($old, 'The planned day is over', $me);
            }

            BedHold::query()->where('plan_id', $of->id)->whereNull('ended_at')->get()->each(fn (BedHold $h) => $this->stop($h, 'Another bed', $me));
            BedHold::create(['bed_id' => $to->id, 'plan_id' => $of->id, 'at_once' => $atOnce, 'made_by' => $me->id]);
            $this->log->centre($me, 'bed.held', ['what' => $name = $this->book->name($to), 'day' => $of->day], patientId: $of->patient_id);

            return $name;
        });
    }

    public function letGo(string $plan, StaffMember $me): void
    {
        $this->book->alone(function () use ($plan, $me): void {
            $hold = BedHold::query()->where('plan_id', $plan)->whereNull('ended_at')->first() ?? throw new Refusal('No bed is held for this person.');
            $this->stop($hold, 'Not needed', $me);
            $this->log->centre($me, 'bed.hold_off', ['what' => $this->book->name(Bed::query()->findOrFail($hold->bed_id)), 'why' => '']);
        });
    }

    /** @return array<string, array{hold: BedHold, plan: StayPlan}> By bed. Only those that still wait for somebody */
    public function held(): array
    {
        $found = [];

        foreach (BedHold::query()->whereNull('ended_at')->orderBy('created_at')->orderBy('id')->get() as $hold) {
            $plan = $this->lives($hold);
            $plan === null || $found[$hold->bed_id] = ['hold' => $hold, 'plan' => $plan];
        }

        return $found;
    }

    /** From the day on, or from the moment when somebody held it. */
    public static function counts(BedHold $hold, StayPlan $plan, string $today): bool
    {
        return $hold->at_once || $plan->day <= $today;
    }

    /** Runs inside of StayDesk::give, before the bed changes. */
    public function given(Bed $bed, Stay $stay, string $over, Centre $centre, StaffMember $me): void
    {
        if (! $this->on($centre)) {
            return;
        }

        foreach ($this->held() as $id => ['hold' => $hold, 'plan' => $plan]) {
            if ($plan->stay_id === $stay->id) {
                $this->stop($hold, $id === $bed->id ? 'Has come' : 'Got another bed', $me);
            } elseif ($id === $bed->id && self::counts($hold, $plan, Country::of($centre->country)->today()->toDateString())) {
                $over !== '' || throw new Refusal('This bed is held for somebody else. Choose another one, or write why this person needs it more.');
                $this->stop($hold, $over, $me);
                $this->log->centre($me, 'bed.hold_off', ['what' => $this->book->name($bed), 'why' => $over]);
            }
        }
    }

    /** "I clean it now". Somebody else can take over. */
    public function begin(string $id, StaffMember $me): Bed
    {
        return $this->book->alone(function () use ($id, $me): Bed {
            $bed = Bed::query()->where('active', true)->findOrFail($id);
            $bed->state === 'cleaning' || throw new Refusal('This bed does not have to be cleaned any more. Look at the list again.');
            $row = BedCleaning::query()->where('bed_id', $bed->id)->whereNull('done_at')->first() ?? new BedCleaning(['bed_id' => $bed->id, 'dirty_at' => $bed->state_at ?? now()]);

            if ($row->started_by !== $me->id) {
                $row->fill(['started_at' => $row->started_at ?? now(), 'started_by' => $me->id])->save();
                $this->log->centre($me, 'bed.begin', ['what' => $this->book->name($bed)]);
            }

            return $bed;
        });
    }

    /** This one first, and what the cleaner has to know. */
    public function first(string $id, bool $first, string $words, StaffMember $me): Bed
    {
        return $this->book->alone(function () use ($id, $first, $words, $me): Bed {
            $bed = Bed::query()->where('active', true)->findOrFail($id);
            $bed->state === 'cleaning' || throw new Refusal('This bed is not on the list for cleaning.');
            $bed->update(['clean_first' => $first, 'clean_words' => $words]);
            $this->log->centre($me, 'bed.first', ['what' => $this->book->name($bed), 'why' => $words, 'yes' => $first ? 'yes' : '']);

            return $bed;
        });
    }

    public function aim(?int $minutes, StaffMember $me): void
    {
        CleaningAim::create(['minutes' => $minutes, 'made_by' => $me->id]);
        $this->log->centre($me, 'bed.aim', ['many' => (string) $minutes]);
    }

    /** The plan behind it, when somebody still comes. Null: called off, or lies in a bed already. */
    private function lives(BedHold $hold): ?StayPlan
    {
        $plan = StayPlan::query()->findOrFail($hold->plan_id);
        $waits = $plan->state === 'planned' || ($plan->state === 'here' && Stay::query()->whereKey($plan->stay_id)->where('state', 'asked')->exists());

        return $waits ? $plan : null;
    }

    private function stop(BedHold $hold, string $words, StaffMember $me): void
    {
        $hold->update(['ended_at' => now(), 'ended_by' => $me->id, 'end_words' => $words]);
    }
}
