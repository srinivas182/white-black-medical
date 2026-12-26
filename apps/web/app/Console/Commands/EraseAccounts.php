<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Privacy\Leaving;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounts:erase')]
#[Description('Erase accounts that their owners deleted a week ago')]
final class EraseAccounts extends Command
{
    public function handle(Leaving $leaving): int
    {
        $this->components->info("{$leaving->eraseDue()} erased.");

        $this->components->info("{$leaving->clearOldMessages()} old messages of HQ cleared.");

        return self::SUCCESS;
    }
}
