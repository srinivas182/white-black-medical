<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\CellSetup\CellFacts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** What the database of this site knows: does it follow, who may write, how far it has come. Not final, so that a test can play a site that follows. */
class SiteBook
{
    public const string FILE = 'site/beat.txt';

    /** This database copies another one, and nobody can write into it. */
    public function follows(): bool
    {
        return (bool) DB::scalar('select pg_is_in_recovery()');
    }

    /**
     * Somebody has told this site to stop writing. It stays so, also after a new start of the machine.
     *
     * @phpstan-impure
     */
    public function stopped(): bool
    {
        // From the list of the database, not from this line to it: the line may be older than the word.
        return (bool) DB::scalar("select exists (select from pg_db_role_setting s join pg_database d on d.oid = s.setdatabase where s.setrole = current_user::regrole and d.datname = current_database() and 'default_transaction_read_only=on' = any (s.setconfig))");
    }

    /** @return ?object{term: int, site: string, kind: string} */
    public function term(): ?object
    {
        /** @var ?object{term: int, site: string, kind: string} */
        return DB::table('site_terms')->orderByDesc('term')->first();
    }

    public function write(int $term, string $kind, string $by, string $why, ?Carbon $lastLine = null): void
    {
        DB::table('site_terms')->insert(['term' => $term, 'site' => config()->string('platform.site'), 'kind' => $kind, 'by' => mb_substr($by, 0, 250), 'why' => mb_substr($why, 0, 300), 'last_line' => $lastLine, 'created_at' => now()]);
    }

    /** Each minute, by the site that writes. The other one reads it out of its own copy: so nobody has to trust a line between them. */
    public function beat(): void
    {
        DB::table('site_beats')->upsert([['id' => 1, 'site' => config()->string('platform.site'), 'version' => config()->string('platform.version'), 'marks' => json_encode(CellFacts::now(), JSON_THROW_ON_ERROR), 'word' => Crypt::encryptString('the same key'), 'at' => now()]], ['id'], ['site', 'version', 'marks', 'word', 'at']);
        Storage::disk(config()->string('platform.papers_disk'))->put(self::FILE, (string) now()->getTimestamp());
    }

    /** @return ?object{site: string, version: string, marks: string, word: string, at: string} */
    public function lastBeat(): ?object
    {
        /** @var ?object{site: string, version: string, marks: string, word: string, at: string} */
        return DB::table('site_beats')->first();
    }

    /** How far the log of the database has come, as a number that only grows. */
    public function position(): int
    {
        return (int) DB::scalar('select pg_wal_lsn_diff('.($this->follows() ? 'pg_last_wal_replay_lsn()' : 'pg_current_wal_lsn()').", '0/0')::bigint");
    }

    /** When the last work arrived here, by the clock of the other site. */
    public function lastLine(): ?Carbon
    {
        $at = DB::scalar('select pg_last_xact_replay_timestamp()');

        return $at === null ? null : Carbon::parse((string) $at);
    }

    /**
     * The database itself refuses from now on, for the program and for new tables. A mistake cannot write any more.
     * It holds after a new start too. Lines that are open are cut, because they still have the old word.
     *
     * @return int The last position
     */
    public function stop(): int
    {
        foreach (['pgsql', 'pgsql_owner'] as $name) {
            $db = DB::connection($name);
            $db->statement('alter role current_user in database '.$this->name().' set default_transaction_read_only = on');
            $db->select('select pg_terminate_backend(pid) from pg_stat_activity where usename = current_user and datname = current_database() and pid <> pg_backend_pid()');
        }

        return (int) DB::scalar("select pg_wal_lsn_diff(pg_current_wal_lsn(), '0/0')::bigint");
    }

    /** The word "stop" came along with the copy. The new first site takes it away for itself. */
    public function mayWrite(): void
    {
        foreach (['pgsql', 'pgsql_owner'] as $name) {
            $db = DB::connection($name);
            $db->statement('set session characteristics as transaction read write');
            $db->statement('alter role current_user in database '.$this->name().' reset default_transaction_read_only');
        }
    }

    public function mayPromote(): bool
    {
        try {
            return (bool) DB::connection('pgsql_owner')->scalar("select has_function_privilege('pg_promote(boolean, integer)', 'execute')");
        } catch (Throwable) {
            return false;
        }
    }

    /** From a copy to a database of its own. It cannot be a copy again: the way back is a new copy. */
    public function promote(): bool
    {
        return (bool) DB::connection('pgsql_owner')->scalar('select pg_promote(true, 60)');
    }

    private function name(): string
    {
        return '"'.str_replace('"', '""', DB::connection()->getDatabaseName()).'"';
    }
}
