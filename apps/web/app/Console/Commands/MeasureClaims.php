<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\ClaimStart\ClaimMeasure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('claims:measure')]
#[Description('Once a night: how claims do in all centres, and what a centre needs before its first real one. For the page Claims live of HQ.')]
final class MeasureClaims extends Command
{
    public function handle(ClaimMeasure $measure): int
    {
        $this->components->info("{$measure->run()} centres measured.");

        return self::SUCCESS;
    }
}
