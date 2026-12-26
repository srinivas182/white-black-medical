<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Finance\Costs;
use App\Finance\Months;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('finance:watch')]
#[Description('Write down the costs that come back every month')]
final class WatchFinance extends Command
{
    public function handle(CentreContext $context, Costs $costs, Updates $updates): int
    {
        $n = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $n += $updates->has(Months::UPDATE, $centre) ? $context->run($centre->id, fn (): int => $costs->bringRepeats(Country::of($centre->country))) : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->components->info("{$n} costs written down.");

        return self::SUCCESS;
    }
}
