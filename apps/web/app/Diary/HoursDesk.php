<?php

declare(strict_types=1);

namespace App\Diary;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Calls\RoomRules;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Support\Carbon;

/** The page "My hours" of a doctor or nurse who sees patients online. */
final readonly class HoursDesk
{
    private const int WEEKS = 8;

    public function __construct(private OnlineRules $rules, private RoomRules $room, private AvailableNow $now, private FreeTimes $times, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(StaffMember $me, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $prices = PriceList::load();
        $services = Service::query()->where(['offered' => true, 'kind' => 'video'])->orderBy('name')->get();
        $minutes = (int) ($services->min('minutes') ?? 15);
        $free = array_map(function (int $i) use ($today, $me, $minutes, $country): array {
            $d = $today->copy()->addDays($i);

            return ['name' => $d->format('D j'), 'value' => count($this->times->on($d->toDateString(), [$me->id], $minutes, $country->timezone, null, true)[$me->id] ?? [])];
        }, range(0, 6));
        $done = Visit::query()->where(['staff_member_id' => $me->id, 'state' => VisitState::Done])->whereHas('service', fn ($q) => $q->where('kind', 'video'))->where('starts_at', '>=', $today->copy()->startOfWeek()->subWeeks(self::WEEKS - 1))->get();

        return [
            'hours' => array_values(OnlineHours::query()->where('staff_member_id', $me->id)->orderBy('weekday')->orderBy('starts')->get()->map(fn (OnlineHours $h): array => ['weekday' => $h->weekday, 'starts' => substr($h->starts, 0, 5), 'ends' => substr($h->ends, 0, 5)])->all()),
            'usualToo' => OnlineDoctor::of($me->id)->usual_too, 'hasUsual' => WorkHours::query()->where('staff_member_id', $me->id)->exists(),
            'services' => array_values($services->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'minutes' => $s->minutes, 'price' => $prices->on($today->toDateString(), $s->id, Payer::Cash, $me->id), 'aid' => $prices->on($today->toDateString(), $s->id, Payer::MedicalAid, $me->id), 'ways' => $s->ways ?? $this->room->keys('wants'), 'booked' => $s->online])->all()),
            'now' => $this->now->mine($me, $centre), 'free' => $free, 'mayChange' => $me->may(Ability::ManagePrices), 'mayPlan' => $me->may(Ability::PlanDiary),
            'numbers' => [
                'coming' => Visit::query()->where(['staff_member_id' => $me->id, 'state' => VisitState::Booked])->whereHas('service', fn ($q) => $q->where('kind', 'video'))->where('starts_at', '>', now())->count(),
                'free' => array_sum(array_column($free, 'value')), 'month' => $done->filter(fn (Visit $v): bool => $v->starts_at->gte($today->copy()->subDays(27)))->count(), 'atOnce' => $done->where('at_once', true)->count(),
            ],
            'weeks' => $this->weeks(array_values($done->map(fn (Visit $v): Carbon => $v->starts_at)->all()), $today),
        ];
    }

    /** @param  list<array{weekday: int, starts: string, ends: string}>  $stretches */
    public function save(array $stretches, bool $usualToo, StaffMember $me): void
    {
        foreach ($stretches as $s) {
            $name = Carbon::now()->startOfWeek()->addDays($s['weekday'] - 1)->format('l');
            $s['starts'] < $s['ends'] || throw new Refusal("Check {$name}: the end must be after the start. For a night, write two: until 23:59, and the next day from 00:00.");
        }

        if (! $usualToo && $stretches === []) {
            throw new Refusal('Then nobody can book you online. Add a time, or offer your normal hours too.');
        }

        OnlineHours::query()->where('staff_member_id', $me->id)->delete();

        foreach ([1, 2, 3, 4, 5, 6, 7] as $weekday) {
            $of = array_values(array_map(fn (array $s): array => [$s['starts'], $s['ends']], array_filter($stretches, fn (array $s): bool => $s['weekday'] === $weekday)));

            foreach (OnlineTimes::merge($of) as [$from, $to]) {
                OnlineHours::create(['staff_member_id' => $me->id, 'weekday' => $weekday, 'starts' => $from, 'ends' => $to]);
            }
        }

        OnlineDoctor::of($me->id)->fill(['usual_too' => $usualToo])->save();
        $this->log->centre($me, 'online.hours', ['person' => $me->name]);
    }

    /** @param  list<string>  $ways */
    public function ways(Service $service, array $ways, StaffMember $by): void
    {
        $all = $this->room->keys('wants');
        $chosen = array_values(array_intersect($all, $ways));
        $chosen === [] && throw new Refusal('Offer at least one way to talk.');
        $service->update(['ways' => count($chosen) === count($all) ? null : $chosen]);
        $this->log->centre($by, 'online.ways', ['service' => $service->name, 'ways' => implode(', ', array_map(fn (string $w): string => mb_strtolower($this->room->title('wants', $w)), $chosen))]);
    }

    /** @return list<int> */
    public function nowMinutes(): array
    {
        return $this->rules->minutes();
    }

    /**
     * @param  list<Carbon>  $moments
     * @return array{labels: list<string>, values: list<int>}
     */
    private function weeks(array $moments, Carbon $today): array
    {
        [$labels, $values] = [[], []];

        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $from = $today->copy()->startOfWeek()->subWeeks($i);
            $labels[] = $from->format('j M');
            $values[] = count(array_filter($moments, fn (Carbon $m): bool => $m->gte($from) && $m->lt($from->copy()->addWeek())));
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
