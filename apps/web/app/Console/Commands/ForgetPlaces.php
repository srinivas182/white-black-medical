<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use App\Ways\WayProof;
use App\Ways\WayRules;
use Illuminate\Console\Command;

/** Signatures and photos belong to the record. Where a phone was does not. */
final class ForgetPlaces extends Command
{
    protected $signature = 'ways:forget';

    protected $description = 'Deletes old places of steps';

    public function handle(WayRules $rules, CentreContext $context): int
    {
        Centre::query()->select('id')->lazyById(200)->each(fn (Centre $c) => $context->run($c->id, fn (): int => WayProof::query()->whereNotNull('spot')->where('created_at', '<', now()->subDays($rules->number('placeDays')))->update(['spot' => null])));

        return self::SUCCESS;
    }
}
