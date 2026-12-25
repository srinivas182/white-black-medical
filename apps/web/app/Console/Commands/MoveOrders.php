<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Buying\BranchDesk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:move')]
#[Description('Give an order to the next branch when nobody answered in time')]
final class MoveOrders extends Command
{
    public function handle(BranchDesk $desk): int
    {
        $this->components->info("{$desk->moveLate()} orders went to the next branch.");

        return self::SUCCESS;
    }
}
