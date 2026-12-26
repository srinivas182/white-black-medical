<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Programmes\ProgrammeReminders;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('care:remind')]
#[Description('Remind patients of the next visit of their care programme')]
final class RemindCare extends Command
{
    public function handle(CentreContext $context, ProgrammeReminders $reminders): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $reminders->centre($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} reminders.");

        return self::SUCCESS;
    }
}
