<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Tenancy\CentreSeparation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Runs before every release: a release stops when one table is not protected. */
#[Signature('separation:check')]
#[Description('Check that no centre can read the records of another centre')]
final class CheckSeparation extends Command
{
    public function handle(CentreSeparation $separation): int
    {
        $problems = $separation->problems();

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $this->components->info('Every centre table is protected.');

        return self::SUCCESS;
    }
}
