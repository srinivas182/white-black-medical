<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Twelve made-up months over many centres, for the page of HQ. */
#[Signature('demo:trends')]
#[Description('Write made-up trends on a test system')]
final class MakeDemoTrends extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        for ($ago = 12; $ago > 0; $ago--) {
            $month = now()->startOfMonth()->subMonths($ago)->toDateString();
            $centres = 34 - $ago * 2;
            $row = fn (string $cut, string $part, ?int $visits, int $miss = 11, int $wait = 21): array => ['month' => $month, 'cut' => $cut, 'part' => $part, 'centres' => $visits === null ? 0 : $centres, 'people' => $visits === null ? null : intdiv($visits, 20) * 10, 'visits' => $visits, 'missed' => $visits === null ? null : intdiv($visits * $miss, 1000) * 10, 'waited' => $visits, 'minutes' => $visits === null ? null : $visits * $wait, 'made_at' => now()];
            $rows = [$row('all', '', $centres * 410, 13 - intdiv(12 - $ago, 3), 26 - intdiv(12 - $ago, 2))];

            foreach (['0' => 40, '5' => 50, '18' => 120, '40' => 130, '65' => 70] as $part => $many) {
                $rows[] = $row('age', (string) $part, $centres * $many, 12, 0);
            }

            foreach ([1 => 95, 80, 70, 65, 75, null, null] as $part => $many) {
                $rows[] = $row('weekday', (string) $part, $many === null ? null : $centres * $many, $part === 1 ? 15 : 10, $part === 1 ? 31 : 20);
            }

            DB::table('hq_trends')->insertOrIgnore($rows);
            // Two months with too few hospitals.
            $many = 14 - $ago;
            $nights = $many * 5200;
            $people = $many * 760;
            DB::table('hospital_trends')->insertOrIgnore(['month' => $month, 'made_at' => now(), ...($ago > 10 ? ['hospitals' => 0] : [
                'hospitals' => $many + 3, 'nights' => $nights, 'taken' => intdiv($nights * (70 + $ago % 4 * 3), 100), 'people' => $people, 'stays' => $people, 'stayed' => intdiv($people * (45 + $ago % 3), 10), 'waited' => $people, 'minutes' => $people * (64 + $ago * 3), 'unplanned' => intdiv($people * 58, 100), 'older' => intdiv($people * 31, 100),
                'few' => $ago === 1 ? 6 : null, 'writes' => $ago === 1 ? 11 : null,
            ])]);
        }

        $this->components->info('The trends are ready.');

        return self::SUCCESS;
    }
}
