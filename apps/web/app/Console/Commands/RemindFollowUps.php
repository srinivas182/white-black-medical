<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\FollowUps\FollowDesk;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** One message in the morning for whoever has something to do for a patient on this day. */
#[Signature('follow:morning')]
#[Description('Tell the care team that something has to be done for a patient today')]
final class RemindFollowUps extends Command
{
    public function handle(CentreContext $context, FollowDesk $desk): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $desk->morning($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} messages.");

        return self::SUCCESS;
    }
}
