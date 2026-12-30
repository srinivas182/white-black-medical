<?php

declare(strict_types=1);

namespace App\CellSetup;

use App\Backup\BackupMaker;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Watch\Cell;

/** What a cell can say about itself: numbers, and marks of its keys that show nothing of them. */
final readonly class CellFacts
{
    /** @return array{cell: string, country: string, phones: string, key: string} */
    public static function now(): array
    {
        $mark = fn (string $key): string => substr(hash_hmac('sha256', 'the same key?', $key), 0, 12);

        return ['cell' => config()->string('platform.cell'), 'country' => Country::here()->code, 'phones' => $mark(config()->string('platform.phone_index_key')), 'key' => $mark(config()->string('app.key'))];
    }

    /** @return array{cell: string, country: string, phones: string, key: string, hq: int, cells: list<string>, centres: int, ids: list<string>, tables: int, rows: array<string, int>} */
    public static function all(): array
    {
        // The user of the backup sees every row, also those that the program itself may not see.
        $rows = BackupMaker::count('pgsql_backup');

        return [
            ...self::now(), 'hq' => HqMember::query()->count(), 'cells' => array_values(Cell::query()->orderBy('name')->pluck('name')->map(fn (mixed $n): string => (string) $n)->all()), 'centres' => Centre::query()->count(),
            'ids' => array_values(Centre::query()->orderBy('id')->limit(50)->pluck('id')->map(fn (mixed $n): string => (string) $n)->all()), 'tables' => count($rows), 'rows' => array_filter($rows),
        ];
    }
}
