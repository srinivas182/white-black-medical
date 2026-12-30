<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Watch\WatchReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cells:list')]
#[Description('The list for deploy/update-cells.mjs. A cell that is silent or has never spoken is not on it.')]
final class ListCells extends Command
{
    public function handle(WatchReport $report): int
    {
        $live = array_filter($report->cells(), fn (array $c): bool => $c['own'] || in_array($c['state'], ['works', 'trouble'], true));
        $this->line(json_encode(array_values(array_map(fn (array $c): array => ['name' => $c['name'], 'version' => $c['version'], ...($c['test'] ? ['test' => true] : []), ...($c['country'] === null || ! isset(Country::all()[$c['country']]) ? [] : ['country' => $c['country'], 'zone' => Country::of($c['country'])->timezone])], $live)), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
