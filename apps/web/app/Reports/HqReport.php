<?php

declare(strict_types=1);

namespace App\Reports;

use App\Centres\Centre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Trends over many centres. Reads only months that were added up. No centre can be chosen, on purpose. */
final readonly class HqReport
{
    public function __construct(private ReportRules $rules) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        $rows = DB::table('hq_trends')->where('month', '>=', now()->subMonths(24)->startOfMonth()->toDateString())->orderBy('month')->get();
        $months = $rows->where('cut', 'all')->whereNotNull('visits')->values()->slice(-12)->values();
        $last = $months->last();

        return [
            'taking' => Centre::query()->where('status', 'active')->whereNotNull('counted_since')->count(), 'all' => Centre::query()->where('status', 'active')->count(),
            'least' => $this->rules->number('hqCentres'), 'safe' => $this->rules->number('safe'), 'round' => $this->rules->number('hqRound'), 'most' => $this->rules->number('hqMostOfOne'),
            'last' => $last === null ? null : ['month' => Carbon::parse($last->month)->format('F Y'), 'centres' => (int) $last->centres, 'people' => (int) $last->people, 'visits' => (int) $last->visits, 'missed' => self::share($last), 'wait' => self::wait($last)],
            'months' => $months->map(fn (\stdClass $r): array => ['name' => Carbon::parse($r->month)->format('M Y'), 'centres' => (int) $r->centres, 'visits' => (int) $r->visits, 'missed' => self::share($r), 'wait' => self::wait($r)])->all(),
            'ages' => $last === null ? [] : $this->parts($rows->where('month', $last->month)->where('cut', 'age'), $this->rules->words('age')),
            'weekdays' => $last === null ? [] : $this->parts($rows->where('month', $last->month)->where('cut', 'weekday'), [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']),
        ];
    }

    /**
     * For a centre that takes part: how all of them do together. Null: there is no month yet.
     *
     * @return ?array{month: string, missed: ?int, wait: ?int}
     */
    public function others(): ?array
    {
        $r = DB::table('hq_trends')->where('cut', 'all')->whereNotNull('visits')->orderByDesc('month')->first();

        return $r === null ? null : ['month' => Carbon::parse($r->month)->format('F Y'), 'missed' => self::share($r), 'wait' => self::wait($r)];
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @param  array<int|string, string>  $names
     * @return list<array{name: string, visits: ?int, missed: ?int, wait: ?int}>
     */
    private function parts(Collection $rows, array $names): array
    {
        $rows = $rows->keyBy('part');
        $list = [];

        foreach ($names as $part => $name) {
            $r = $rows->get((string) $part);
            $list[] = $r?->visits === null ? ['name' => $name, 'visits' => null, 'missed' => null, 'wait' => null] : ['name' => $name, 'visits' => (int) $r->visits, 'missed' => self::share($r), 'wait' => self::wait($r)];
        }

        return $list;
    }

    private static function share(\stdClass $r): ?int
    {
        $all = (int) $r->visits + (int) $r->missed;

        return $all === 0 ? null : (int) round(100 * (int) $r->missed / $all);
    }

    private static function wait(\stdClass $r): ?int
    {
        return (int) $r->waited === 0 ? null : (int) round((int) $r->minutes / (int) $r->waited);
    }
}
