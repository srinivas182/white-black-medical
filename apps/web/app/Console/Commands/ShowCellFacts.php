<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\CellSetup\CellFacts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cell:facts')]
#[Description('What this cell is: numbers only, no name and no key. For cell:setup.')]
final class ShowCellFacts extends Command
{
    public function handle(): int
    {
        $this->line(json_encode(CellFacts::all(), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
