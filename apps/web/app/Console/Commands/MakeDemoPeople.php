<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoPeople;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:people {--robot : The same people once more, for our automatic tests}')]
#[Description('One made-up person for each role, on a test system')]
final class MakeDemoPeople extends Command
{
    public function handle(DemoPeople $people): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $made = DB::transaction(fn (): array => $people->fill($this->option('robot') === true));
        $this->components->info($made === [] ? 'All of them are there already.' : 'Made: '.implode(', ', $made).'.');

        if ($this->option('robot') !== true) {
            $book = DemoPeople::book();
            $this->table(['Phone', 'Email', 'Role', 'Name', 'Place'], array_map(fn (array $p): array => [$book['team'].$p['end'], DemoPeople::email($p), str_replace('-', ' ', $p['role']), $p['name'], $book['places'][$p['place']]], $book['people']));
        }

        return self::SUCCESS;
    }
}
