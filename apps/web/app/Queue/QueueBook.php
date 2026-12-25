<?php

declare(strict_types=1);

namespace App\Queue;

use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Packages\Modules;
use App\Tenancy\CentreContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Gives numbers and knows the order. The diary tells it when somebody arrives. */
final readonly class QueueBook
{
    /** Who is this late still keeps the booked time. */
    public const int GRACE_MINUTES = 10;

    public function __construct(private CentreContext $context, private Modules $modules) {}

    public function isOpen(): bool
    {
        return $this->modules->open('queue');
    }

    /** Called by the diary at each step. Without the module nothing happens. */
    public function follow(Visit $visit, Country $country, bool $byPatient): void
    {
        // Who is at home has no place in the waiting room and no number on its screen.
        if (! $this->isOpen() || $visit->service->kind === 'video') {
            return;
        }

        $place = Place::query()->where('visit_id', $visit->id)->first();

        if ($visit->state === VisitState::Arrived) {
            $place === null ? $this->give($visit, $country, false, $byPatient) : $place->update(['called_at' => null, 'room_id' => null]);
        } elseif ($visit->state === VisitState::Inside && $place !== null && $place->called_at === null) {
            $place->update(['called_at' => now()]);
        }
    }

    public function give(Visit $visit, Country $country, bool $anyone, bool $byPatient): Place
    {
        // Two people at two desks never get the same number.
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['queue:'.$this->context->requireCentreId()]);
        $day = $country->today()->toDateString();
        $came = $visit->arrived_at ?? now();
        $due = ! $visit->walk_in && $came->lte($visit->starts_at->copy()->addMinutes(self::GRACE_MINUTES)) ? $visit->starts_at : $came;

        return Place::create(['visit_id' => $visit->id, 'day' => $day, 'number' => (int) Place::query()->where('day', $day)->max('number') + 1, 'due_at' => $due, 'anyone' => $anyone, 'by_patient' => $byPatient]);
    }

    /**
     * Who waits now, in the order of their turn.
     *
     * @return Collection<int, Place>
     */
    public function waiting(Country $country): Collection
    {
        return $this->today($country, VisitState::Arrived)->sortBy([['urgency.value', 'asc'], ['due_at', 'asc'], ['number', 'asc']])->values();
    }

    /** @return Collection<int, Place> */
    public function inside(Country $country): Collection
    {
        return $this->today($country, VisitState::Inside)->sortByDesc('called_at')->values();
    }

    /**
     * How many come before this place, and about how long that takes.
     *
     * @param  Collection<int, Place>  $waiting
     * @param  Collection<int, Place>  $inside
     * @return array{ahead: int, minutes: int}
     */
    public static function estimate(Place $place, Collection $waiting, Collection $inside): array
    {
        $before = $waiting->takeUntil(fn (Place $p): bool => $p->id === $place->id)
            ->filter(fn (Place $p): bool => $place->anyone || $p->anyone || $p->visit->staff_member_id === $place->visit->staff_member_id);
        $doctors = $place->anyone ? max(1, $inside->map(fn (Place $p): string => $p->visit->staff_member_id)->unique()->count()) : 1;
        $busy = $inside->filter(fn (Place $p): bool => $place->anyone || $p->visit->staff_member_id === $place->visit->staff_member_id)
            ->sum(fn (Place $p): float => max(0.0, self::length($p) - ($p->called_at?->diffInMinutes(now()) ?? 0)));
        $minutes = ($busy + $before->sum(self::length(...))) / $doctors;

        // Rounded up to five minutes: it is a guess, and should not look exact.
        return ['ahead' => $before->count(), 'minutes' => (int) (ceil($minutes / 5) * 5)];
    }

    private static function length(Place $p): float
    {
        return $p->visit->starts_at->diffInMinutes($p->visit->ends_at);
    }

    /** @return Collection<int, Place> */
    private function today(Country $country, VisitState $state): Collection
    {
        return Place::query()->with(['visit.patient', 'visit.person', 'visit.service', 'room'])->where('day', $country->today()->toDateString())
            ->whereHas('visit', fn ($q) => $q->where('state', $state))->get()->toBase();
    }
}
