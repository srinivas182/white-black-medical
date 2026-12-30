<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\HospitalApp\AppCounts;
use App\HospitalApp\AppRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Eight made-up weeks of many hospitals that do not exist. */
#[Signature('demo:hospital-app')]
#[Description('Fill the page Hospital app of HQ on a test system')]
final class MakeDemoHospitalApp extends Command
{
    /** For each step: how many of 100 do it. Packing was made better four weeks ago. */
    private const array STEPS = ['form' => 91, 'papers' => 74, 'pack' => 38, 'questions' => 88, 'times' => 79, 'read' => 63, 'page' => 71, 'after' => 68];

    private const array ASKS = ['operation' => 9, 'round' => 14, 'worse' => 4, 'pain' => 12, 'toilet' => 21, 'water' => 26, 'warm' => 11, 'talk' => 7, 'home' => 8];

    public function handle(AppRules $rules): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($rules): void {
            DB::select("select pg_advisory_xact_lock(hashtext('hospital-app'))");
            $first = AppCounts::first(Country::here(), $rules);
            DB::table('hospital_app_weeks')->where('week', '>=', $first->toDateString())->delete();

            foreach (range(0, 7) as $n) {
                $week = $first->copy()->addWeeks($n)->toDateString();
                // The first week has too few hospitals: it has to stay hidden.
                $add = fn (string $key, int $of, int $done, array $waits) => DB::table('hospital_app_weeks')->insert(['week' => $week, 'key' => $key, 'centres' => $n === 0 ? 3 : 5 + $n, 'of' => $of, 'done' => $done, 'waits' => json_encode($waits), 'counted_at' => now()]);

                foreach (self::STEPS as $key => $share) {
                    $of = 24 + 8 * $n;
                    $add($key, $of, intdiv($of * ($key === 'pack' && $n > 3 ? $share + 21 : $share), 100), []);
                }

                foreach (self::ASKS as $key => $many) {
                    $of = $many + $n * 2 + 4;
                    $late = intdiv($of, 9);
                    $add($key, $of, $of - intdiv($late, 2), [$of - 2 * $late, $late, 0, $late]);
                }
            }

            if (DB::table('hospital_app_changes')->where('by', 'Demo')->doesntExist()) {
                foreach ([['pack', 4, 'Made-up example: the list for the bag has bigger boxes to tap, and shorter words.'], ['home', 0, 'Made-up example: the box for a question stands on top of the page for home.']] as [$key, $weeks, $words]) {
                    DB::table('hospital_app_changes')->insert(['id' => (string) str()->uuid(), 'key' => $key, 'words' => $words, 'by' => 'Demo', 'created_at' => now()->subWeeks($weeks)]);
                }
            }
        });
        $this->components->info('Filled.');

        return self::SUCCESS;
    }
}
