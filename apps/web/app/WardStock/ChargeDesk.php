<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Shelf\ShelfItem;
use App\TheatreStock\TheatreCharges;
use App\TheatreStock\TheatreUse;
use App\Wards\CaseDesk;
use App\Wards\PriceDesk;
use App\Wards\StayItem;
use Illuminate\Support\Collection;

/** What was used stands beside the prices that the hospital has agreed on. No price comes from us, and nothing is billed by itself. */
final readonly class ChargeDesk
{
    public function __construct(private CupboardDesk $cupboards, private PriceDesk $prices, private CaseDesk $cases, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->cupboards->on($centre) && $this->prices->on($centre) && $this->cases->on($centre);
    }

    /** @param  ?string  $price  Null: the hospital charges nothing for it */
    public function link(string $item, ?string $price, string $key, StaffMember $me): void
    {
        $of = ShelfItem::query()->findOrFail($item);
        $to = $price === null ? null : StayItem::query()->where('active', true)->find($price) ?? throw new Refusal('This is not sold any more. Load the page again.');
        // A night or a minute is not a thing that lies in a cupboard.
        $to !== null && $to->unit !== 'once' && throw new Refusal('Choose something that is counted by the piece.');

        if (ChargeLink::query()->where('key', $key)->exists()) {
            return;
        }

        ChargeLink::create(['item_id' => $of->id, 'stay_item_id' => $to?->id, 'key' => $key, 'made_by' => $me->id]);
        $this->log->centre($me, 'cupboard.priced', ['what' => $of->title()]);
    }

    /** @return Collection<string, ChargeLink> The newest one for each thing */
    public static function links(): Collection
    {
        return ChargeLink::query()->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy('item_id');
    }

    /**
     * For the count of the costs: how many of each priced thing were used in this stay.
     *
     * @return array<string, int> By item of the price list
     */
    public function used(string $stay): array
    {
        $links = self::links();
        $out = [];

        foreach (StockUse::query()->where('stay_id', $stay)->whereNull('undone_at')->get(['id', 'item_id', 'amount']) as $u) {
            $price = $links->get($u->item_id)?->stay_item_id;
            $price === null || $out[$price] = ($out[$price] ?? 0) + $u->amount;
        }

        foreach (app(TheatreCharges::class)->used($stay) as $price => $count) {
            $out[$price] = ($out[$price] ?? 0) + $count;
        }

        return $out;
    }

    /** Things that somebody used, and nobody has said what they cost. */
    public function waiting(): int
    {
        return StockUse::query()->whereNull('undone_at')->whereNotIn('item_id', ChargeLink::query()->select('item_id'))->distinct()->pluck('item_id')->concat(TheatreUse::query()->whereNull('undone_at')->where('way', '<>', 'opened')->whereNotIn('item_id', ChargeLink::query()->select('item_id'))->distinct()->pluck('item_id'))->unique()->count();
    }
}
