<?php

declare(strict_types=1);

namespace App\Backup;

use RuntimeException;

/** Runs pg_dump and pg_restore with a stream on one side. The password goes by the environment, never on the command line. */
final readonly class Postgres
{
    public function __construct(private string $folder) {}

    /**
     * @param  array<string, mixed>  $db  A connection of config/database.php
     * @param  resource  $to
     */
    public function dump(array $db, string $snapshot, $to, string $publicKey): void
    {
        $this->run(['pg_dump', '--format=custom', '--no-owner', '--no-acl', "--snapshot={$snapshot}", '--dbname='.$db['database']], $db, function ($in, $out) use ($to, $publicKey): void {
            fclose($in);
            BackupLock::lock($out, $to, $publicKey);
        });
    }

    /**
     * @param  array<string, mixed>  $db
     * @param  resource  $from
     */
    public function restore(array $db, $from, string $privateKey): void
    {
        $this->run(['pg_restore', '--no-owner', '--no-acl', '--exit-on-error', '--dbname='.$db['database']], $db, function ($in, $out) use ($from, $privateKey): void {
            BackupLock::open($from, $in, $privateKey);
            fclose($in);
            stream_get_contents($out);
        });
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, mixed>  $db
     * @param  callable(resource, resource): void  $work
     */
    private function run(array $command, array $db, callable $work): void
    {
        $program = $this->folder === '' ? $command[0] : rtrim($this->folder, '/').'/'.$command[0];
        // The errors go to a file: a full pipe that nobody reads would stop everything.
        $errors = tmpfile() ?: throw new RuntimeException('No room for a temporary file.');
        $process = proc_open([$program, ...array_slice($command, 1)], [['pipe', 'r'], ['pipe', 'w'], $errors], $pipes, null, [
            'PATH' => (string) getenv('PATH'), 'PGHOST' => (string) $db['host'], 'PGPORT' => (string) $db['port'], 'PGUSER' => (string) $db['username'], 'PGPASSWORD' => (string) $db['password'], 'PGSSLMODE' => (string) ($db['sslmode'] ?? 'prefer'),
        ]);

        if (! is_resource($process)) {
            throw new RuntimeException("{$command[0]} could not start.");
        }

        $failed = null;

        try {
            $work($pipes[0], $pipes[1]);
        } catch (RuntimeException $e) {
            $failed = $e;
        }

        foreach ($pipes as $pipe) {
            is_resource($pipe) && fclose($pipe);
        }

        $code = proc_close($process);
        rewind($errors);
        $words = trim((string) stream_get_contents($errors));

        if ($code !== 0) {
            throw new RuntimeException("{$command[0]} stopped: ".mb_substr($words, 0, 240), previous: $failed);
        }

        $failed === null || throw $failed;
    }
}
