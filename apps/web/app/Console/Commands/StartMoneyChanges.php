<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Safety\MoneyChange;
use App\Safety\MoneyChanges;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('money:changes')]
#[Description('Start new accounts for the money of patients when their waiting time is over')]
final class StartMoneyChanges extends Command
{
    public function handle(CentreContext $context): int
    {
        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $context->run($centre->id, function () use ($centre): void {
                    foreach (MoneyChange::query()->where('state', 'agreed')->where('starts_at', '<=', now())->get() as $change) {
                        app(MoneyChanges::class)->start($change, Country::of($centre->country));
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }
}
