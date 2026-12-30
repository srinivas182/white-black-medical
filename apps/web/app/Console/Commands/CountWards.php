<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\StartDays\StartStates;
use App\WardPlan\WardPlanSums;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('wards:count')]
#[Description('Once a night: how many wards of each hospital work with it, and how far theatre and emergency are. For HQ.')]
final class CountWards extends Command
{
    public function handle(WardPlanSums $sums, StartStates $starts): int
    {
        $sums->run();
        $starts->run();
        // Without this the watch says in the morning that it is missing.
        DB::table('night_counts')->upsert([['key' => 'wards', 'counted_at' => now()]], ['key'], ['counted_at']);
        $this->components->info('Counted.');

        return self::SUCCESS;
    }
}
