<?php

declare(strict_types=1);

namespace App\StayFinal;

use App\Centres\Centre;
use App\Country\Country;
use App\Shelf\ShelfItem;
use App\TheatreStock\TheatreCharges;
use App\Wards\CaseCount;
use App\Wards\CaseDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\Ward;
use App\WardStock\ChargeDesk;
use App\WardStock\StockUse;
use Illuminate\Support\Collection;

/**
 * What stands in the program about one stay: nights, things, and time in the theatre. What has no price is said, never left out in silence.
 *
 * @phpstan-type Hole array{key: string, name: string, count: int, unit: string}
 */
final readonly class Found
{
    public function __construct(private ChargeDesk $charges, private TheatreCharges $theatre) {}

    /** @return array{counts: array<string, int>, holes: list<Hole>, typed: list<string>} By item of the price list. Typed: only somebody of the hospital has counted it */
    public function of(Stay $stay, Centre $centre, Country $country): array
    {
        $items = StayItem::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->toBase();
        $counts = $holes = [];
        $spent = CaseDesk::spent($stay, $country);
        $wards = Ward::query()->pluck('name', 'id');

        foreach ($spent['nights'] as $ward => $many) {
            // A hospital counts nights or days. What it has a name for is taken, and never both.
            [$unit, $fits] = ['night', $this->fits($items, 'night', $ward)];

            if ($fits->isEmpty()) {
                [$unit, $fits] = ['day', $this->fits($items, 'day', $ward)];
            }

            $unit === 'day' && $fits->isNotEmpty() && $many = $spent['days'][$ward] ?? $many;
            $one = $fits->first();
            $fits->count() === 1 && $one !== null ? $counts[$one->id] = ($counts[$one->id] ?? 0) + $many : $holes[] = ['key' => "ward:{$ward}", 'name' => ($fits->isEmpty() ? '' : 'More than one price fits: ')."{$wards->get($ward)}", 'count' => $many, 'unit' => $fits->isEmpty() ? 'night' : $unit];
        }

        // Came and went on one day: no night, and a hospital that counts days still has one.
        foreach ($spent['nights'] === [] ? $spent['days'] : [] as $ward => $many) {
            $one = $this->fits($items, 'day', $ward);
            $one->count() === 1 ? $counts[$one->firstOrFail()->id] = $many : $holes[] = ['key' => "ward:{$ward}", 'name' => (string) $wards->get($ward), 'count' => $many, 'unit' => 'day'];
        }

        if ($this->charges->on($centre)) {
            foreach ($this->charges->used($stay->id) as $item => $many) {
                $counts[$item] = ($counts[$item] ?? 0) + $many;
            }

            array_push($holes, ...$this->things($stay->id), ...$this->theatre->holes($stay->id));
        }

        // Packages and so on, which somebody counted while the stay went on.
        $told = CaseCount::query()->where('stay_id', $stay->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $typed = [];

        foreach ($told->now_lines ?? [] as $l) {
            $item = in_array($l['unit'], ['once', 'minute'], true) ? $items->firstWhere('name', $l['name']) : null;

            if ($item !== null && ! isset($counts[$item->id])) {
                $counts[$item->id] = $l['count'];
                $typed[] = $item->id;
            }
        }

        return ['counts' => $counts, 'holes' => $holes, 'typed' => $typed];
    }

    /**
     * The own price of a ward comes before one for all wards.
     *
     * @param  Collection<int, StayItem>  $items
     * @return Collection<int, StayItem>
     */
    private function fits(Collection $items, string $unit, string $ward): Collection
    {
        $own = $items->where('unit', $unit)->where('ward_id', $ward)->values();

        return $own->isEmpty() ? $items->where('unit', $unit)->whereNull('ward_id')->values() : $own;
    }

    /** @return list<Hole> Taken out of a cupboard, and nobody has said what it costs */
    private function things(string $stay): array
    {
        $links = ChargeDesk::links();
        $uses = StockUse::query()->where('stay_id', $stay)->whereNull('undone_at')->get(['id', 'item_id', 'amount'])->toBase()->reject(fn (StockUse $u): bool => $links->has($u->item_id))->groupBy('item_id');
        $items = ShelfItem::query()->whereIn('id', $uses->keys())->get()->keyBy('id');

        return array_values($uses->map(fn (Collection $of, string $id): array => ['key' => "thing:{$id}", 'name' => $items->firstOrFail('id', $id)->title(), 'count' => (int) $of->sum('amount'), 'unit' => $items->firstOrFail('id', $id)->unit])->sortBy('name')->all());
    }
}
