<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use App\Wards\CallDesk;
use App\Wards\RoundDesk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Runs each minute. When nobody answered a ward in the time of the hospital, the next person gets a message. */
#[Signature('wards:calls')]
#[Description('Tell the next person when nobody answered a ward')]
final class WatchWardCalls extends Command
{
    public function handle(CentreContext $context): int
    {
        $told = 0;

        foreach (Centre::query()->where(['status' => 'active', 'package' => 'hospital', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            try {
                $told += $context->run($centre->id, fn (): int => app(RoundDesk::class)->on($centre) ? app(CallDesk::class)->late($centre) : 0);
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$told} calls went on.");

        return self::SUCCESS;
    }
}
