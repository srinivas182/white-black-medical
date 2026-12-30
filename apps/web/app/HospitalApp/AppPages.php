<?php

declare(strict_types=1);

namespace App\HospitalApp;

use App\Centres\Centre;
use App\Country\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Where patients stop, and what they ask: for one hospital, and for HQ over many.
 *
 * @phpstan-type Row array{of: int, done: int, waits: list<int>}
 */
final readonly class AppPages
{
    public function __construct(private AppRules $rules, private AppCounts $counts) {}

    /** @return array<string, mixed> The numbers of one hospital, counted now */
    public function centre(Centre $centre): array
    {
        return $this->board($this->counts->of($centre), Country::of($centre->country), null, false);
    }

    /** @return array<string, mixed> */
    public function hq(bool $mayChange): array
    {
        [$weeks, $hidden] = [[], []];
        $at = null;

        foreach (DB::table('hospital_app_weeks')->orderBy('week')->get() as $r) {
            $at = max($at, (string) $r->counted_at);
            [$week, $key] = [(string) $r->week, (string) $r->key];

            // Never a number that only a few hospitals or a few patients made.
            if ($r->centres < $this->rules->number('leastCentres') || $r->of < $this->rules->number('leastCases')) {
                $week >= AppCounts::first(Country::here(), $this->rules)->toDateString() && $hidden[$week] = true;

                continue;
            }

            /** @var list<int> $waits */
            $waits = json_decode((string) $r->waits, true, flags: JSON_THROW_ON_ERROR);
            $weeks[$week][$key] = ['of' => (int) $r->of, 'done' => (int) $r->done, 'waits' => $waits];
        }

        return $this->board($weeks, Country::here(), [$at === null ? null : Carbon::parse($at), count($hidden)], $mayChange);
    }

    /**
     * @param  array<string, array<string, Row>>  $weeks
     * @param  ?array{?Carbon, int}  $counted  For HQ only: when, and how many weeks have something left out
     * @return array<string, mixed>
     */
    private function board(array $weeks, Country $country, ?array $counted, bool $mayChange): array
    {
        $first = AppCounts::first($country, $this->rules);
        $shown = array_map(fn (int $n): string => $first->copy()->addWeeks($n)->toDateString(), range(0, $this->rules->number('weeks') - 1));
        $sum = function (string $key) use ($weeks, $shown): array {
            $all = array_values(array_filter(array_map(fn (string $w): ?array => $weeks[$w][$key] ?? null, $shown)));
            $waits = [];

            foreach ($all as $n) {
                foreach ($n['waits'] as $i => $many) {
                    $waits[$i] = ($waits[$i] ?? 0) + $many;
                }
            }

            return ['of' => array_sum(array_column($all, 'of')), 'done' => array_sum(array_column($all, 'done')), 'waits' => array_values($waits), 'hidden' => $all === []];
        };
        $line = fn (array $keys, string $what): array => array_map(fn (string $w): int => array_sum(array_map(fn (string $k): int => (int) ($weeks[$w][$k][$what] ?? 0), $keys)), $shown);
        $steps = array_keys($this->rules->steps);
        $asks = array_keys($this->rules->asks);

        return [
            'counted' => $counted === null ? null : $counted[0]?->setTimezone($country->timezone)->format('Y-m-d H:i'),
            'stale' => $counted !== null && ($counted[0] === null || $counted[0]->lt(now()->subHours($this->rules->number('staleHours')))),
            'weeks' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $shown),
            'steps' => array_map(fn (string $k): array => ['key' => $k, ...$sum($k)], $steps),
            'asks' => array_map(fn (string $k): array => ['key' => $k, ...$sum($k)], $asks),
            'line' => ['of' => $line($steps, 'of'), 'done' => $line($steps, 'done'), 'asked' => $line($asks, 'of')],
            'changes' => $this->changes($weeks, $country), 'hidden' => $counted[1] ?? 0,
            'least' => $counted === null ? null : ['centres' => $this->rules->number('leastCentres'), 'cases' => $this->rules->number('leastCases')], 'may' => ['change' => $mayChange],
        ];
    }

    /**
     * What HQ made better, with the weeks before and the weeks since. The week of the change itself counts for neither.
     *
     * @param  array<string, array<string, Row>>  $weeks
     * @return list<array<string, mixed>>
     */
    private function changes(array $weeks, Country $country): array
    {
        $n = $this->rules->number('shiftWeeks');
        $share = function (string $key, Carbon $from, Carbon $until) use ($weeks): ?int {
            $all = array_filter($weeks, fn (string $w): bool => $w >= $from->toDateString() && $w < $until->toDateString(), ARRAY_FILTER_USE_KEY);
            [$of, $done] = [array_sum(array_map(fn (array $k): int => $k[$key]['of'] ?? 0, $all)), array_sum(array_map(fn (array $k): int => $k[$key]['done'] ?? 0, $all))];

            return $of < $this->rules->number('leastCases') ? null : intdiv($done * 100, $of);
        };

        return array_values(DB::table('hospital_app_changes')->orderByDesc('created_at')->orderBy('id')->limit(12)->get()->map(function (object $c) use ($share, $country, $n): array {
            $at = Carbon::parse((string) $c->created_at)->setTimezone($country->timezone);
            $week = Carbon::parse($at->toDateString())->startOfWeek();

            return ['id' => $c->id, 'key' => $c->key, 'words' => $c->words, 'by' => $c->by, 'day' => $at->toDateString(), 'before' => $share((string) $c->key, $week->copy()->subWeeks($n), $week), 'since' => $share((string) $c->key, $week->copy()->addWeek(), $week->copy()->addWeeks($n + 1))];
        })->all());
    }
}
