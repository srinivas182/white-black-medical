<?php

declare(strict_types=1);

namespace App\CellSetup;

use PDO;
use PDOException;

/** Makes the database of a cell and its users. The same as database/setup/roles.sql, but it can run again. */
final readonly class CellDatabase
{
    /** @param  array{host: string, port: string, name: string}  $at */
    public function __construct(private array $at, private string $owner, private string $ownerPassword, private string $app, private string $appPassword, private string $backup, private string $backupPassword) {}

    /** @return bool False: all of it was there already */
    public function make(string $admin, string $adminPassword): bool
    {
        $db = $this->open('postgres', $admin, $adminPassword);
        $made = 0;

        foreach ([$this->owner => [$this->ownerPassword, 'nobypassrls'], $this->app => [$this->appPassword, 'nobypassrls'], $this->backup => [$this->backupPassword, 'bypassrls']] as $role => [$password, $rls]) {
            if ($this->has($db, 'select 1 from pg_roles where rolname = ?', $role)) {
                continue;
            }

            // The database gets the lock, not the password: a password would stand in its log.
            $db->exec("create role {$this->name($role)} login password ".$db->quote(self::lock($password))." nosuperuser {$rls}");
            $role === $this->app && $db->exec("alter role {$this->name($role)} set jit = off");
            $role === $this->backup && $db->exec("grant pg_read_all_data to {$this->name($role)}") !== false && $db->exec("alter role {$this->name($role)} set default_transaction_read_only = on");
            $made++;
        }

        if (! $this->has($db, 'select 1 from pg_database where datname = ?', $this->at['name'])) {
            $db->exec("create database {$this->name($this->at['name'])}");
            $made++;
        }

        $new = $this->open($this->at['name'], $admin, $adminPassword);
        // One step of the tables adds a part of the database itself. The user of the program never may.
        $new->exec("grant create on database {$this->name($this->at['name'])} to {$this->name($this->owner)}");
        $new->exec('revoke create on schema public from public');
        $new->exec("grant create, usage on schema public to {$this->name($this->owner)}");
        $new->exec("grant usage on schema public to {$this->name($this->app)}");
        $own = $this->open($this->at['name'], $this->owner, $this->ownerPassword);
        $own->exec("alter default privileges in schema public grant select, insert, update, delete on tables to {$this->name($this->app)}");
        $own->exec("alter default privileges in schema public grant usage, select on sequences to {$this->name($this->app)}");

        return $made > 0;
    }

    /** Both users can come in with what stands in the file. */
    public function opens(): bool
    {
        try {
            $this->open($this->at['name'], $this->owner, $this->ownerPassword);
            $this->open($this->at['name'], $this->app, $this->appPassword);

            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /** Only for a database that was made to try. */
    public function drop(string $admin, string $adminPassword): void
    {
        str_starts_with($this->at['name'], CellSetup::TRY_DATABASE) && $this->open('postgres', $admin, $adminPassword)->exec("drop database if exists {$this->name($this->at['name'])} with (force)");
    }

    /** What PostgreSQL keeps of a password (SCRAM-SHA-256). */
    public static function lock(string $password): string
    {
        $salt = random_bytes(16);
        $key = hash_pbkdf2('sha256', $password, $salt, 4096, 32, true);
        $stored = hash('sha256', hash_hmac('sha256', 'Client Key', $key, true), true);

        return 'SCRAM-SHA-256$4096:'.base64_encode($salt).'$'.base64_encode($stored).':'.base64_encode(hash_hmac('sha256', 'Server Key', $key, true));
    }

    private function open(string $name, string $user, string $password): PDO
    {
        return new PDO("pgsql:host={$this->at['host']};port={$this->at['port']};dbname={$name};connect_timeout=5", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function has(PDO $db, string $sql, string $what): bool
    {
        $found = $db->prepare($sql);
        $found->execute([$what]);

        return $found->fetchColumn() !== false;
    }

    private function name(string $name): string
    {
        return preg_match('/^[a-z][a-z0-9_]{1,60}$/', $name) === 1 ? "\"{$name}\"" : throw new PDOException('This name cannot be used in the database.');
    }
}
