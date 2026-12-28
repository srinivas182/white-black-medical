<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Hosting\CellMeasure;
use App\Hosting\JobTimes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cell:measure')]
#[Description('Once a night: how big is this cell? For the page Room and cost of HQ.')]
final class MeasureCell extends Command
{
    public function handle(CellMeasure $measure, JobTimes $jobs): int
    {
        $measure->run();
        $jobs->forget();
        $this->components->info('Measured.');

        return self::SUCCESS;
    }
}
