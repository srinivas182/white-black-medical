<?php

declare(strict_types=1);

namespace App\Diary;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Works out which times are still free: working hours, without days away, without visits, never in the past. */
final readonly class FreeTimes
{
    public function __construct(private OnlineTimes $online) {}

    /**
     * @param  list<string>  $people
     * @param  bool  $online  For an online visit: a doctor can have other hours for these
     * @return array<string, list<string>> Per person the starting times, such as 09:15.
     */
    public function on(string $day, array $people, int $minutes, string $zone, ?string $exceptVisit = null, bool $online = false): array
    {
        $date = Carbon::parse($day, $zone)->startOfDay();
        $hours = array_map(fn (Collection $c): array => array_values($c->map(fn (WorkHours $h): array => [$h->starts, $h->ends])->all()), $this->hours($date, $people)->all());
        $hours = $online ? $this->online->instead($hours, $people, $date) : $hours;
        $busy = Visit::query()->whereIn('staff_member_id', $people)->whereNotIn('state', ['cancelled', 'missed'])->where('walk_in', false)
            ->where('starts_at', '<', $date->copy()->addDay())->where('ends_at', '>', $date)
            ->when($exceptVisit !== null, fn ($q) => $q->whereKeyNot($exceptVisit))
            ->get(['id', 'centre_id', 'staff_member_id', 'starts_at', 'ends_at'])->groupBy('staff_member_id');
        $free = [];

        foreach ($people as $person) {
            $taken = array_values(($busy->get($person) ?? collect())->map(fn (Visit $v): array => [$v->starts_at->getTimestamp(), $v->ends_at->getTimestamp()])->all());
            $free[$person] = self::cut($date, $hours[$person] ?? [], $taken, $minutes, now()->getTimestamp());
        }

        return $free;
    }

    /** Can this person take over this visit, at the same time? */
    public function isFree(Visit $visit, string $person, Carbon $here): bool
    {
        $date = $here->copy()->startOfDay();
        $hours = array_map(fn (Collection $c): array => array_values($c->map(fn (WorkHours $h): array => [$h->starts, $h->ends])->all()), $this->hours($date, [$person])->all());
        $hours = $visit->service->kind === 'video' ? $this->online->instead($hours, [$person], $date) : $hours;
        $works = array_filter($hours[$person] ?? [], fn (array $h): bool => $date->copy()->setTimeFromTimeString($h[0])->lte($visit->starts_at) && $date->copy()->setTimeFromTimeString($h[1])->gte($visit->ends_at));

        return $works !== [] && ! Visit::query()->where('staff_member_id', $person)->whereNotIn('state', ['cancelled', 'missed'])->where('walk_in', false)->where('starts_at', '<', $visit->ends_at)->where('ends_at', '>', $visit->starts_at)->exists();
    }

    /**
     * Minutes of work on a day per person, for "how full is the day".
     *
     * @param  list<string>  $people
     * @return array<string, int>
     */
    public function minutes(string $day, array $people, string $zone): array
    {
        $date = Carbon::parse($day, $zone)->startOfDay();

        return array_map(fn (Collection $list): int => (int) $list->sum(fn (WorkHours $h): float => $date->copy()->setTimeFromTimeString($h->starts)->diffInMinutes($date->copy()->setTimeFromTimeString($h->ends))), $this->hours($date, $people)->all());
    }

    /**
     * The sum itself, without a database.
     *
     * @param  list<array{string, string}>  $hours
     * @param  list<array{int, int}>  $taken
     * @return list<string>
     */
    public static function cut(Carbon $date, array $hours, array $taken, int $minutes, int $now): array
    {
        $step = min(15, $minutes) * 60;
        $times = [];

        foreach ($hours as [$from, $to]) {
            $start = $date->copy()->setTimeFromTimeString($from)->getTimestamp();
            $end = $date->copy()->setTimeFromTimeString($to)->getTimestamp();

            for ($at = $start; $at + $minutes * 60 <= $end; $at += $step) {
                $clash = array_filter($taken, fn (array $t): bool => $t[0] < $at + $minutes * 60 && $t[1] > $at);

                if ($at >= $now && $clash === []) {
                    $times[] = Carbon::createFromTimestamp($at, $date->getTimezone())->format('H:i');
                }
            }
        }

        return $times;
    }

    /**
     * @param  list<string>  $people
     * @return Collection<string, Collection<int, WorkHours>>
     */
    private function hours(Carbon $date, array $people): Collection
    {
        $away = DaysAway::query()->whereIn('staff_member_id', $people)->where('first_day', '<=', $date->toDateString())->where('last_day', '>=', $date->toDateString())->pluck('staff_member_id')->all();

        return WorkHours::query()->whereIn('staff_member_id', array_diff($people, $away))->where('weekday', $date->dayOfWeekIso)->orderBy('starts')->get()->toBase()->groupBy('staff_member_id')->map(fn (Collection $c): Collection => $c->values());
    }
}
