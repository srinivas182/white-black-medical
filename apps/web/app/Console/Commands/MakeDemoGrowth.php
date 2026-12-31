<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Hosting\CellMeasure;
use App\Hosting\HostingRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:growth')]
#[Description('Made-up prices for the page "The next cells", on a test system')]
final class MakeDemoGrowth extends Command
{
    /** Round numbers without any meaning. No offer of a hosting stands behind them. */
    private const array CENTS = ['servers' => 500_000, 'workers' => 100_000, 'database' => 300_000, 'memory' => 50_000, 'other' => 50_000, 'db_gb' => 1_000, 'file_gb' => 100, 'messages' => 1_000];

    public function handle(CellMeasure $measure, HostingRules $rules): int
    {
        if (app()->isProduction()) {
            $this->components->error('Never on the live system.');

            return self::FAILURE;
        }

        foreach (array_intersect_key(self::CENTS, $rules->numbers) as $key => $cents) {
            DB::table('hosting_numbers')->where('key', $key)->exists() || DB::table('hosting_numbers')->insert(['key' => $key, 'value' => $cents, 'source' => 'Made up for this test system', 'by' => 'Made up', 'created_at' => now()]);
        }

        DB::table('cell_sizes')->exists() || $measure->run();
        $this->components->info('Made-up prices are there.');

        return self::SUCCESS;
    }
}
