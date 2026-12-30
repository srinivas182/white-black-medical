<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\Access\Ability;
use App\Bills\BillLine;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Country\Country;
use App\StayFinal\StayFinal;
use App\Theatre\TheatreCase;
use App\TheatreStock\TheatreCharges;
use App\TheatreStock\TheatreTimeRule;
use App\TheatreStock\TheatreUse;
use App\Wards\Admission;
use App\Wards\CaseAsk;
use App\Wards\CaseDesk;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayPermission;
use App\WardStock\ChargeDesk;
use Illuminate\Support\Collection;

/** Finds what belongs to the claim of a stay: the stay, its operations, what stayed in the body, and the days that were given. */
final readonly class StayClaimBook
{
    public const array PARTS = ['nights', 'theatre', 'implants', 'other'];

    public function __construct(private TheatreCharges $theatre) {}

    /**
     * @param  list<string>  $bills
     * @return Collection<string, StayFinal> By bill
     */
    public function finals(array $bills): Collection
    {
        /** @var Collection<string, StayFinal> $found */
        $found = StayFinal::query()->whereIn('bill_id', $bills)->get()->toBase()->keyBy('bill_id');

        return $found;
    }

    /** The bill of a stay, or null: an ordinary claim. */
    public function final(Claim $claim): ?StayFinal
    {
        return StayFinal::query()->where('bill_id', $claim->bill_id)->first();
    }

    public function stay(StayFinal $final): Stay
    {
        return Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($final->stay_id);
    }

    /** @return array{state: 'none'|'no'|'open'|'over'|'today'|'tomorrow'|'ok', until: ?string, left: ?int, all: ?int, number: ?string, place: ?string} */
    public function given(Stay $stay, Country $country): array
    {
        $says = StayPermission::query()->whereIn('admission_id', Admission::query()->where('stay_id', $stay->id)->select('id'))->orderBy('id')->get()->toBase();
        $more = array_values(array_filter(CaseAsk::query()->where('stay_id', $stay->id)->pluck('permission_id')->all(), is_int(...)));

        return CaseDesk::given($says, $more, $stay, $country);
    }

    /** @return list<TheatreCase> */
    public function operations(Stay $stay): array
    {
        return $this->theatre->cases($stay->id);
    }

    /**
     * @param  list<TheatreCase>  $cases
     * @return Collection<int, TheatreUse> What stayed in the body
     */
    public function implants(array $cases): Collection
    {
        return TheatreUse::query()->whereIn('case_id', array_column($cases, 'id'))->where('way', 'stays')->whereNull('undone_at')->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /**
     * Which part of a stay a line of the bill belongs to.
     *
     * @param  Collection<int, BillLine>  $lines
     * @return list<string> By line
     */
    public function parts(Collection $lines): array
    {
        $units = StayItem::query()->whereIn('id', $lines->pluck('service_id'))->pluck('unit', 'id');
        $time = TheatreTimeRule::now()?->stay_item_id;
        $stays = TheatreUse::query()->where('way', 'stays')->whereNull('undone_at')->distinct()->pluck('item_id')->flip();
        $body = ChargeDesk::links()->filter(fn ($l): bool => $stays->has($l->item_id))->pluck('stay_item_id')->filter()->flip();

        return array_values($lines->map(fn (BillLine $l): string => match (true) {
            in_array($units->get($l->service_id), ['night', 'day'], true) => 'nights', $l->service_id === $time => 'theatre', $body->has($l->service_id) => 'implants', default => 'other',
        })->all());
    }

    /** Who can answer for the codes of a stay: a doctor of the wards, or somebody who operates here. Never a nurse, although a nurse confirms codes of an own visit. */
    public static function answers(StaffMember $m): bool
    {
        return $m->status === 'active' && $m->may(Ability::ConfirmCodes) && ($m->may(Ability::RoundWards) || $m->may(Ability::Operate));
    }

    /** @return ?string The day on which this person left */
    public static function left(Stay $stay, Country $country): ?string
    {
        return $stay->ended_at === null ? null : CaseDesk::day($stay->ended_at, $country);
    }
}
