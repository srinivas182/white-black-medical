<?php

declare(strict_types=1);

namespace App\Buying;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\VendorMoney;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What a centre sees about buying: the basket, what was asked, and all orders. */
final readonly class BuyReport
{
    private const int MONTHS = 6;

    public function __construct(private Catalogue $catalogue, private VendorMoney $money, private BuyDesk $desk, private OrderReport $orders, private CentreContext $context) {}

    public function count(StaffMember $me): int
    {
        return BasketLine::query()->where('staff_member_id', $me->id)->count();
    }

    /** @return array<string, mixed> */
    public function basket(StaffMember $me): array
    {
        $lines = BasketLine::query()->where('staff_member_id', $me->id)->oldest()->orderBy('id')->get();
        $goods = $this->goods(array_values($lines->map(fn (BasketLine $l): array => ['product' => $l->product_id, 'name' => '', 'amount' => $l->amount, 'price' => $l->price_cents])->all()));

        return [
            ...$goods, 'count' => $lines->count(), 'mayBuy' => $this->desk->mayApprove($me, $goods['total']), 'limit' => $me->isOwner() ? null : ($me->may(Ability::ApproveBuying) ? BuySettings::current()->manager_limit_cents : 0),
            'approvers' => $this->desk->approvers($goods['total'])->map(fn (StaffMember $m): string => $m->name)->all(), 'delivery' => $this->delivery($me),
        ];
    }

    /** @return array<string, mixed> */
    public function request(BuyRequest $r, StaffMember $me): array
    {
        $names = $this->names();
        $orders = Order::ofCentre($this->context->requireCentreId())->with('vendor')->where('request_id', $r->id)->orderBy('number')->get();
        // An answered request shows what was agreed, not the prices of today.
        $goods = $r->state === 'waiting' ? $this->goods($r->lines) : ['vendors' => [], 'gone' => [], 'total' => array_sum(array_map(fn (array $l): int => $l['amount'] * $l['price'], $r->lines))];

        return [
            ...$goods, 'id' => $r->id, 'count' => count($r->lines), 'delivery' => $r->delivery, 'asker' => $names[$r->asked_by] ?? '', 'mine' => $r->asked_by === $me->id, 'why' => $r->why, 'at' => $this->time($r->created_at), 'state' => $r->state,
            'answeredBy' => $r->answered_by === null ? null : $names[$r->answered_by] ?? '', 'reason' => $r->reason, 'mayAnswer' => $r->state === 'waiting' && $this->desk->mayApprove($me, $goods['total']),
            'done' => $r->state === 'waiting' ? [] : array_map(fn (array $l): array => ['name' => $l['name'], 'amount' => $l['amount'], 'sum' => $l['amount'] * $l['price']], $r->lines),
            'orders' => $orders->map(fn (Order $o): array => ['id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor->name])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function page(StaffMember $me, bool $all): array
    {
        $country = Country::of(config()->string('platform.country'));
        $mine = fn () => Order::ofCentre($this->context->requireCentreId());
        $first = now($country->timezone)->startOfMonth()->subMonths(self::MONTHS - 1);
        $bought = $mine()->with('vendor')->whereNotIn('stage', Order::ENDED)->where('created_at', '>=', $first)->get(['id', 'vendor_id', 'total_cents', 'created_at']);
        $months = array_map(fn (int $i): Carbon => $first->copy()->addMonths($i), range(0, self::MONTHS - 1));
        $sum = fn (Carbon $m): int => (int) $bought->filter(fn (Order $o): bool => $o->created_at->copy()->setTimezone($country->timezone)->isSameMonth($m))->sum('total_cents');
        $unpaid = $mine()->with('returns')->whereIn('stage', ['accepted', 'on_way', 'received'])->where('pay_state', 'open')->get();
        $names = $this->names();
        $approves = $me->may(Ability::ApproveBuying);
        $asked = BuyRequest::query()->where('state', 'waiting')->when(! $approves, fn ($q) => $q->where('asked_by', $me->id))->oldest()->limit(50)->get();
        $list = $mine()->with(['vendor', 'returns'])->withCount('lines')->when(! $all, fn ($q) => $q->where(fn ($w) => $w->whereIn('stage', Order::RUNNING)->orWhere(fn ($p) => $p->where('stage', 'received')->where('pay_state', '<>', 'paid'))->orWhereHas('returns', fn ($r) => $r->whereIn('stage', ['asked', 'agreed', 'no', 'settled', 'referee']))->orWhere('created_at', '>', now()->subDays(30))))->orderByDesc('number')->limit(100)->get();

        return [
            'numbers' => ['asked' => $asked->count(), 'running' => $mine()->whereIn('stage', Order::RUNNING)->count(), 'toPay' => (int) $unpaid->sum(fn (Order $o): int => OrderDesk::toPay($o)), 'month' => $sum(now($country->timezone))],
            'requests' => array_values($asked->map(fn (BuyRequest $r): array => $this->line($r, $names, $me))->all()),
            'orders' => array_values($list->map(fn (Order $o): array => $this->orders->row($o, 'centre'))->all()),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'values' => array_map($sum, $months)],
            'vendors' => $bought->groupBy('vendor_id')->map(fn (Collection $of): array => ['name' => (string) $of->first()?->vendor->name, 'value' => (int) $of->sum('total_cents')])->sortByDesc('value')->take(6)->values()->all(),
            'all' => $all, 'limit' => $me->may(Ability::SetBuyLimit) ? BuySettings::current()->manager_limit_cents : null, 'basket' => $this->count($me),
        ];
    }

    /**
     * The same goods with the prices of today, per vendor.
     *
     * @param  list<array{product: string, name: string, amount: int, price: int}>  $lines
     * @return array{vendors: list<array<string, mixed>>, gone: list<array{id: string, name: string}>, total: int}
     */
    private function goods(array $lines): array
    {
        $ids = array_column($lines, 'product');
        $found = $this->catalogue->open()->with('vendor')->whereKey($ids)->get()->keyBy('id');
        $gone = Product::query()->whereKey(array_diff($ids, $found->modelKeys()))->pluck('name', 'id');
        $vendors = collect($lines)->filter(fn (array $l): bool => $found->has($l['product']))->groupBy(fn (array $l): string => $found[$l['product']]->vendor_id)->map(function (Collection $of) use ($found): array {
            $vendor = $found[$of->firstOrFail()['product']]->vendor;
            $items = $of->map(fn (array $l): array => ['product' => $this->catalogue->line($found[$l['product']]), 'amount' => $l['amount'], 'sum' => $l['amount'] * $found[$l['product']]->price_cents, 'before' => $l['price'] === $found[$l['product']]->price_cents ? null : $l['price']])->values();

            return ['vendor' => ['id' => $vendor->id, 'name' => $vendor->name], 'ways' => $this->money->ways($vendor), 'payDays' => $vendor->pay_days, 'answerDays' => $vendor->answer_days, 'lines' => $items->all(), 'total' => (int) $items->sum('sum')];
        })->sortBy('vendor.name')->values();

        return ['vendors' => array_values($vendors->all()), 'gone' => array_values($gone->map(fn (string $name, string $id): array => ['id' => $id, 'name' => $name])->all()), 'total' => (int) $vendors->sum('total')];
    }

    /**
     * The last address is mostly the right one.
     *
     * @return array{address: string, person: string, phone: string, note: string}
     */
    private function delivery(StaffMember $me): array
    {
        $last = Order::ofCentre($this->context->requireCentreId())->latest()->first()?->delivery;

        return ['address' => $last['address'] ?? BillSettings::current()->address ?? '', 'person' => $me->name, 'phone' => $me->phone, 'note' => $last['note'] ?? ''];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function line(BuyRequest $r, array $names, StaffMember $me): array
    {
        $total = $this->goods($r->lines)['total'];

        return ['id' => $r->id, 'asker' => $names[$r->asked_by] ?? '', 'why' => $r->why, 'at' => $this->time($r->created_at), 'total' => $total, 'count' => count($r->lines), 'state' => $r->state, 'mayAnswer' => $this->desk->mayApprove($me, $total)];
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name])->all();
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i');
    }
}
