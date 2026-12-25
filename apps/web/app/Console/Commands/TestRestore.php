<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backup\Backup;
use App\Backup\RestoreCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Runs where the private key may be, which is never the live server. */
#[Signature('backup:test {--key= : File with the private key}')]
#[Description('Put the newest backup into an empty database and check it')]
final class TestRestore extends Command
{
    public function handle(RestoreCheck $check): int
    {
        $backup = Backup::query()->where('state', 'made')->latest()->orderByDesc('id')->first();
        $file = (string) ($this->option('key') ?: config('platform.backup.private_key_file'));

        if ($backup === null || $file === '' || ! is_readable($file)) {
            $this->components->error($backup === null ? 'There is no backup yet.' : 'Give the file with the private key: --key=...');

            return self::FAILURE;
        }

        $test = $check->run($backup, (string) file_get_contents($file));

        foreach ($test->checks as $c) {
            $this->components->twoColumnDetail($c['title'].($c['note'] === '' ? '' : " ({$c['note']})"), $c['ok'] ? '<info>good</info>' : '<error>NOT GOOD</error>');
        }

        $this->components->info(($test->ok ? 'The backup works. ' : 'The backup does NOT work. ')."{$test->seconds} seconds.");

        return $test->ok ? self::SUCCESS : self::FAILURE;
    }
}
