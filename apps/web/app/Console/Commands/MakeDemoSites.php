<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A made-up second site, only for looking at the page. */
#[Signature('demo:second-site {--gone : Take it away again}')]
#[Description('Fill the page Second site on a test system')]
final class MakeDemoSites extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        if ($this->option('gone')) {
            Cache::forget('site:demo');

            return self::SUCCESS;
        }

        $words = ['follows' => 'Yes', 'fresh' => 'It has everything', 'program' => '2.31.0', 'keys' => 'A locked word opens here', 'files' => '9 min behind', 'disk' => '61% free', 'clock' => '0 s apart', 'people' => '3 people', 'calls' => 'A service is connected', 'takes' => 'Yes'];
        Cache::put('site:demo', ['site' => 'b', 'behind' => 0, 'heard' => now()->getTimestamp(), 'looks' => array_map(fn (string $k): array => ['key' => $k, 'ok' => $k !== 'files', 'hard' => in_array($k, ['follows', 'program', 'keys', 'people'], true), 'words' => $words[$k]], array_keys($words))], 86400);

        if (DB::table('site_practices')->where('by', 'Demo')->doesntExist()) {
            $rows = [[176, 1260, 14, true, true, 'The address was turned by hand, and nobody had the password of the hosting at hand'], [148, 900, null, false, true, 'The keys were not the same. Nothing was switched'], [121, 552, 3, true, true, 'The second person was asleep. Now both get the call'], [64, 318, 0, true, true, 'Turning the first site off took the longest'], [27, 224, 0, true, true, 'It went as it is written']];
            DB::table('site_practices')->insert(array_map(fn (array $r): array => ['day' => now()->subDays($r[0])->toDateString(), 'seconds' => $r[1], 'lost' => $r[2], 'ok' => $r[3], 'real' => $r[4], 'words' => $r[5], 'by' => 'Demo', 'key' => (string) Str::uuid(), 'created_at' => now()], $rows));
        }

        return self::SUCCESS;
    }
}
