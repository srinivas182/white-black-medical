<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\FollowUps\ResultHands;
use App\Imaging\ImageHands;
use App\Lab\LabSigning;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('results:watch')]
#[Description('Tell more people about a result that cannot wait and that nobody has confirmed')]
final class WatchResults extends Command
{
    public function handle(CentreContext $context, LabSigning $signing, ResultHands $hands, ImageHands $pictures): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $hands->pass($centre) + $pictures->pass($centre) + $signing->watch($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} messages.");

        return self::SUCCESS;
    }
}
