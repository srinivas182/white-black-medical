<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Booking\BookingWatch;
use App\Centres\Centre;
use App\FirstWeeks\FirstWeeks;
use App\Moving\ImportBook;
use App\OwnStart\Beginning;
use App\Start\StartGuide;
use App\Start\StartRules;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('starts:watch')]
#[Description('See how far new centres are and how booking goes, and throw away old lists that nobody finished')]
final class WatchStarts extends Command
{
    public function handle(CentreContext $context, StartRules $rules): int
    {
        $gone = $seen = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $gone += $context->run($centre->id, fn (): int => app(ImportBook::class)->forgetOld());

                if ($centre->created_at->gte(now()->subDays($rules->watchDays))) {
                    $context->run($centre->id, function () use ($centre): void {
                        app(StartGuide::class)->look($centre);
                        app(BookingWatch::class)->look($centre);
                    });
                    app(FirstWeeks::class)->look($centre, $context);
                    $seen++;
                }
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        app(FirstWeeks::class)->forget();
        app(Beginning::class)->endOld();
        $this->components->info("{$seen} new centres, {$gone} old lists thrown away.");

        return self::SUCCESS;
    }
}
