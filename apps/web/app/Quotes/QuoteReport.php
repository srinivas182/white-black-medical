<?php

declare(strict_types=1);

namespace App\Quotes;

use App\Access\Ability;
use App\Buying\BuyDesk;
use App\Buying\BuyReport;
use App\Buying\Order;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Service\ServiceDesk;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Shop\VendorMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Prices as each side sees them. */
final readonly class QuoteReport
{
    public function __construct(private BuyDesk $buying, private BuyReport $basket, private VendorMoney $money, private Catalogue $catalogue, private ServiceDesk $service, private QuoteDesk $desk) {}

    /** @return array<string, mixed> */
    public function centre(Centre $centre, StaffMember $me): array
    {
        $all = Quote::ofCentre($centre->id)->with(['vendor', 'lines'])->latest('number')->limit(200)->get();
        $asks = $all->groupBy('ask_id');
        $saved = $all->where('stage', 'accepted')->sum(fn (Quote $q): int => $this->saved($q));

        return [
            'numbers' => ['wait' => $all->where('stage', 'asked')->count() + $all->where('stage', 'check')->count(), 'read' => $all->where('stage', 'sent')->count(), 'yes' => $all->where('stage', 'accepted')->count(), 'saved' => $saved],
            'asked' => array_values($asks->map(function (Collection $of, string $ask): array {
                $first = $of->firstOrFail();
                $sent = $of->where('stage', 'sent')->sortBy('total_cents');
                $yes = $of->firstWhere('stage', 'accepted');

                return ['ask' => $ask, 'need' => $first->need, 'at' => $this->time($first->created_at), 'vendors' => array_values($of->map(fn (Quote $q): string => $q->vendor->name)->all()), 'answers' => $of->whereIn('stage', ['sent', 'accepted', 'no', 'declined', 'ended'])->count(), 'best' => ($yes ?? $sent->first())?->total_cents, 'open' => $sent->isNotEmpty(), 'yes' => $yes !== null, 'until' => $sent->min('valid_until')];
            })->values()->all()),
            'may' => ['ask' => $me->may(Ability::SeeStore)],
        ];
    }

    /** @return array<string, mixed> The answers side by side */
    public function ask(string $ask, Centre $centre, StaffMember $me): array
    {
        $all = Quote::ofCentre($centre->id)->with(['vendor', 'lines', 'sender'])->where('ask_id', $ask)->orderBy('number')->get();
        abort_if($all->isEmpty(), 404);
        $first = $all->firstOrFail();
        $sent = $all->where('stage', 'sent');

        return [
            'ask' => $ask, 'need' => $first->need, 'at' => $this->time($first->created_at), 'delivery' => $first->delivery,
            'quotes' => array_values($all->map(fn (Quote $q): array => [
                ...$this->facts($q), 'vendor' => ['id' => $q->vendor_id, 'name' => $q->vendor->name, 'phone' => $q->vendor->phone], 'by' => $q->stage === 'check' ? null : explode(' ', (string) $q->sender?->name)[0], 'ways' => $this->money->ways($q->vendor), 'payDays' => $q->vendor->pay_days, 'returnDays' => $q->vendor->return_days,
                'cheapest' => $sent->count() > 1 && $q->stage === 'sent' && $q->total_cents === $sent->min('total_cents'), 'fastest' => $sent->count() > 1 && $q->stage === 'sent' && $q->days === $sent->min('days'),
                'mayYes' => $q->stage === 'sent' && $this->buying->mayApprove($me, (int) $q->total_cents), 'asked' => in_array('approver', $q->told, true), 'order' => $q->order_id === null ? null : ['id' => $q->order_id, 'number' => (int) Order::query()->whereKey($q->order_id)->value('number')],
                // The centre does not hear that somebody inside the vendor still has to agree.
                ...($q->stage === 'check' ? ['stage' => 'asked', 'version' => 0, 'total' => null, 'vat' => null, 'days' => null, 'until' => null, 'words' => null, 'saved' => 0, 'lines' => []] : []),
            ])->all()),
        ];
    }

    /**
     * @param  array<string, int>  $wanted  Per product
     * @return array<string, mixed>
     */
    public function form(array $wanted, StaffMember $me): array
    {
        $products = $this->catalogue->open()->with('vendor')->whereKey(array_keys($wanted))->get();

        return [
            'vendors' => array_values(Vendor::query()->where('stage', 'active')->orderBy('name')->limit(500)->get()->filter($this->service->helps(...))->map(fn (Vendor $v): array => ['id' => $v->id, 'name' => $v->name, 'town' => $v->town])->all()),
            'lines' => array_values($products->map(fn (Product $p): array => [...$this->catalogue->line($p), 'vendorId' => $p->vendor_id, 'amount' => $wanted[$p->id]])->all()), 'delivery' => $this->basket->delivery($me),
        ];
    }

    /** @return array<string, mixed> Of a vendor. A sales agent sees the own ones and those that nobody has */
    public function vendor(VendorMember $me): array
    {
        $head = $this->desk->mayRelease($me);
        $all = Quote::query()->with(['lines', 'owner', 'vendor'])->where('vendor_id', $me->vendor_id)->when(! $head, fn ($q) => $q->where(fn ($w) => $w->whereNull('owner_id')->orWhere('owner_id', $me->id)))->latest('number')->limit(300)->get();
        $country = Country::of($me->vendor->country);
        $months = array_map(fn (int $back): Carbon => now($country->timezone)->startOfMonth()->subMonths($back), range(5, 0));
        $won = fn (Carbon $m): int => (int) $all->where('stage', 'accepted')->filter(fn (Quote $q): bool => $q->created_at->betweenIncluded($m, $m->copy()->endOfMonth()))->sum('total_cents');
        $closed = $all->whereIn('stage', ['accepted', 'no', 'ended', 'withdrawn'])->filter(fn (Quote $q): bool => $q->version > 0);

        return [
            'numbers' => ['answer' => $all->where('stage', 'asked')->count(), 'check' => $head ? $all->where('stage', 'check')->count() : 0, 'open' => $all->where('stage', 'sent')->count(), 'won' => $all->where('stage', 'accepted')->count(), 'closed' => $closed->count()],
            'quotes' => array_values($all->map(fn (Quote $q): array => $this->line($q, $me))->all()), 'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map($won, $months)],
            'head' => $head, 'discount' => $me->vendor->sales_discount, 'maySetDiscount' => $me->isAdmin(),
        ];
    }

    /** @return array<string, mixed> */
    public function one(Quote $q, VendorMember $me): array
    {
        $head = $this->desk->mayRelease($me);

        return [
            ...$this->line($q, $me), 'delivery' => ['address' => $q->delivery['address'], ...($q->stage === 'accepted' ? ['person' => $q->delivery['person'], 'phone' => $q->delivery['phone']] : [])],
            'store' => array_values($this->catalogue->open()->where('vendor_id', $q->vendor_id)->with('vendor')->orderBy('id')->limit(500)->get()->map(fn (Product $p): array => ['id' => $p->id, 'name' => $this->catalogue->line($p)['name'], 'unit' => $this->catalogue->line($p)['unit'], 'price' => $p->price_cents, 'days' => $p->days])->sortBy('name')->values()->all()),
            'people' => $head ? array_values($q->vendor->members()->where('status', 'active')->whereIn('role', [VendorMember::ADMIN, VendorMember::STAFF, VendorMember::SALES])->get()->map(fn (VendorMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()) : [],
            'may' => ['answer' => in_array($q->stage, Quote::OPEN, true), 'release' => $q->stage === 'check' && $head && $q->owner_id !== $me->id], 'discount' => $q->vendor->sales_discount, 'head' => $head, 'orderId' => $head ? $q->order_id : null,
        ];
    }

    /** @return array<string, mixed> */
    private function line(Quote $q, VendorMember $me): array
    {
        return [...$this->facts($q), 'centre' => $q->centre_name, 'at' => $this->time($q->created_at), 'late' => $q->stage === 'asked' && $q->answer_by->isPast(), 'answerBy' => $this->time($q->answer_by), 'owner' => $q->owner === null ? null : ['id' => $q->owner->id, 'name' => $q->owner->name], 'mine' => $q->owner_id === $me->id];
    }

    /** @return array<string, mixed> */
    private function facts(Quote $q): array
    {
        $today = Country::of($q->vendor->country)->today()->toDateString();

        return [
            'id' => $q->id, 'number' => $q->number, 'stage' => $q->stage, 'version' => $q->version, 'need' => $q->need, 'total' => $q->total_cents, 'vat' => $q->vat_cents, 'days' => $q->days, 'until' => $q->valid_until, 'over' => $q->valid_until !== null && $q->valid_until < $today, 'words' => $q->words, 'reason' => $q->reason, 'saved' => $q->version === 0 ? 0 : $this->saved($q),
            'lines' => array_values($q->current()->map(fn (QuoteLine $l): array => ['product' => $l->product_id, 'name' => $l->name, 'unit' => $l->unit, 'amount' => $l->amount, 'price' => $l->price_cents, 'store' => $l->store_cents])->all()),
        ];
    }

    private function saved(Quote $q): int
    {
        return (int) $q->current()->sum(fn (QuoteLine $l): int => $l->amount * ($l->store_cents - $l->price_cents));
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i');
    }
}
