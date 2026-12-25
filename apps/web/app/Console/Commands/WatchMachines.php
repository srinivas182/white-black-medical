<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Machines\MachineWatch;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('machines:watch')]
#[Description('Remind of services, tests, loans that end and prices that end')]
final class WatchMachines extends Command
{
    public function handle(CentreContext $context, MachineWatch $watch): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $watch->centre($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $sent += $watch->shared();
        $this->components->info("{$sent} reminders.");

        return self::SUCCESS;
    }
}
