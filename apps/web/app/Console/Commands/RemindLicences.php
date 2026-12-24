<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Shop\Licences;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('licences:remind')]
#[Description('Tell vendors that a licence ends in 60, 30 or 7 days')]
final class RemindLicences extends Command
{
    public function handle(Licences $licences): int
    {
        $this->components->info("{$licences->remind()} reminders.");

        return self::SUCCESS;
    }
}
