<?php

declare(strict_types=1);

namespace App\CellSetup;

use App\Backup\BackupLock;
use App\Backup\BackupMaker;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Phone;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * The steps of the program to a new cell. It can be started again at any time: what is there stays.
 * To try it out everything happens in a database that is thrown away afterwards.
 *
 * @phpstan-type SetupRow array{key: string, state: 'done'|'already'|'stopped'|'failed'|'waits', words: string}
 * @phpstan-type SetupAsk array{cell: string, country: string, place: string, title: string, address: string, phone: string, person: string, other: string, secret: string, admin: string, adminPassword: string, test: bool}
 */
final class CellSetup
{
    public const string TRY_DATABASE = 'bwm_try_';

    private bool $tries = false;

    /** Where the private key of a try lies. Never one of a real cell. */
    private string $private = '';

    public function __construct(private readonly SetupRules $rules) {}

    /**
     * @param  SetupAsk  $ask
     * @param  ?Closure(SetupRow): void  $tell
     * @return list<SetupRow>
     */
    public function run(array $ask, SetupFile $file, ?Closure $tell = null): array
    {
        $work = [
            'machine' => fn (): array => $this->machine($file), 'country' => fn (): array => $this->country($ask, $file), 'keys' => fn (): array => $this->keys($ask, $file), 'database' => fn (): array => $this->database($ask, $file), 'tables' => fn (): array => $this->tables($file),
            'first' => fn (): array => $this->first($ask, $file), 'others' => fn (): array => $this->others($ask, $file), 'backup' => fn (): array => $this->backup($file), 'look' => fn (): array => $this->look($ask, $file),
        ];
        $rows = [];
        $on = true;

        foreach (array_keys(array_filter($this->rules->steps, fn (array $s): bool => $s['who'] === 'program')) as $key) {
            if (! $on) {
                $rows[] = ['key' => $key, 'state' => 'waits', 'words' => 'Waits for the step before'];

                continue;
            }

            try {
                [$state, $words] = $work[$key]();
            } catch (Throwable $e) {
                [$state, $words] = ['failed', $e->getMessage()];
            }

            $rows[] = $row = ['key' => $key, 'state' => $state, 'words' => mb_substr($file->hide(str_replace(array_filter([$ask['secret'], $ask['adminPassword']]), '(hidden)', $words)), 0, 300)];
            $tell === null || $tell($row);
            $on = in_array($state, ['done', 'already'], true);
        }

        return $rows;
    }

    /**
     * All steps twice, in a database that is thrown away: the second time has to change nothing.
     *
     * @param  ?Closure(SetupRow): void  $tell
     */
    public function try(?Closure $tell = null): bool
    {
        app()->isProduction() && throw new RuntimeException('Try it on a test system, never on the live one.');
        $mark = bin2hex(random_bytes(4));
        $folder = storage_path("framework/try-{$mark}");
        File::makeDirectory($folder, 0o700, true);
        $this->tries = true;
        $keys = BackupLock::newKeys();
        file_put_contents($this->private = "{$folder}/private.key", $keys['private']);
        $file = new SetupFile("{$folder}/env");
        // The users of the database are those of this computer. The database is new.
        $here = fn (string $of, string $what): string => (string) config("database.connections.{$of}.{$what}");
        $file->fill([
            'DB_HOST' => $here('pgsql', 'host'), 'DB_PORT' => $here('pgsql', 'port'), 'DB_DATABASE' => self::TRY_DATABASE.$mark, 'DB_USERNAME' => $here('pgsql', 'username'), 'DB_PASSWORD' => $here('pgsql', 'password'),
            'DB_OWNER_USERNAME' => $here('pgsql_owner', 'username'), 'DB_OWNER_PASSWORD' => $here('pgsql_owner', 'password'), 'DB_BACKUP_USERNAME' => $here('pgsql_backup', 'username'), 'DB_BACKUP_PASSWORD' => $here('pgsql_backup', 'password'),
            'PHONE_INDEX_KEY' => config()->string('platform.phone_index_key'), 'BACKUP_PUBLIC_KEY' => $keys['public'], 'BACKUP_DISK' => 'local', 'APP_ENV' => 'local', 'PLATFORM_DEMO' => 'false', 'PLATFORM_LAUNCH_GATE' => 'false',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ]);
        $ask = ['cell' => "try-{$mark}", 'country' => config()->string('platform.country'), 'place' => 'Only to try', 'title' => 'Only to try', 'address' => "https://try-{$mark}.example", 'phone' => '', 'person' => 'Made-up person', 'other' => config()->string('platform.cell').'|This cell|https://one.example', 'secret' => bin2hex(random_bytes(32)), 'admin' => $here('pgsql_restore', 'username'), 'adminPassword' => $here('pgsql_restore', 'password'), 'test' => true];
        $from = microtime(true);

        try {
            $rows = $this->run($ask, $file, $tell);
            $again = array_column($rows, 'state') === array_fill(0, count($rows), 'done') || ! in_array(false, array_map(fn (array $r): bool => in_array($r['state'], ['done', 'already'], true), $rows), true) ? $this->run($ask, $file) : [];
            // The machine is looked at, a backup is made and the cell is looked at each time. The rest was there.
            $same = $again !== [] && ! in_array(false, array_map(fn (array $r): bool => $r['state'] === 'already' || (in_array($r['key'], ['machine', 'backup', 'look'], true) && $r['state'] === 'done'), $again), true);
            $rows[] = ['key' => 'again', 'state' => $same ? 'done' : 'failed', 'words' => $same ? 'Started a second time: nothing was changed' : 'Started a second time: something changed, or it did not come so far'];
            $tell === null || $tell($rows[count($rows) - 1]);

            return $this->write($ask['cell'], true, $rows, $from);
        } finally {
            // The keys go first: they may not stay when the database does not answer.
            File::deleteDirectory($folder);
            [$this->tries, $this->private] = [false, ''];
            BackupMaker::disk()->deleteDirectory("backups/{$ask['cell']}");
            $this->base($file)->drop($ask['admin'], $ask['adminPassword']);
        }
    }

    /** @param  list<SetupRow>  $rows */
    public function write(string $cell, bool $try, array $rows, float $from, string $connection = ''): bool
    {
        $ok = ! in_array(false, array_map(fn (array $r): bool => in_array($r['state'], ['done', 'already'], true), $rows), true);
        DB::connection($connection === '' ? null : $connection)->table('cell_setup_runs')->insert(['cell' => $cell, 'try' => $try, 'ok' => $ok, 'version' => mb_substr(config()->string('platform.version'), 0, 60), 'seconds' => (int) ceil(microtime(true) - $from), 'steps' => json_encode($rows, JSON_THROW_ON_ERROR), 'created_at' => now()]);

        return $ok;
    }

    /** @return array{'done'|'stopped', string} */
    private function machine(SetupFile $file): array
    {
        $missing = array_values(array_filter(['pdo_pgsql', 'redis', 'sodium', 'openssl', 'intl'], fn (string $e): bool => ! extension_loaded($e)));

        if ($missing !== []) {
            return ['stopped', 'PHP needs: '.implode(', ', $missing)];
        }

        if (app()->configurationIsCached()) {
            return ['stopped', 'Settings are kept from before. Run php artisan config:clear, then start again.'];
        }

        return is_writable(is_file($file->path) ? $file->path : dirname($file->path)) ? ['done', 'PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION] : ['stopped', 'The file with the keys cannot be written here.'];
    }

    /**
     * Never guessed. A cell that thinks it is in another country writes wrong money, days, phones and papers.
     *
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'stopped', string}
     */
    private function country(array $ask, SetupFile $file): array
    {
        $code = $file->get('PLATFORM_COUNTRY');
        $said = mb_strtoupper($ask['country']);

        if ($code === '' && $said === '' || $file->get('PLATFORM_DATA_PLACE') === '' && $ask['place'] === '') {
            return ['stopped', 'Say in which country it works and where it stands: --country and --place'];
        }

        if ($code !== '' && $said !== '' && $code !== $said) {
            return ['stopped', "This server is set up for {$code}. A cell never changes its country."];
        }

        $country = Country::all()[$code === '' ? $said : $code] ?? null;

        if ($country === null) {
            return ['stopped', "This program does not know the country {$said}. It comes with an update, after its points are checked."];
        }

        if ($country->test && ! $ask['test'] && ! $this->tries) {
            return ['stopped', "{$country->title} is made up. Only a test cell may have it."];
        }

        return $file->fill(['PLATFORM_COUNTRY' => $country->code, 'PLATFORM_DATA_PLACE' => $ask['place']]) === 0 ? ['already', "{$country->title}, {$file->get('PLATFORM_DATA_PLACE')}"] : ['done', "{$country->title}, {$file->get('PLATFORM_DATA_PLACE')}"];
    }

    /**
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'stopped', string}
     */
    private function keys(array $ask, SetupFile $file): array
    {
        // These two come from the safe. A new one would make a cell that never finds a person of another one.
        $safe = array_values(array_filter(['PHONE_INDEX_KEY', 'BACKUP_PUBLIC_KEY'], fn (string $k): bool => $file->get($k) === ''));

        if ($safe !== []) {
            return ['stopped', implode(' and ', $safe).' has to come from the safe. Type it into '.basename($file->path).' on this server.'];
        }

        if ($file->get('PLATFORM_CELL') !== '' && $file->get('PLATFORM_CELL') !== $ask['cell']) {
            return ['stopped', "This server belongs to {$file->get('PLATFORM_CELL')} already."];
        }

        $new = fn (): string => bin2hex(random_bytes(24));
        $many = $file->fill([
            'PLATFORM_CELL' => $ask['cell'], 'PLATFORM_CELL_TEST' => $ask['test'] ? 'true' : 'false', 'APP_URL' => $ask['address'], 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_ENV' => 'production', 'APP_DEBUG' => 'false',
            'DB_DATABASE' => 'bwm', 'DB_USERNAME' => 'bwm_app', 'DB_PASSWORD' => $new(), 'DB_OWNER_USERNAME' => 'bwm_owner', 'DB_OWNER_PASSWORD' => $new(), 'DB_BACKUP_USERNAME' => 'bwm_backup', 'DB_BACKUP_PASSWORD' => $new(),
            'REDIS_PREFIX' => "{$ask['cell']}-", 'CACHE_PREFIX' => "{$ask['cell']}-",
        ]);

        return $many === 0 ? ['already', 'All are there, and none was changed'] : ['done', "{$many} made or written. Nobody has seen them"];
    }

    /**
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'stopped', string}
     */
    private function database(array $ask, SetupFile $file): array
    {
        $base = $this->base($file);

        if ($ask['admin'] === '') {
            return $base->opens() ? ['already', 'Both users can open it'] : ['stopped', 'Set CELL_ADMIN_USER and CELL_ADMIN_PASSWORD for this command.'];
        }

        try {
            $made = $base->make($ask['admin'], $ask['adminPassword']);
        } catch (PDOException $e) {
            return ['stopped', 'The database says: '.trim((string) preg_replace('/\s+/', ' ', $e->getMessage()))];
        }

        return $base->opens() ? [$made ? 'done' : 'already', $made ? 'Made, with a user that cannot change tables' : 'It was there'] : ['stopped', 'A user is there with another password. Type that password into the file.'];
    }

    /** @return array{'done'|'already'|'failed', string} */
    private function tables(SetupFile $file): array
    {
        $said = $this->artisan($file, ['migrate', '--database=pgsql_owner', '--force'], 900);

        return str_contains($said, 'Nothing to migrate') ? ['already', 'All are there'] : ['done', substr_count($said, ' DONE').' steps'];
    }

    /**
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'stopped', string}
     */
    private function first(array $ask, SetupFile $file): array
    {
        if ($this->facts($file)['hq'] > 0) {
            return ['already', 'Somebody of HQ can sign in'];
        }

        $phone = $this->tries ? (string) Phone::madeUp() : $ask['phone'];

        if ($phone === '' || $ask['person'] === '') {
            return ['stopped', 'Say who it is: --phone and --person'];
        }

        $this->artisan($file, ['hq:add', $phone, $ask['person']]);

        return ['done', 'Can sign in with the own phone'];
    }

    /**
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'stopped', string}
     */
    private function others(array $ask, SetupFile $file): array
    {
        $facts = $this->facts($file);
        [$name, $title, $address] = [...explode('|', $ask['other']), '', '', ''];

        if ($name === '') {
            return $facts['cells'] === [] ? ['stopped', 'No other cell is known. Start with --other, or with --alone for the very first cell.'] : ['already', 'Knows '.implode(', ', $facts['cells'])];
        }

        if ($name === '-') {
            return ['done', 'The very first cell, by your word'];
        }

        if (in_array($name, $facts['cells'], true)) {
            return ['already', "Knows {$name}"];
        }

        if (preg_match('/^[0-9a-f]{64}$/', $ask['secret']) !== 1) {
            return ['stopped', 'Set CELL_SECRET for this command. The other cell shows it once.'];
        }

        $this->artisan($file, ['cells:add', $name, $title, $address], 60, ['CELL_SECRET' => $ask['secret']]);

        return ['done', "Knows {$name}. They hear each other within a minute"];
    }

    /** @return array{'done', string} */
    private function backup(SetupFile $file): array
    {
        $this->artisan($file, ['backup:make'], 1800);

        if (! $this->tries) {
            return ['done', 'Made and locked'];
        }

        $this->artisan($file, ['backup:test', "--key={$this->private}"], 1800);

        return ['done', 'Made, locked, put back and compared'];
    }

    /**
     * Nothing of another cell may be in here, and its keys have to be its own.
     *
     * @param  SetupAsk  $ask
     * @return array{'done'|'already'|'failed', string}
     */
    private function look(array $ask, SetupFile $file): array
    {
        $this->artisan($file, ['separation:check']);
        $f = $this->facts($file);
        $own = CellFacts::now();
        $wrong = array_keys(array_filter([
            "it calls itself {$f['cell']}" => $f['cell'] !== $ask['cell'],
            "it works as if it were in {$f['country']}" => $f['country'] !== $file->get('PLATFORM_COUNTRY'),
            'people cannot be found, PHONE_INDEX_KEY is another one' => $this->tries && $f['phones'] !== $own['phones'],
            'it has the same key as this cell' => $this->tries && $f['key'] === $own['key'],
        ]));

        if ($wrong !== []) {
            return ['failed', ucfirst(implode('. ', $wrong))];
        }

        // Somebody works there already. Then it is not empty, and that is right.
        if (! $this->tries && $f['centres'] > 0) {
            return ['already', "{$f['centres']} centres are here. Nothing was changed"];
        }

        $rows = $f['rows'];
        $more = array_values(array_diff(array_keys($rows), $this->rules->fresh));

        if ($more !== []) {
            return ['failed', 'These should be empty: '.implode(', ', array_slice($more, 0, 8))];
        }

        if ($this->tries && Centre::query()->whereIn('id', $f['ids'])->exists()) {
            return ['failed', 'A centre of this cell is in the new one'];
        }

        return ['done', "{$f['tables']} tables, all closed. No centre, no patient, no row of another cell"];
    }

    private function base(SetupFile $file): CellDatabase
    {
        return new CellDatabase(['host' => $file->get('DB_HOST') ?: '127.0.0.1', 'port' => $file->get('DB_PORT') ?: '5432', 'name' => $file->get('DB_DATABASE')], $file->get('DB_OWNER_USERNAME'), $file->get('DB_OWNER_PASSWORD'), $file->get('DB_USERNAME'), $file->get('DB_PASSWORD'), $file->get('DB_BACKUP_USERNAME'), $file->get('DB_BACKUP_PASSWORD'));
    }

    /** @return array{cell: string, country: string, hq: int, cells: list<string>, centres: int, ids: list<string>, tables: int, rows: array<string, int>, phones: string, key: string} */
    private function facts(SetupFile $file): array
    {
        $said = $this->artisan($file, ['cell:facts']);

        /** @var array{cell: string, country: string, hq: int, cells: list<string>, centres: int, ids: list<string>, tables: int, rows: array<string, int>, phones: string, key: string} */
        return json_decode(trim($said), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * As the new cell. What stands in its file wins over the file of this program.
     *
     * @param  list<string>  $words
     * @param  array<string, string>  $more
     */
    private function artisan(SetupFile $file, array $words, int $seconds = 120, array $more = []): string
    {
        $done = Process::path(base_path())->env([...$file->all(), ...$more])->timeout($seconds)->run([PHP_BINARY, 'artisan', ...$words, '--no-ansi', '--no-interaction']);

        if (! $done->successful()) {
            $lines = array_values(array_filter(array_map(trim(...), explode("\n", $done->output()."\n".$done->errorOutput())), fn (string $l): bool => $l !== ''));

            // What went wrong stands above the long list of places in the code. Without that word: the last lines.
            $bad = array_keys(array_filter($lines, fn (string $l): bool => preg_match('/Exception|SQLSTATE|ERROR|NOT GOOD| FAIL/', $l) === 1));

            throw new RuntimeException("{$words[0]}: ".implode(' ', array_slice($lines, $bad[0] ?? -3, 4)));
        }

        return $done->output();
    }
}
