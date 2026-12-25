<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Updates\Beat;
use App\Updates\UpdateCounter;
use App\Updates\UpdateDesk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('updates:watch')]
#[Description('Read the numbers of updates, and take back what makes errors')]
final class WatchUpdates extends Command
{
    public function handle(UpdateCounter $counter, UpdateDesk $desk): int
    {
        // Two signs of life for the health check: this timer, and the workers behind it.
        Cache::put('beat:timer', now()->getTimestamp(), 3600);
        Beat::dispatch();
        $counter->keep();
        $did = $desk->watch();
        $this->components->info($did === [] ? 'Nothing to do.' : implode(', ', $did).'.');

        return self::SUCCESS;
    }
}
