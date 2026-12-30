<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\AfterHome\AfterDesk;
use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Each hour in the daytime. */
#[Signature('home:ask')]
#[Description('Ask patients how they are some days after they went home')]
final class AskAfterHome extends Command
{
    public function handle(CentreContext $context): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'package' => 'hospital', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => app(AfterDesk::class)->ask($centre));
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} messages.");

        return self::SUCCESS;
    }
}
