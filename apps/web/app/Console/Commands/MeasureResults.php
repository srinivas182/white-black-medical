<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\ResultWatch\ResultMeasure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('results:measure')]
#[Description('Once a night: how results do in all centres, and what a centre still needs. For the page Results of HQ.')]
final class MeasureResults extends Command
{
    public function handle(ResultMeasure $measure): int
    {
        $measure->run();
        $this->components->info('Measured.');

        return self::SUCCESS;
    }
}
