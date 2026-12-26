<?php

declare(strict_types=1);

namespace App\Backup;

use App\Passport\Paper;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Makes one locked backup of the whole database. The rows are counted in the same moment, so a restore can be compared. */
final readonly class BackupMaker
{
    public const string FROM = 'pgsql_backup';

    public function __construct(private Postgres $postgres) {}

    public function make(): Backup
    {
        $start = microtime(true);
        $path = 'backups/'.config()->string('platform.cell').'/'.now()->utc()->format('Y/m/d-His').'-'.bin2hex(random_bytes(3)).'.bwm';
        $tables = $sums = [];

        try {
            $key = config()->string('platform.backup.public_key', '') ?: throw new RuntimeException('There is no key for backups yet. Run "php artisan backup:key".');
            $file = tmpfile() ?: throw new RuntimeException('No room for a temporary file.');
            $db = DB::connection(self::FROM);

            // One snapshot for the count and the backup.
            [$tables, $sums] = $db->transaction(function () use ($db, $file, $key): array {
                $db->statement('set transaction isolation level repeatable read');
                $snapshot = (string) $db->scalar('select pg_export_snapshot()');
                $counts = [self::count(self::FROM), self::sums(self::FROM)];
                $this->postgres->dump(config()->array('database.connections.'.self::FROM), $snapshot, $file, $key);

                return $counts;
            });
            rewind($file);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $file);
            $bytes = (int) (fstat($file)['size'] ?? 0);
            rewind($file);
            self::disk()->writeStream($path, $file) || throw new RuntimeException('The backup could not be stored.');

            return Backup::create(['path' => $path, 'state' => 'made', 'bytes' => $bytes, 'sha256' => hash_final($hash), 'seconds' => (int) ceil(microtime(true) - $start), 'tables' => $tables, 'sums' => $sums, 'files' => $this->papers()]);
        } catch (Throwable $e) {
            report($e);

            // HQ sees it on the page Safety. A backup that fails in silence is the worst one.
            return Backup::create(['path' => $path, 'state' => 'failed', 'reason' => mb_substr($e->getMessage(), 0, 300), 'seconds' => (int) ceil(microtime(true) - $start), 'tables' => $tables, 'files' => ['known' => 0, 'missing' => 0]]);
        }
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.backup.disk'));
    }

    /** @return array<string, int> */
    public static function count(string $connection): array
    {
        $db = DB::connection($connection);
        $counts = [];

        foreach ($db->select("select tablename from pg_tables where schemaname = 'public' order by tablename") as $table) {
            $counts[$table->tablename] = (int) $db->table($table->tablename)->count();
        }

        return $counts;
    }

    /**
     * Every amount of money, added up per column. A table can have all its rows and still hold other numbers.
     *
     * @return array<string, int>
     */
    public static function sums(string $connection): array
    {
        $db = DB::connection($connection);
        $sums = [];

        foreach ($db->select("select c.table_name as name, c.column_name as cents from information_schema.columns c join pg_tables t on t.schemaname = 'public' and t.tablename = c.table_name
            where c.table_schema = 'public' and right(c.column_name, 6) = '_cents' and c.data_type in ('integer', 'bigint') order by c.table_name, c.column_name") as $column) {
            $sums["{$column->name}.{$column->cents}"] = (int) $db->table($column->name)->sum($column->cents);
        }

        return $sums;
    }

    /**
     * Papers lie on their own disk, which the hosting copies. Here we only look if they are still there.
     *
     * @return array{known: int, missing: int}
     */
    private function papers(): array
    {
        $disk = Storage::disk(config()->string('platform.papers_disk'));

        return ['known' => Paper::query()->count(), 'missing' => Paper::query()->inRandomOrder()->limit(200)->get()->reject(fn (Paper $p): bool => $disk->exists($p->path()))->count()];
    }
}
