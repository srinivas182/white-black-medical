<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Backup\BackupMaker;
use RuntimeException;

/**
 * Which accounts were erased. It lies beside the backups and not in the database, because the database is what gets put back.
 * One empty file per account, with a number that says nothing about the person.
 */
final readonly class Gone
{
    public function note(string $id): void
    {
        BackupMaker::disk()->put($this->folder().'/'.$id, '-') || throw new RuntimeException('The list of erased accounts cannot be written.');
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_map(basename(...), BackupMaker::disk()->files($this->folder()));
    }

    private function folder(): string
    {
        return 'erased/'.config()->string('platform.cell');
    }
}
