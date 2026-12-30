<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\HospitalReports\Nights;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('wards:nights')]
#[Description('Write down how many beds each ward had last night')]
final class CountNights extends Command
{
    public function handle(CentreContext $context, Nights $nights): int
    {
        $lines = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $lines += $context->run($centre->id, fn (): int => $nights->write($centre));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->components->info("{$lines} wards counted.");

        return self::SUCCESS;
    }
}
