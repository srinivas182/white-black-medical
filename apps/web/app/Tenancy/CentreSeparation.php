<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;

/**
 * Turns on row security for tables that hold a centre's data, and checks that it is on.
 *
 * Call protect() in the same migration that creates the table.
 */
final readonly class CentreSeparation
{
    /**
     * The directory only knows who works where, so a person can choose a centre after sign-in.
     * It holds no names, roles or health data. Every new entry here needs a review.
     */
    private const array DIRECTORY_TABLES = ['workplaces'];

    public function __construct(private ConnectionInterface $db) {}

    public function protect(string $table): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $table) !== 1) {
            throw new InvalidArgumentException("'{$table}' is not a valid table name.");
        }

        $sameCentre = "centre_id = nullif(current_setting('app.centre_id', true), '')::uuid";

        $this->db->statement("alter table {$table} enable row level security");
        $this->db->statement("alter table {$table} force row level security");
        $this->db->statement("create policy centre_only on {$table} using ({$sameCentre}) with check ({$sameCentre})");
    }

    /**
     * Everything that would let one centre see another centre's rows.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        $role = $this->db->selectOne('select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        if ($role === null || $role->rolsuper || $role->rolbypassrls) {
            $problems[] = 'The database user of the app can skip row security.';
        }

        $open = $this->db->select(<<<'SQL'
            select c.relname as name
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace and n.nspname = 'public'
            join pg_attribute a on a.attrelid = c.oid and a.attname = 'centre_id' and not a.attisdropped
            where c.relkind in ('r', 'p')
              and not (
                  c.relrowsecurity and c.relforcerowsecurity
                  and exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname = 'centre_only')
                  and not exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname <> 'centre_only' and p.polpermissive)
              )
            order by c.relname
        SQL);

        foreach ($open as $table) {
            if (in_array($table->name, self::DIRECTORY_TABLES, true)) {
                continue;
            }

            $problems[] = "Table '{$table->name}' holds centre data without the centre_only rule.";
        }

        return $problems;
    }
}
