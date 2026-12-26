<?php

declare(strict_types=1);

namespace App\Diary;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Prices\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The diary in the shape that screens need, for website and app. */
final readonly class DiaryReport
{
    private const array WITH = ['patient', 'person', 'service', 'room'];

    public function __construct(private Diary $diary, private FreeTimes $times) {}

    /** @return array<string, mixed> */
    public function day(Centre $centre, string $day): array
    {
        $zone = Country::of($centre->country)->timezone;
        $date = Carbon::parse($day, $zone)->startOfDay();
        $people = $this->diary->people();
        $ids = array_values($people->pluck('id')->all());
        $monday = $date->copy()->startOfWeek();
        $visits = Visit::query()->with(self::WITH)->where('starts_at', '>=', $monday)->where('starts_at', '<', $monday->copy()->addWeek())->orderBy('starts_at')->get()->toBase();
        $live = $visits->filter(fn (Visit $v): bool => $v->state !== VisitState::Cancelled);
        // Each visit is put on its day once and written once: asking it again for all seven days made a busy week slow.
        $byDay = $live->groupBy(fn (Visit $v): string => $v->starts_at->copy()->setTimezone($zone)->toDateString());
        $onDay = $byDay->get($date->toDateString(), collect())->values();
        $lines = $byDay->map(fn (Collection $of): array => $of->map(fn (Visit $v): array => $this->line($v, $zone))->values()->all());
        $minutes = $this->times->minutes($day, $ids, $zone);
        $waits = $onDay->filter(fn (Visit $v): bool => $v->arrived_at !== null && $v->inside_at !== null)->map(fn (Visit $v): float => max(0.0, $v->arrived_at?->diffInMinutes($v->inside_at) ?? 0.0));

        return [
            'day' => $day, 'today' => now($zone)->toDateString(), 'hasHours' => WorkHours::query()->exists(),
            'people' => $people->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all(),
            'visits' => $lines[$date->toDateString()] ?? [],
            'week' => array_map(function (int $i) use ($monday, $lines): array {
                $d = $monday->copy()->addDays($i);
                $of = $lines[$d->toDateString()] ?? [];

                return ['day' => $d->toDateString(), 'name' => $d->format('D'), 'number' => $d->format('j'), 'count' => count($of), 'visits' => $of];
            }, range(0, 6)),
            'numbers' => [
                'visits' => $onDay->count(),
                'waiting' => $onDay->filter(fn (Visit $v): bool => $v->state === VisitState::Arrived)->count(),
                'wait' => $waits->isEmpty() ? null : (int) round((float) $waits->avg()),
                'done' => $onDay->filter(fn (Visit $v): bool => $v->state === VisitState::Done)->count(),
                'missed' => $live->filter(fn (Visit $v): bool => $v->state === VisitState::Missed)->count(),
                'free' => array_sum(array_map(count(...), $this->times->on($day, $ids, 15, $zone))),
            ],
            'full' => $people->filter(fn (StaffMember $m): bool => ($minutes[$m->id] ?? 0) > 0)->map(fn (StaffMember $m): array => [
                'name' => $m->name, 'value' => (int) min(100, round(100 * $this->booked($onDay, $m->id) / $minutes[$m->id])),
            ])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> The visits of one day as they are planned, with the phone number to call */
    public function paper(Centre $centre, string $day): array
    {
        $zone = Country::of($centre->country)->timezone;
        $from = Carbon::parse($day, $zone)->startOfDay();

        return array_values(Visit::query()->with(self::WITH)->where('starts_at', '>=', $from)->where('starts_at', '<', $from->copy()->addDay())->where('state', '<>', VisitState::Cancelled->value)->orderBy('starts_at')->get()
            ->map(fn (Visit $v): array => [...$this->line($v, $zone), 'phone' => $v->patient->phone, 'number' => $v->patient->file_number])->all());
    }

    /** @return array<string, mixed> */
    public function line(Visit $v, string $zone): array
    {
        $from = $v->starts_at->copy()->setTimezone($zone);

        return [
            'id' => $v->id, 'patient' => $v->patient->name(), 'patientId' => $v->patient_id, 'person' => $v->person->name, 'personId' => $v->staff_member_id,
            'service' => $v->service->name, 'room' => $v->room?->name, 'day' => $from->toDateString(), 'time' => $from->format('H:i'), 'until' => $v->ends_at->copy()->setTimezone($zone)->format('H:i'),
            'minutes' => (int) $v->starts_at->diffInMinutes($v->ends_at), 'state' => $v->state->value, 'online' => $v->link_id !== null, 'video' => $v->service->kind === 'video', 'walkIn' => $v->walk_in, 'unchecked' => $v->patient->unchecked, 'since' => $v->state === VisitState::Arrived ? $v->arrived_at?->copy()->setTimezone($zone)->format('H:i') : null,
        ];
    }

    /** @return array<string, mixed> */
    public function full(Visit $v, Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;
        $v->loadMissing(self::WITH);
        $at = fn (?Carbon $t): ?string => $t?->copy()->setTimezone($zone)->format('H:i');

        return [
            ...$this->line($v, $zone), 'serviceId' => $v->service_id, 'roomId' => $v->room_id, 'reason' => $v->reason, 'cancelledBecause' => $v->cancelled_because,
            'phone' => $v->patient->phone, 'reminders' => $v->patient->messages, 'arrivedAt' => $at($v->arrived_at), 'insideAt' => $at($v->inside_at), 'doneAt' => $at($v->done_at),
            'reminded' => $v->reminded_at !== null, 'bill' => $v->bill_id, 'next' => $this->steps($v, $zone),
            'couldTake' => $v->state !== VisitState::Cancelled ? [] : $this->diary->couldTake($v, $centre)->map(fn (Waiting $w): array => [
                'id' => $w->id, 'patient' => $w->patient->name(), 'patientId' => $w->patient_id, 'phone' => $w->patient->phone, 'service' => $w->service->name, 'serviceId' => $w->service_id, 'mayMessage' => $w->patient->messages === 'yes' && $w->patient->phone !== null, 'offered' => $w->offered_at !== null,
            ])->all(),
        ];
    }

    /**
     * Only the steps that Diary::step() would accept now: nobody arrives on another day, and nobody has missed a visit that has not started.
     *
     * @return list<string>
     */
    private function steps(Visit $v, string $zone): array
    {
        $today = $v->starts_at->copy()->setTimezone($zone)->isSameDay(now($zone));

        return array_values(array_map(fn (VisitState $s): string => $s->value, array_filter($v->state->next(), fn (VisitState $s): bool => match ($s) {
            VisitState::Arrived => $today || $v->state !== VisitState::Booked,
            VisitState::Missed => $v->starts_at->isPast(),
            VisitState::Booked => ! $v->walk_in,
            default => true,
        })));
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(string $patientId, Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;

        return array_values(Visit::query()->with(self::WITH)->where('patient_id', $patientId)->orderByDesc('starts_at')->limit(20)->get()->map(fn (Visit $v): array => $this->line($v, $zone))->all());
    }

    /**
     * Everything to choose a time. Without a service only the choices.
     *
     * @return array<string, mixed>
     */
    public function form(Patient $patient, Centre $centre, ?string $serviceId, ?string $person, ?string $day, ?Visit $moving = null): array
    {
        $country = Country::of($centre->country);
        $people = $this->diary->people();
        $services = Service::query()->where('offered', true)->orderBy('name')->get();
        $service = $services->firstWhere('id', $serviceId);
        $ids = array_values(($people->firstWhere('id', $person) !== null ? $people->where('id', $person) : $people)->pluck('id')->all());
        $days = [];
        $times = [];

        if ($service !== null) {
            $day = $day !== null && $day >= $country->today()->toDateString() ? $day : $country->today()->toDateString();

            $own = $this->ownTimes($patient, $day, $country, $moving);

            for ($i = 0; $i < 7; $i++) {
                $d = Carbon::parse($day)->addDays($i);
                $free = $this->times->on($d->toDateString(), $ids, $service->minutes, $country->timezone, $moving?->id, $service->kind === 'video');
                // Nobody can be in two places: times of another visit of this patient are not offered.
                $free = array_map(fn (array $times): array => array_values(array_filter($times, fn (string $time): bool => ! $this->clashes($own, Carbon::parse("{$d->toDateString()} {$time}", $country->timezone), $service->minutes))), $free);
                $days[] = ['day' => $d->toDateString(), 'name' => $d->format('D'), 'number' => $d->format('j M'), 'free' => array_sum(array_map(count(...), $free))];
                $times[$d->toDateString()] = $this->merge($free);
            }
        }

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'reminders' => $patient->messages],
            'people' => $people->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all(),
            'services' => $services->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'minutes' => $s->minutes])->all(),
            'rooms' => Room::query()->where('active', true)->orderBy('name')->get()->map(fn (Room $r): array => ['id' => $r->id, 'name' => $r->name])->all(),
            'hasHours' => WorkHours::query()->exists(), 'service' => $service?->id, 'person' => count($ids) === 1 && $person !== null ? $person : null, 'days' => $days, 'times' => $times,
        ];
    }

    /** @return list<array{int, int}> */
    private function ownTimes(Patient $patient, string $day, Country $country, ?Visit $moving): array
    {
        $from = Carbon::parse($day, $country->timezone);

        return array_values(Visit::query()->where(['patient_id' => $patient->id, 'walk_in' => false])->whereNotIn('state', ['cancelled', 'missed'])->when($moving !== null, fn ($q) => $q->whereKeyNot($moving?->id))
            ->where('starts_at', '<', $from->copy()->addDays(7))->where('ends_at', '>', $from)->get()->map(fn (Visit $v): array => [$v->starts_at->getTimestamp(), $v->ends_at->getTimestamp()])->all());
    }

    /** @param  list<array{int, int}>  $own */
    private function clashes(array $own, Carbon $at, int $minutes): bool
    {
        return array_filter($own, fn (array $v): bool => $v[0] < $at->getTimestamp() + $minutes * 60 && $v[1] > $at->getTimestamp()) !== [];
    }

    /**
     * One line per time, with the people who are free then.
     *
     * @param  array<string, list<string>>  $free
     * @return list<array{time: string, people: list<string>}>
     */
    private function merge(array $free): array
    {
        $all = [];

        foreach ($free as $person => $times) {
            foreach ($times as $time) {
                $all[$time][] = $person;
            }
        }

        ksort($all);

        return array_map(fn (string $time, array $people): array => ['time' => $time, 'people' => $people], array_keys($all), array_values($all));
    }

    /** @param  Collection<int, Visit>  $visits */
    private function booked(Collection $visits, string $person): int
    {
        return (int) $visits->filter(fn (Visit $v): bool => $v->staff_member_id === $person && ! $v->walk_in && $v->state !== VisitState::Missed)->sum(fn (Visit $v): float => $v->starts_at->diffInMinutes($v->ends_at));
    }
}
