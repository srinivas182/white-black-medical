<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Connections\SendFailed;
use App\Push\PushReceipts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('push:receipts')]
#[Description('Ask if notifications reached the phones, and send the others by SMS')]
final class WatchPush extends Command
{
    public function handle(PushReceipts $receipts): int
    {
        try {
            $this->components->info("{$receipts->look()} with news.");
        } catch (SendFailed $failed) {
            // The next run asks again.
            $this->components->warn($failed->getMessage());
        }

        return self::SUCCESS;
    }
}
