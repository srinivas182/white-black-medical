<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\WardPlan\WardPlanSums;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('wards:count')]
#[Description('Once a night: how many wards of each hospital work with it. For the page Ward by ward of HQ.')]
final class CountWards extends Command
{
    public function handle(WardPlanSums $sums): int
    {
        $sums->run();
        $this->components->info('Counted.');

        return self::SUCCESS;
    }
}
