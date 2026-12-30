<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\Centres\Centre;
use App\Claims\Claim;
use App\Country\Country;
use App\Shelf\ShelfItem;
use App\StayFinal\FinalDesk;
use App\StayFinal\StayFinal;
use App\Theatre\TheatreCase;
use App\TheatreStock\TheatreUse;
use App\Wards\CaseDesk;
use App\WardStock\ChargeDesk;
use Illuminate\Support\Carbon;

/** What only a stay can have wrong. It compares what stands in the program, and knows no rule of a medical aid. */
final readonly class StayClaimCheck
{
    public function __construct(private StayClaimBook $book, private FinalDesk $finals) {}

    /** @param  callable(string, string=): void  $add */
    public function look(Claim $claim, StayFinal $final, Centre $centre, callable $add): void
    {
        $country = Country::of($centre->country);
        $stay = $this->book->stay($final);
        $given = $this->book->given($stay, $country);
        $left = StayClaimBook::left($stay, $country);
        $say = fn (string $day): string => Carbon::parse($day)->format('j M Y');

        match (true) {
            $given['state'] === 'none' => $add('stay_yes'),
            $given['state'] === 'no' => $add('stay_no'),
            $given['until'] !== null && $left !== null && $left > $given['until'] => $add('stay_days', "yes until {$say($given['until'])}, went home on {$say($left)}"),
            default => null,
        };
        $typed = $claim->extra['auth'] ?? '';
        ($given['number'] ?? '') !== '' && $typed !== $given['number'] && $add('stay_number', $typed === '' ? 'no number on the claim' : $typed);
        CaseDesk::openAsk($stay->id) !== null && $add('stay_asked');
        $cases = $this->book->operations($stay);

        foreach (array_filter($cases, fn (TheatreCase $c): bool => $c->closed_at === null) as $c) {
            $add('stay_note', $say($c->day));
        }

        $uses = $this->book->implants($cases);
        $names = ShelfItem::query()->whereIn('id', $uses->pluck('item_id')->unique())->get()->keyBy('id');
        $links = ChargeDesk::links();
        $billed = $claim->bill->lines->pluck('service_id')->flip();
        $name = fn (TheatreUse $u): string => $names->firstOrFail('id', $u->item_id)->title();
        $uses->filter(fn (TheatreUse $u): bool => ! $billed->has((string) $links->get($u->item_id)?->stay_item_id))->map($name)->unique()->each(fn (string $n) => $add('stay_unbilled', $n));
        $uses->filter(fn (TheatreUse $u): bool => $u->brought !== null && $u->settled_at === null)->map($name)->unique()->each(fn (string $n) => $add('stay_vendor', $n));
        // Closed is closed, so the same question as before closing tells if something came later.
        $this->finals->stops($final, $stay, $centre) === null || $add('stay_changed');
    }
}
