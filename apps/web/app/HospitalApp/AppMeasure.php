<?php

declare(strict_types=1);

namespace App\HospitalApp;

use App\Centres\Centre;
use App\Country\Country;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Once a night, hospital by hospital. Only sums leave a hospital, without its name. */
final readonly class AppMeasure
{
    public function __construct(private AppRules $rules, private AppCounts $counts, private Updates $updates, private CentreContext $context) {}

    public function run(): void
    {
        $sums = [];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            if (! $this->updates->has(AppRules::UPDATE, $centre)) {
                continue;
            }

            try {
                $weeks = $this->context->run($centre->id, fn (): array => $this->counts->of($centre));
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);

                continue;
            }

            foreach ($weeks as $week => $keys) {
                foreach ($keys as $key => $n) {
                    $was = $sums[$week][$key] ?? ['centres' => 0, 'of' => 0, 'done' => 0, 'waits' => array_fill(0, count($n['waits']), 0)];
                    $sums[$week][$key] = ['centres' => $was['centres'] + 1, 'of' => $was['of'] + $n['of'], 'done' => $was['done'] + $n['done'], 'waits' => array_map(fn (int $a, int $b): int => $a + $b, $was['waits'], $n['waits'])];
                }
            }
        }

        $this->keep($sums);
    }

    /** @param  array<string, array<string, array{centres: int, of: int, done: int, waits: array<int, int>}>>  $sums */
    private function keep(array $sums): void
    {
        $from = AppCounts::first(Country::here(), $this->rules);

        DB::transaction(function () use ($sums, $from): void {
            DB::table('hospital_app_weeks')->where('week', '>=', $from->toDateString())->orWhere('week', '<', $from->copy()->subWeeks($this->rules->number('keepWeeks'))->toDateString())->delete();
            $rows = [];

            foreach ($sums as $week => $keys) {
                foreach ($keys as $key => $n) {
                    $rows[] = ['week' => $week, 'key' => $key, ...$n, 'waits' => json_encode(array_values($n['waits'])), 'counted_at' => now()];
                }
            }

            foreach (array_chunk($rows, 500) as $some) {
                // The clock of another country can put a week at the edge.
                DB::table('hospital_app_weeks')->upsert($some, ['week', 'key'], ['centres', 'of', 'done', 'waits', 'counted_at']);
            }
        });
    }
}
