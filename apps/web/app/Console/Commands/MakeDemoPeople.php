<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoPeople;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('demo:people {--robot : The same people once more, for our automatic tests} {--keep : After a new program: add who is missing, for both, but only where they live already}')]
#[Description('One made-up person for each role, on a test system')]
final class MakeDemoPeople extends Command
{
    public function handle(DemoPeople $people): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        if ($this->option('keep') === true) {
            return $this->keep($people);
        }

        $made = DB::transaction(fn (): array => $people->fill($this->option('robot') === true));
        $this->components->info($made === [] ? 'All of them are there already.' : 'Made: '.implode(', ', $made).'.');

        if ($this->option('robot') !== true) {
            $book = DemoPeople::book();
            $this->table(['Phone', 'Email', 'Role', 'Name', 'Place'], array_map(fn (array $p): array => [$book['team'].$p['end'], DemoPeople::email($p), str_replace('-', ' ', $p['role']), $p['name'], $book['places'][$p['place']]], $book['people']));
        }

        return self::SUCCESS;
    }

    /** Runs each minute and works once for each program, so a new role or a new function never waits for somebody at the server. */
    private function keep(DemoPeople $people): int
    {
        $now = config()->string('platform.version');

        if (Cache::get('demo:people') === $now || ! $people->areHere()) {
            return self::SUCCESS;
        }

        foreach ([false, true] as $robot) {
            $made = DB::transaction(fn (): array => $people->fill($robot));
            $made === [] || Log::info('New people on the test system', ['made' => $made, 'robot' => $robot]);
        }

        Cache::forever('demo:people', $now);

        return self::SUCCESS;
    }
}
