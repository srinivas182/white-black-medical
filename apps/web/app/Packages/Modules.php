<?php

declare(strict_types=1);

namespace App\Packages;

use App\Centres\Centre;
use App\Country\Country;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Which modules are open for the current centre: those of its package, and its add-ons. */
final class Modules
{
    /** @var array<string, list<string>> */
    private array $known = [];

    public function __construct(private readonly CentreContext $context, private readonly PriceBook $book, private readonly Overdue $overdue) {}

    public function open(string $module): bool
    {
        $centre = $this->context->currentCentreId();

        return $centre === null || in_array($module, $this->known[$centre] ??= $this->of(Centre::query()->findOrFail($centre)), true);
    }

    /** @return list<string> */
    public function of(Centre $centre): array
    {
        // A practice centre has what the real one has.
        $centre = $centre->practice_of === null ? $centre : Centre::query()->findOrFail($centre->practice_of);

        return array_values(array_unique([...$this->book->modulesOf($centre->package), ...$this->addons($centre)]));
    }

    /** @return list<string> Closed while an invoice is late after a warning. The package itself never closes. */
    public function addons(Centre $centre): array
    {
        if ($this->overdue->isClosed($centre)) {
            return [];
        }

        $today = Country::of($centre->country)->today()->toDateString();

        return array_values(DB::table('centre_addons')->where('for_centre_id', $centre->id)->where('from_day', '<=', $today)->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today))->pluck('module')->map(fn (mixed $m): string => (string) $m)->all());
    }

    public function forget(): void
    {
        $this->known = [];
    }
}
