<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Buying\OrderWatch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:watch')]
#[Description('Tell both sides when an answer, a delivery or a solution is late')]
final class WatchOrders extends Command
{
    public function handle(OrderWatch $watch): int
    {
        $this->components->info("{$watch->look()} late things told.");

        return self::SUCCESS;
    }
}
