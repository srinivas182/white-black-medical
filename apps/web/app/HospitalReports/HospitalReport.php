<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Centres\Centre;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\Quality\InfectionKind;
use App\Quality\TaskDesk;
use App\Reports\Days;
use App\Reports\Part;
use App\Reports\ReportRules;
use App\Reports\Shield;
use App\Updates\Updates;
use App\Wards\Ward;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Beds, waits and infections of a hospital. No name, no person of the team, no group under ten patients. Wards stand by name, never by result.
 *
 * @phpstan-type Wait array{middle: int, nine: int}
 * @phpstan-type Row array{few: bool, people: ?int, nights: ?int, beds: ?int, counted: int, bed: ?Wait, going: ?Wait, stay: ?int, unplanned: ?int, older: ?int, infections: ?int, rate: ?float, chance: ?string}
 */
final readonly class HospitalReport
{
    public const string UPDATE = 'hospital-reports';

    public const array PERIODS = ['month', 'quarter', 'year'];

    public function __construct(private HospitalCounter $counter, private HospitalLimits $limits, private ReportRules $rules, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(WardBook::UPDATE, $centre);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, string $period): array
    {
        $country = Country::of($centre->country);
        $key = "hospital-report:{$centre->id}:{$country->today()->toDateString()}:{$period}";
        $counts = Cache::remember($key, now()->addMinutes($this->rules->number('cacheMinutes')), fn (): array => $this->count($centre, $period, $country));

        // Goals count at once.
        return [...$counts, 'goals' => ['bed' => HospitalGoal::now('bed'), 'going' => HospitalGoal::now('going')], 'safe' => $this->rules->number('safe')];
    }

    /** @return array<string, mixed> */
    private function count(Centre $centre, string $period, Country $country): array
    {
        $days = Days::of($period, $country);
        $writes = $this->writes($centre);
        [$now, $old] = [$this->counter->count($days->now(), $country), $this->counter->count($days->before(), $country)];
        $older = $this->counter->older($now['groups'][HospitalCounter::ALL]->people, $days->now()[1]);
        $hidden = $this->hidden($now['groups']);
        $hiddenOld = $this->hidden($old['groups']);
        $all = $now['groups'][HospitalCounter::ALL];
        $nights = (int) $days->from->diffInDays($days->to) + 1;
        $wards = [];

        foreach (Ward::query()->orderBy('name')->orderBy('id')->get() as $w) {
            $g = $now['groups'][$w->id] ?? new Group;

            if ($w->active || $g->people !== []) {
                $wards[] = ['id' => $w->id, 'name' => $w->name, 'kind' => $w->kind, 'now' => $this->row($g, $all, isset($hidden[$w->id]), $older, $writes), 'before' => $this->short($old['groups'][$w->id] ?? new Group, isset($hiddenOld[$w->id]))];
            }
        }

        return [
            'period' => $period, 'from' => $days->now()[0], 'to' => $days->now()[1], 'beforeFrom' => $days->before()[0], 'beforeTo' => $days->before()[1], 'nights' => $nights, 'made' => now($country->timezone)->format('Y-m-d H:i'),
            'all' => $this->row($all, $all, count($all->people) < $this->rules->number('safe'), $older, $writes), 'before' => $this->short($old['groups'][HospitalCounter::ALL], count($old['groups'][HospitalCounter::ALL]->people) < $this->rules->number('safe')),
            'wards' => $wards, 'writes' => $writes, 'unknown' => $this->some($now['unknown']), 'outside' => $this->some($now['outside']), 'emergency' => $this->emergency($centre, $days, $country), 'months' => $this->months($country, $writes),
        ];
    }

    /**
     * @param  array<string, true>  $older
     * @return Row
     */
    private function row(Group $g, Group $all, bool $few, array $older, bool $writes): array
    {
        $safe = $this->rules->number('safe');
        $people = count($g->people);
        $row = ['few' => $few, 'people' => null, 'nights' => null, 'beds' => $this->beds($g), 'counted' => count($g->days), 'bed' => null, 'going' => null, 'stay' => null, 'unplanned' => null, 'older' => null, 'infections' => null, 'rate' => null, 'chance' => null];

        if ($few) {
            return $row;
        }

        $share = fn (int $of): int => (int) round(20 * $of / max(1, $people)) * 5;
        $round = $this->rules->number('round');
        $infections = $g->infections > 0 && $g->infections < $safe ? null : (int) round($g->infections / $round) * $round;

        return [
            ...$row, 'people' => (int) round($people / $round) * $round, 'nights' => $g->nights, 'bed' => $this->wait($g->bed), 'going' => $this->wait($g->going), 'stay' => count($g->stays) < $safe ? null : (int) round((float) (new Collection($g->stays))->median()),
            'unplanned' => $share(count($g->unplanned)), 'older' => $share(count(array_intersect_key($g->people, $older))), 'infections' => $writes ? $infections : null,
            // Out of the rounded number, else it could be worked out from the nights.
            'rate' => ! $writes || $infections === null || $g->nights === 0 ? null : round(1000 * $infections / $g->nights, 1),
            'chance' => ! $writes || $g === $all || $all->nights === 0 ? null : Chance::of($g->infections, $all->infections * $g->nights / $all->nights, $this->limits->chance),
        ];
    }

    /** @return array{few: bool, beds: ?int, bed: ?Wait, going: ?Wait, stay: ?int} */
    private function short(Group $g, bool $few): array
    {
        return ['few' => $few, 'beds' => $this->beds($g), 'bed' => $few ? null : $this->wait($g->bed), 'going' => $few ? null : $this->wait($g->going), 'stay' => $few || count($g->stays) < $this->rules->number('safe') ? null : (int) round((float) (new Collection($g->stays))->median())];
    }

    /** Percent of the beds that could be used. Null: no night was counted. */
    private function beds(Group $g): ?int
    {
        return $g->offered === 0 ? null : (int) round(100 * $g->taken / $g->offered);
    }

    /**
     * The one in the middle, and nine of ten. One long night says nothing about the others, and an average hides those who wait longest.
     *
     * @param  list<int>  $minutes
     * @return ?Wait
     */
    private function wait(array $minutes): ?array
    {
        if (count($minutes) < $this->rules->number('safe')) {
            return null;
        }

        sort($minutes);

        return ['middle' => (int) round((float) (new Collection($minutes))->median()), 'nine' => $minutes[(int) ceil(0.9 * count($minutes)) - 1]];
    }

    /** Zero, "some", or a rounded number. Null: a few. */
    private function some(int $many): ?int
    {
        return $many > 0 && $many < $this->rules->number('safe') ? null : (int) round($many / $this->rules->number('round')) * $this->rules->number('round');
    }

    /**
     * @param  array<string, Group>  $groups
     * @return array<string, true>
     */
    private function hidden(array $groups): array
    {
        $parts = [];

        foreach ($groups as $ward => $g) {
            if ($ward !== HospitalCounter::ALL) {
                $parts[$ward] = new Part;
                $parts[$ward]->people = $g->people;
            }
        }

        return array_fill_keys((new Shield($this->rules->number('safe'), $this->rules->number('round'), $this->rules->number('roundMoney')))->hidden($parts), true);
    }

    /** @return ?array{now: ?Wait, before: ?Wait} From arriving in the emergency department to leaving it. Null: not used here */
    private function emergency(Centre $centre, Days $days, Country $country): ?array
    {
        if (! $this->updates->has(ArrivalBook::UPDATE, $centre)) {
            return null;
        }

        $of = function (array $d) use ($country): ?array {
            $from = Carbon::parse($d[0], $country->timezone)->utc();
            $end = Carbon::parse($d[1], $country->timezone)->addDay()->utc();
            $rows = Arrival::query()->where('state', 'over')->where(fn ($q) => $q->whereNull('ended_why')->orWhere('ended_why', '<>', 'wrong'))->whereNotNull('ended_at')->where('came_at', '>=', $from)->where('came_at', '<', $end)->get(['id', 'came_at', 'ended_at']);

            return $this->wait(array_values($rows->map(fn (Arrival $a): int => max(0, (int) $a->came_at->diffInMinutes($a->ended_at ?? $a->came_at)))->all()));
        };

        return ['now' => $of($days->now()), 'before' => $of($days->before())];
    }

    /** @return list<array{month: string, beds: ?int, counted: int, days: int, bed: ?int, going: ?int, infections: ?int}> The last 12 whole months */
    private function months(Country $country, bool $writes): array
    {
        $rows = [];

        for ($ago = 12; $ago > 0; $ago--) {
            $first = $country->today()->startOfMonth()->subMonths($ago);
            $g = $this->counter->count([$first->toDateString(), $first->copy()->endOfMonth()->toDateString()], $country)['groups'][HospitalCounter::ALL];
            $few = count($g->people) < $this->rules->number('safe');
            $rows[] = ['month' => $first->format('M Y'), 'beds' => $this->beds($g), 'counted' => count($g->days), 'days' => $first->daysInMonth, 'bed' => $few ? null : $this->wait($g->bed)['middle'] ?? null, 'going' => $few ? null : $this->wait($g->going)['middle'] ?? null, 'infections' => $few || ! $writes ? null : $this->some($g->infections)];
        }

        return $rows;
    }

    /** Without a list of infections nobody writes one down, and that is not the same as none. */
    public function writes(Centre $centre): bool
    {
        return $this->updates->has(TaskDesk::UPDATE, $centre) && InfectionKind::query()->where('active', true)->exists();
    }
}
