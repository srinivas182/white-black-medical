<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimLink;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Goes on with everything that waits for an answer of a medical aid. */
#[Signature('claims:carry {--morning : Also ask about everybody who comes in the next days}')]
#[Description('Try questions and claims again that wait for an answer of a medical aid')]
final class CarryClaims extends Command
{
    public function handle(CentreContext $context): int
    {
        $tried = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            $work = function (callable $do) use ($context, $centre): mixed {
                try {
                    return $context->run($centre->id, $do(...));
                } catch (Throwable $e) {
                    // One centre or one claim with a problem must not stop the others.
                    report($e);

                    return null;
                }
            };
            $this->option('morning') && $work(fn (): int => app(ClaimLink::class)->morning($centre));

            foreach ($work(fn (): array => app(ClaimLink::class)->on($centre) ? app(ClaimLink::class)->due() : []) ?? [] as $id) {
                if ($work(fn (): bool => app(ClaimLink::class)->depart($id)) === true) {
                    $work(fn () => app(ClaimLink::class)->carry($id, $centre));
                    $tried++;
                }
            }

            foreach ($work(fn (): array => app(ClaimLink::class)->awaiting($centre)) ?? [] as $id) {
                $work(fn (): bool => app(ClaimLink::class)->outcome($id, $centre));
            }

            $this->option('morning') && $work(fn (): bool => app(ClaimAnswers::class)->warn($centre));
            $work(fn () => app(ClaimLink::class)->look($centre));
        }

        $this->components->info("{$tried} tried.");

        return self::SUCCESS;
    }
}
