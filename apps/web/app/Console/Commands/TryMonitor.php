<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoMonitors;
use App\Monitors\MonitorDoor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Plays a monitor, to try the door and the page without a device. */
#[Signature('monitor:try {place : Number of the centre} {key : Key of the monitor} {--minutes=10 : How many minutes back} {--gap= : Leave out the last minutes}')]
#[Description('Send made-up numbers like a monitor. Never on the live system')]
final class TryMonitor extends Command
{
    public function handle(MonitorDoor $door): int
    {
        if (app()->isProduction()) {
            $this->components->error('Made-up numbers never go into the live system.');

            return self::FAILURE;
        }

        $minutes = max(1, min(180, (int) $this->option('minutes')));
        $gap = max(0, (int) $this->option('gap'));
        $said = [];

        for ($ago = $minutes; $ago >= $gap; $ago--) {
            $said[] = ['at' => now()->subMinutes($ago)->format('Y-m-d\TH:i:s.v\Z'), 'rows' => DemoMonitors::made($ago)];
        }

        $answer = $door->say((string) $this->argument('place'), (string) $this->argument('key'), now()->format('Y-m-d\TH:i:s.v\Z'), $said);
        $this->components->info((string) json_encode($answer['body']));

        return $answer['status'] === 200 ? self::SUCCESS : self::FAILURE;
    }
}
