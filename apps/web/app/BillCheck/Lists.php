<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Wards\PriceDesk;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use Illuminate\Support\Collection;

/** Which price list has taken the place of another one: for the same people and from the same day, the newest one counts. */
final readonly class Lists
{
    /** @var Collection<string, StayList> By id, in the order of the yes */
    private Collection $all;

    /** @var Collection<array-key, array<string, int>> */
    private Collection $prices;

    public function __construct()
    {
        $this->all = StayList::query()->where('state', 'agreed')->orderBy('agreed_at')->orderBy('id')->get()->toBase()->keyBy(fn (StayList $l): string => $l->id);
        $this->prices = StayListPrice::query()->whereIn('list_id', $this->all->keys())->get()->toBase()->groupBy('list_id')->map(function (Collection $of): array {
            $prices = [];

            foreach ($of as $p) {
                $prices[$p->item_id] = $p->cents;
            }

            return $prices;
        });
    }

    public function newest(string $id): ?StayList
    {
        $of = $this->all->get($id);

        return $of === null ? null : $this->all->last(fn (StayList $l): bool => self::place($l) === self::place($of));
    }

    public function price(string $list, string $item): ?int
    {
        return $this->prices->get($list)[$item] ?? null;
    }

    /**
     * Other lists that count now or later and have the same number for this thing. Each one needs a look of its own.
     *
     * @return list<string>
     */
    public function also(StayList $list, string $item, int $cents, string $today): array
    {
        $last = $this->all->filter(fn (StayList $l): bool => $this->newest($l->id)?->id === $l->id);
        $now = $last->where('starts_on', '<=', $today)->sortBy('starts_on')->keyBy(fn (StayList $l): string => PriceDesk::key($l->scheme, $l->plan))->pluck('id');

        return array_values($last->filter(fn (StayList $l): bool => $l->id !== $list->id && ($l->starts_on > $today || $now->contains($l->id)) && $this->price($l->id, $item) === $cents)->map(fn (StayList $l): string => PriceDesk::name($l)." from {$l->starts_on}")->all());
    }

    private static function place(StayList $l): string
    {
        return PriceDesk::key($l->scheme, $l->plan)."|{$l->starts_on}";
    }
}
