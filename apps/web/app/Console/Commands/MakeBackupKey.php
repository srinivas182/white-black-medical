<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backup\BackupLock;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The private key opens every backup. It belongs in a safe, with a second copy in another place, and never on the live server. */
#[Signature('backup:key {file : Where the private key is written}')]
#[Description('Make the two keys for backups')]
final class MakeBackupKey extends Command
{
    public function handle(): int
    {
        $file = (string) $this->argument('file');

        if (file_exists($file)) {
            $this->components->error('This file is there already. An old key is still needed for old backups.');

            return self::FAILURE;
        }

        $keys = BackupLock::newKeys();
        $mask = umask(0o077);
        $written = file_put_contents($file, $keys['private']."\n");
        umask($mask);

        if ($written === false) {
            $this->components->error('The file could not be written.');

            return self::FAILURE;
        }

        $this->line("BACKUP_PUBLIC_KEY={$keys['public']}");
        $this->components->warn("The private key is in {$file}. Take it off this machine, into two safes. Without it no backup can be opened.");

        return self::SUCCESS;
    }
}
