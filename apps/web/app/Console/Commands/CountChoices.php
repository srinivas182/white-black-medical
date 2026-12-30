<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Library\Choices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('choices:count')]
#[Description('Once a night: how many centres have chosen which setting. Only sums, never fewer than five centres.')]
final class CountChoices extends Command
{
    public function handle(Choices $choices): int
    {
        $this->components->info("{$choices->run()} centres counted.");

        return self::SUCCESS;
    }
}
