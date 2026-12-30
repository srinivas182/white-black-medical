<?php

declare(strict_types=1);

namespace App\Backup;

use App\Security\KeyVault;
use App\Tenancy\CentreSeparation;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Puts a backup into an empty database, looks if everything is there and can be read, and throws the database away. */
final readonly class RestoreCheck
{
    private const string TO = 'pgsql_restore';

    public function __construct(private Postgres $postgres, private KeyVault $vault) {}

    public function run(Backup $backup, string $privateKey): RestoreTest
    {
        $start = microtime(true);
        $name = 'bwm_restore_'.now()->utc()->format('ymdHis').'_'.bin2hex(random_bytes(2));
        $base = config()->array('database.connections.'.self::TO);
        $checks = [];

        try {
            DB::connection(self::TO)->statement("create database {$name}");
            config(['database.connections.restored' => $target = [...$base, 'database' => $name]]);
            $checks[] = $this->check('The file is the one that was made', fn (): string => $this->sameFile($backup));
            $checks[] = $this->check('It opens and goes back into an empty database', function () use ($backup, $target, $privateKey): string {
                $this->postgres->restore($target, BackupMaker::disk()->readStream($backup->path) ?? throw new RuntimeException('The file is gone.'), $privateKey);
                // Fresh out of a file the database knows no numbers of its tables, and simple questions can take many minutes.
                DB::connection('restored')->statement('analyze');

                return '';
            });
            $checks[] = $this->check('Every table has as many rows as before', fn (): string => $this->sameRows($backup));
            $checks[] = $this->check('The money is the same, to the cent', fn (): string => $this->sameMoney($backup));
            $checks[] = $this->check('No centre can read another centre', fn (): string => $this->separated());
            $checks[] = $this->check('Locked words can be read with the key of their centre', fn (): string => $this->readable());
        } catch (Throwable $e) {
            report($e);
            $checks[] = ['title' => 'The test could run', 'ok' => false, 'note' => mb_substr($e->getMessage(), 0, 240)];
        } finally {
            DB::purge('restored');
            DB::connection(self::TO)->statement("drop database if exists {$name}");
            DB::purge(self::TO);
        }

        return RestoreTest::create(['backup_id' => $backup->id, 'ok' => ! in_array(false, array_column($checks, 'ok'), true), 'seconds' => (int) ceil(microtime(true) - $start), 'checks' => $checks]);
    }

    /**
     * @param  callable(): string  $work
     * @return array{title: string, ok: bool, note: string}
     */
    private function check(string $title, callable $work): array
    {
        try {
            return ['title' => $title, 'ok' => true, 'note' => $work()];
        } catch (Throwable $e) {
            return ['title' => $title, 'ok' => false, 'note' => mb_substr($e->getMessage(), 0, 240)];
        }
    }

    private function sameFile(Backup $backup): string
    {
        $hash = hash_init('sha256');
        hash_update_stream($hash, BackupMaker::disk()->readStream($backup->path) ?? throw new RuntimeException('The file is gone.'));

        return hash_equals((string) $backup->sha256, hash_final($hash)) ? '' : throw new RuntimeException('The file has changed since it was made.');
    }

    private function sameRows(Backup $backup): string
    {
        $now = BackupMaker::count('restored');
        $wrong = array_keys(array_filter($backup->tables, fn (int $rows, string $table): bool => ($now[$table] ?? -1) !== $rows, ARRAY_FILTER_USE_BOTH));

        return $wrong === [] ? count($now).' tables, '.number_format(array_sum($now), 0, '.', ',').' rows' : throw new RuntimeException('Different: '.implode(', ', array_slice($wrong, 0, 8)));
    }

    private function sameMoney(Backup $backup): string
    {
        if ($backup->sums === null) {
            return 'This backup was made before the money was added up.';
        }

        $now = BackupMaker::sums('restored');
        $wrong = array_keys(array_filter($backup->sums, fn (int $cents, string $of): bool => ($now[$of] ?? null) !== $cents, ARRAY_FILTER_USE_BOTH));

        return $wrong === [] ? count($now).' amounts of money added up' : throw new RuntimeException('Different: '.implode(', ', array_slice($wrong, 0, 8)));
    }

    private function separated(): string
    {
        // The user of this test may skip row security, so only the tables count here.
        $problems = array_filter((new CentreSeparation(DB::connection('restored')))->problems(), fn (string $p): bool => str_starts_with($p, 'Table'));

        return $problems === [] ? '' : throw new RuntimeException(implode(' ', $problems));
    }

    private function readable(): string
    {
        $row = DB::connection('restored')->table('staff_members')->join('centres', 'centres.id', '=', 'staff_members.centre_id')->select(['staff_members.name', 'centres.locked_key'])->inRandomOrder()->first();

        if ($row === null) {
            return 'There is no centre in it yet.';
        }

        (new Encrypter($this->vault->open((string) $row->locked_key), 'aes-256-gcm'))->decryptString((string) $row->name);

        return '';
    }
}
