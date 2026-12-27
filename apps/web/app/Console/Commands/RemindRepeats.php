<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Repeats\RepeatReminders;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('repeats:remind')]
#[Description('Remind patients of the next pack, and of what waits at the counter')]
final class RemindRepeats extends Command
{
    public function handle(CentreContext $context, RepeatReminders $reminders): int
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
