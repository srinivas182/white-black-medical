<?php

declare(strict_types=1);

namespace App\Launch;

use App\Country\Country;
use App\Start\StartRules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/** How booking goes in the new centres. Numbers only: HQ does not see who booked, nor for what. */
final readonly class FirstDays
{
    private const int SHOWN = 60;

    private const int DAYS = 14;

    private const array STEPS = ['opened', 'times', 'none', 'booked', 'refused', 'failed', 'came', 'missed', 'unsent'];

    public function __construct(private StartRules $starts, private LaunchRules $rules) {}

    /** @return array<string, mixed> */
    public function board(): array
    {
        $today = Country::of(config()->string('platform.country'))->today();
        $week = $today->copy()->subDays(6)->toDateString();
        $near = $today->copy()->subDays($this->rules->quietDays - 1)->toDateString();
        $sums = implode(', ', array_map(fn (string $s): string => "coalesce(sum(b.n) filter (where b.step = '{$s}' and b.day >= ?), 0)::int as {$s}", self::STEPS));
        // The order is made by the database: with a thousand new centres the ones in trouble still stand first.
        $all = $this->centres()->leftJoin('booking_counts as b', fn ($j) => $j->on('b.for_centre_id', '=', 'c.id')->where('b.day', '>=', $week))->groupBy('c.id', 'c.name', 'p.open', 'p.created_at')
            ->selectRaw("c.id, c.name, p.open, p.created_at, {$sums}, coalesce(sum(b.n) filter (where b.step = 'failed' and b.day >= ?), 0)::int as failed_now, coalesce(sum(b.n) filter (where b.step = 'unsent' and b.day >= ?), 0)::int as unsent_now, exists (select 1 from booking_counts x where x.for_centre_id = c.id and x.step = 'booked') as ever", [...array_fill(0, count(self::STEPS), $week), $near, $near])
            ->orderBy('c.name')->get()->map(fn (stdClass $r): array => $this->row($r));
        $rows = $all->sortBy(fn (array $r): string => sprintf('%02d', 20 - array_sum(array_map(fn (string $t): int => ['failed' => 9, 'unsent' => 5][$t] ?? 1, $r['troubles']))).$r['name'])->values();
        $sum = fn (string $k): int => (int) $all->sum($k);

        return [
            'rows' => array_values($rows->take(self::SHOWN)->all()), 'more' => max(0, $rows->count() - self::SHOWN),
            'numbers' => ['centres' => $all->count(), 'looked' => $sum('looked'), 'booked' => $sum('booked'), 'troubles' => $all->filter(fn (array $r): bool => $r['troubles'] !== [])->count()],
            'way' => [['name' => 'Opened the page', 'value' => $sum('looked')], ['name' => 'Saw a free time', 'value' => $sum('free')], ['name' => 'Booked', 'value' => $sum('booked')], ['name' => 'Came', 'value' => $sum('came'), 'note' => 'Visits of these days']],
            'days' => $this->days($today),
        ];
    }

    private function centres(): Builder
    {
        return DB::table('centres as c')->join('booking_places as p', 'p.for_centre_id', '=', 'c.id')->where('c.status', 'active')->whereNull('c.practice_of')->where('c.created_at', '>=', now()->subDays($this->starts->watchDays));
    }

    /** @return array{id: string, name: string, opened: string, troubles: list<string>, looked: int, free: int, none: int, booked: int, refused: int, failed: int, came: int, missed: int, unsent: int} */
    private function row(stdClass $r): array
    {
        $old = Carbon::parse((string) $r->created_at)->lte(now()->subDays($this->rules->quietDays));
        $troubles = array_keys(array_filter([
            'failed' => $r->failed_now > 0, 'unsent' => $r->unsent_now > 0, 'closed' => ! $r->open,
            'none' => $r->open && $r->none >= 3 && $r->none * 2 >= $r->opened, 'drop' => $r->open && $r->opened >= 10 && $r->booked * 5 < $r->opened, 'quiet' => $r->open && $old && ! $r->ever,
        ]));

        return ['id' => (string) $r->id, 'name' => (string) $r->name, 'opened' => Carbon::parse((string) $r->created_at)->setTimezone('Africa/Johannesburg')->toDateString(), 'troubles' => $troubles, 'looked' => $r->opened, 'free' => $r->times, 'none' => $r->none, 'booked' => $r->booked, 'refused' => $r->refused, 'failed' => $r->failed, 'came' => $r->came, 'missed' => $r->missed, 'unsent' => $r->unsent];
    }

    /** @return array{labels: list<string>, looked: list<int>, booked: list<int>} */
    private function days(Carbon $today): array
    {
        $days = array_map(fn (int $i): Carbon => $today->copy()->subDays($i), range(self::DAYS - 1, 0));
        $found = DB::table('booking_counts as b')->whereIn('b.for_centre_id', $this->centres()->select('c.id'))->where('b.day', '>=', $days[0]->toDateString())->whereIn('b.step', ['opened', 'booked'])->groupBy('b.day', 'b.step')->selectRaw('b.day, b.step, sum(b.n)::int as n')->get()->mapWithKeys(fn (stdClass $r): array => ["{$r->day}|{$r->step}" => (int) $r->n]);
        $of = fn (string $step): array => array_map(fn (Carbon $d): int => (int) ($found["{$d->toDateString()}|{$step}"] ?? 0), $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'looked' => $of('opened'), 'booked' => $of('booked')];
    }
}
