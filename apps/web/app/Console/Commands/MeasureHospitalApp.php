<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\HospitalApp\AppMeasure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('hospital-app:measure')]
#[Description('Once a night: where patients of all hospitals stop in the app, and what they ask. Sums only.')]
final class MeasureHospitalApp extends Command
{
    public function handle(AppMeasure $measure): int
    {
        $measure->run();
        // Without this the watch says in the morning that it is missing.
        DB::table('night_counts')->upsert([['key' => 'the hospital app', 'counted_at' => now()]], ['key'], ['counted_at']);
        $this->components->info('Measured.');

        return self::SUCCESS;
    }
}
