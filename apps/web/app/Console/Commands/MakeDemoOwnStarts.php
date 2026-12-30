<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Demo\DemoOwnStart;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:own-starts {--others : With made-up practices for the page of HQ}')]
#[Description('Lets doctors begin alone on a test system')]
final class MakeDemoOwnStarts extends Command
{
    public function handle(DemoOwnStart $demo): int
    {
        if (app()->isProduction()) {
            $this->components->error('Never on the live system.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->option('others') ? $demo->others(Country::here()) : $demo->open(Country::here()));
        $this->components->info('Doctors can begin alone here.');

        return self::SUCCESS;
    }
}
