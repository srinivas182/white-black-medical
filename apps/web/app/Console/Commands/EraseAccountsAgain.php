<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Privacy\Leaving;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounts:erase-again')]
#[Description('After a backup was put back: erase the people again who were erased since')]
final class EraseAccountsAgain extends Command
{
    public function handle(Leaving $leaving): int
    {
        $this->components->info("{$leaving->eraseAgain()} erased again.");

        return self::SUCCESS;
    }
}
