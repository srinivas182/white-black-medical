<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Watch\AlarmDesk;
use App\Watch\CellTalk;
use App\Watch\MinuteBook;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('watch:look')]
#[Description('Each minute: is something broken, and who has to know? Also talks to the other cells.')]
final class WatchAll extends Command
{
    public function handle(MinuteBook $book, AlarmDesk $desk, CellTalk $talk): int
    {
        $book->keep();
        $did = $desk->run();

        try {
            $talk->speak();
        } catch (Throwable $e) {
            // The others notice that we are silent. Our own alarms are out already.
            report($e);
        }

        $this->components->info($did === [] ? 'Nothing to do.' : implode(', ', $did).'.');

        return self::SUCCESS;
    }
}
