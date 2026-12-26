<?php

declare(strict_types=1);

namespace App\Protection;

use App\Tenancy\CentreSeparation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Looks at the settings of the server it runs on. Nothing here says what a setting is, only if it is safe. */
final readonly class ServerCheck
{
    public function __construct(private CentreSeparation $separation) {}

    /** @return list<array{key: string, title: string, ok: bool, todo: string}> */
    public function rows(Request $request): array
    {
        $on = fn (string $key): bool => config()->boolean($key);
        $set = fn (string $key): bool => ! in_array(config($key), [null, '', []], true);
        $link = DB::selectOne('select coalesce((select ssl from pg_stat_ssl where pid = pg_backend_pid()), false) as locked, inet_server_addr() is null or inet_server_addr() = inet_client_addr() as same');

        return [
            $this->row('live', 'It runs as a live system', config('app.env') === 'production' && ! $on('app.debug'), 'Set APP_ENV to production and APP_DEBUG to false. Otherwise an error shows how the program is made.'),
            $this->row('https', 'Only https, and cookies only over https', $request->isSecure() && $on('session.secure'), 'Put a certificate on the address and set SESSION_SECURE_COOKIE to true.'),
            $this->row('hosts', 'Only our own addresses are answered', $set('platform.hosts'), 'Write the addresses into PLATFORM_HOSTS.'),
            $this->row('proxy', 'It knows who really asks', $set('platform.trusted_proxies') || ! $request->headers->has('X-Forwarded-For'), 'There is a load balancer in front. Write its address range into TRUSTED_PROXIES, or all visitors share one limit.'),
            $this->row('demo', 'No doors for looking around', ! $on('platform.demo') && ! $on('platform.look_around'), 'Set PLATFORM_DEMO and PLATFORM_LOOK_AROUND to false.'),
            $this->row('apart', 'The database keeps centres apart', $this->separation->problems() === [], 'Run "php artisan separation:check". It says which table is open.'),
            $this->row('line', 'The way to the database is locked', (bool) $link->locked || (bool) $link->same, 'Set DB_SSLMODE to verify-full.'),
            $this->row('session', 'What a session remembers is locked', $on('session.encrypt'), 'Set SESSION_ENCRYPT to true.'),
            $this->row('backup', 'Backups are locked and lie somewhere else', $set('platform.backup.public_key') && $this->away('platform.backup.disk'), 'Set BACKUP_PUBLIC_KEY, and BACKUP_DISK to a storage at another place.'),
            $this->row('key', 'The key that opens backups is not here', ! $set('platform.backup.private_key_file'), 'Take BACKUP_PRIVATE_KEY_FILE and the file itself off this server. It belongs on the closed server.'),
            $this->row('papers', 'Papers of patients lie on a storage with copies', $this->away('platform.papers_disk'), 'Set PLATFORM_PAPERS_DISK to a storage that keeps copies.'),
        ];
    }

    /** @return array{key: string, title: string, ok: bool, todo: string} */
    private function row(string $key, string $title, bool $ok, string $todo): array
    {
        return ['key' => $key, 'title' => $title, 'ok' => $ok, 'todo' => $ok ? '' : $todo];
    }

    private function away(string $disk): bool
    {
        return config('filesystems.disks.'.config()->string($disk).'.driver') !== 'local';
    }
}
