<?php

declare(strict_types=1);

namespace App\Updates;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Shows that the workers work. */
final class Beat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put('beat:workers', now()->getTimestamp(), 3600);
    }
}
