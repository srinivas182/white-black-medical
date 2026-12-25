<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backup\BackupMaker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('backup:make')]
#[Description('Make a locked backup of the database of this cell')]
final class MakeBackup extends Command
{
    public function handle(BackupMaker $maker): int
    {
        $backup = $maker->make();

        if ($backup->state === 'failed') {
            $this->components->error("No backup: {$backup->reason}");

            return self::FAILURE;
        }

        $this->components->info("{$backup->path}, ".number_format($backup->bytes / 1024).' kB, '.count($backup->tables)." tables, {$backup->seconds} seconds.");

        return self::SUCCESS;
    }
}
