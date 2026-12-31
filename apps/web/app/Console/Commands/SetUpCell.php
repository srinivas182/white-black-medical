<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\CellSetup\CellSetup;
use App\CellSetup\PlanFetch;
use App\CellSetup\SetupFile;
use App\CellSetup\SetupRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** On the new server. It can be started again after each stop. See docs/cells.md */
#[Signature('cell:setup {cell? : Short name, for example za-2} {--title= : Name for people} {--address= : With https} {--country= : Two letters, for example ZA} {--place= : Where the servers stand, in words} {--phone= : Of the first person of HQ} {--person= : Name of that person} {--other= : Another cell: name|title|address} {--plan= : Address of the first cell. Everything else is fetched there with CELL_CODE} {--alone : The very first cell} {--test-cell : Only made-up centres} {--file= : The file with the keys} {--try : Everything in a database that is thrown away}')]
#[Description('Set up a new cell, step by step')]
final class SetUpCell extends Command
{
    public function handle(CellSetup $setup, SetupRules $rules): int
    {
        $tell = function (array $r) use ($rules): void {
            $title = $rules->steps[$r['key']]['title'] ?? 'The same command once more';
            $this->components->twoColumnDetail("{$title} ({$r['words']})", match ($r['state']) {
                'done' => '<fg=green>done</>', 'already' => '<fg=green>was there</>', 'stopped' => '<fg=yellow>STOPPED</>', default => '<fg=red>FAILED</>'
            });
            in_array($r['state'], ['stopped', 'failed'], true) && isset($rules->steps[$r['key']]) && $this->components->warn($rules->steps[$r['key']]['todo']);
        };

        if ($this->option('try')) {
            $ok = $setup->try($tell);
            $this->components->info($ok ? 'It works. The database, the keys and the backup of this try are gone.' : 'It does not work yet. Everything of this try is gone.');

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $file = new SetupFile((string) ($this->option('file') ?: base_path('.env')));

        try {
            $ask = $this->option('plan') === null ? $this->said() : app(PlanFetch::class)->ask((string) $this->option('plan'), (string) getenv('CELL_CODE'), $file);
        } catch (RuntimeException $no) {
            $this->components->error($no->getMessage());

            return self::FAILURE;
        }

        [$cell, $address] = [$ask['cell'], $ask['address']];

        if (preg_match('/^[a-z0-9-]{2,30}$/', $cell) !== 1 || preg_match('~^https://[a-z0-9.-]+(:\d{2,5})?$~', $address) !== 1) {
            $this->components->error('Say the short name of the cell and its address: cell:setup za-2 --address=https://…');

            return self::INVALID;
        }

        $from = microtime(true);
        $rows = $setup->run([...$ask, 'admin' => (string) getenv('CELL_ADMIN_USER'), 'adminPassword' => (string) getenv('CELL_ADMIN_PASSWORD')], $file, $tell);
        $ok = ! in_array(false, array_map(fn (array $r): bool => in_array($r['state'], ['done', 'already'], true), $rows), true);

        if (array_column($rows, 'state', 'key')['tables'] !== 'waits') {
            config(['database.connections.new_cell' => [...config()->array('database.connections.pgsql'), 'host' => $file->get('DB_HOST') ?: '127.0.0.1', 'port' => $file->get('DB_PORT') ?: '5432', 'database' => $file->get('DB_DATABASE'), 'username' => $file->get('DB_USERNAME'), 'password' => $file->get('DB_PASSWORD')]]);

            try {
                $setup->write($cell, false, $rows, $from, 'new_cell');
            } catch (Throwable $e) {
                $this->components->warn('This run could not be written down: '.$file->hide(mb_substr($e->getMessage(), 0, 160)));
            }
        }

        $this->components->info($ok ? 'The program has done its part. Now the steps of a person: page Cells, Set up a cell.' : 'Stopped. Do what stands above, then start the same command again.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{cell: string, country: string, place: string, title: string, address: string, phone: string, person: string, other: string, secret: string, test: bool} */
    private function said(): array
    {
        return ['cell' => (string) $this->argument('cell'), 'country' => trim((string) $this->option('country')), 'place' => trim((string) $this->option('place')), 'title' => (string) $this->option('title'), 'address' => (string) $this->option('address'),
            'phone' => (string) $this->option('phone'), 'person' => (string) $this->option('person'), 'other' => $this->option('alone') ? '-' : (string) $this->option('other'), 'secret' => (string) getenv('CELL_SECRET'), 'test' => (bool) $this->option('test-cell')];
    }
}
