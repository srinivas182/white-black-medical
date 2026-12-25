<?php

declare(strict_types=1);

namespace App\Buying;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\DeliveryReport;
use App\Service\ServiceReport;
use App\Shop\Branch;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\StockBook;
use App\Shop\VendorMember;
use App\Shop\VendorMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One order, as the centre, the vendor or HQ sees it. */
final readonly class OrderReport
{
    public const array SIDES = ['centre', 'vendor', 'hq'];

    public function __construct(private OrderRules $rules, private Returns $returns, private VendorMoney $money, private Catalogue $catalogue, private StockBook $stock, private DeliveryReport $deliveries) {}

    /** @return array<string, mixed> */
    public function row(Order $o, string $side): array
    {
        $country = Country::of($o->vendor->country);

        return [
            'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor->name, 'centre' => $o->centre_name, 'at' => $this->time($o->created_at), 'stage' => $o->stage, 'pay' => $o->pay_state, 'way' => $o->pay_way, 'total' => $o->total_cents, 'count' => (int) ($o->lines_count ?? $o->lines->count()),
            'todo' => match ($side) {
                'vendor' => $this->forVendor($o), 'branch' => $this->forVendor($o, false), default => $this->forCentre($o, $country),
            }, 'late' => $this->late($o, $country),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Order $o, StaffMember|VendorMember|null $me): array
    {
        $o->loadMissing(['vendor', 'lines', 'returns.collector', 'branch', 'offers.vendor']);
        $country = Country::of($o->vendor->country);
        $side = $me instanceof StaffMember ? 'centre' : ($me instanceof VendorMember ? 'vendor' : 'hq');
        $photos = Product::query()->with('vendor')->whereKey($o->lines->pluck('product_id'))->get()->mapWithKeys(fn (Product $p): array => [$p->id => $this->catalogue->line($p)['photo']]);
        $after = in_array($o->stage, ['accepted', 'on_way', 'received'], true);
        $toPay = OrderDesk::toPay($o);
        $free = $this->rules->freeToCancel($o, $country);
        $account = $side === 'centre' && $after && $toPay > 0 && $o->pay_way !== 'delivery' ? $this->money->current($o->vendor) : null;
        $until = $o->lines->map(fn (OrderLine $l): ?string => $this->rules->returnUntil('unopened', $o, $l, $country))->filter()->first();
        $names = ['centre' => $o->centre_name, 'vendor' => $o->vendor->name, 'hq' => 'Black and White Medicals'];

        $head = $me instanceof VendorMember && $me->branch_id === null;
        $may = $this->may($o, $me, $side, $after, $toPay, $free);

        return [
            ...$this->row($o, $side), ...$this->places($o, $side, $head), 'offer' => $side === 'vendor' ? null : $this->offer($o, $me), 'instead' => $side === 'centre' ? $this->instead($o) : null,
            'lines' => $o->lines->map(fn (OrderLine $l): array => ['id' => $l->id, 'product' => $l->product_id, 'name' => $l->name, 'unit' => $l->unit, 'code' => $l->code, 'price' => $l->price_cents, 'amount' => $l->amount, 'left' => $o->stage === 'received' ? $this->returns->left($o, $l) : 0, 'sum' => $l->price_cents * $l->amount, 'batch' => $l->batch, 'sterile' => $l->sterile, 'warranty' => $l->warranty, 'photo' => $photos[$l->product_id] ?? null])->values()->all(),
            // A vendor that said no, or never answered, does not need the address any more. HQ never does.
            'delivery' => $side === 'hq' || ($side === 'vendor' && in_array($o->stage, Order::ENDED, true)) ? ['address' => '', 'person' => '', 'phone' => '', 'note' => ''] : $o->delivery,
            'vat' => $o->vat_cents, 'toPay' => $toPay, 'payBy' => $this->rules->payBy($o, $country), 'answerBy' => $o->stage === 'sent' ? $o->answer_by->copy()->setTimezone($country->timezone)->format('D j M, H:i') : null, 'deliverBy' => $o->deliver_by, 'laterThanStore' => $this->rules->laterThanStore($o, $country),
            'promise' => $country->today()->addDays($o->store_days)->toDateString(), 'invoice' => $o->invoice, 'carrier' => $o->carrier, 'reason' => $o->reason, 'returnUntil' => $until,
            'account' => $account === null ? null : ['details' => $account->details, 'changed' => ! $account->first && $account->starts_at !== null && $account->starts_at->gt(now()->subDays($this->rules->number('warnDays'))) ? $account->starts_at->copy()->setTimezone($country->timezone)->toDateString() : null],
            'contact' => ['name' => $o->vendor->name, 'phone' => $o->vendor->phone],
            'returns' => $o->returns->map(fn (OrderReturn $r): array => $this->back($r, $side === 'vendor' && ! $head ? 'branch' : $side, $country))->values()->all(),
            'events' => array_values(DB::table('order_events')->where('order_id', $o->id)->orderByDesc('id')->limit(100)->get()->map(fn (object $e): array => ['id' => (int) $e->id, 'actor' => $names[$e->side], 'text' => $e->text, 'at' => $this->time(new Carbon((string) $e->created_at))])->all()),
            'trip' => $this->deliveries->trip($o, $side), 'machines' => $side === 'hq' ? [] : $this->deliveries->machines($o, $side),
            'may' => $may,
        ];
    }

    /** @return array<string, bool|string|null> */
    private function may(Order $o, StaffMember|VendorMember|null $me, string $side, bool $after, int $toPay, ?string $free): array
    {
        $head = $me instanceof VendorMember && $me->branch_id === null;
        // Orders of a vendor with branches are answered by the branch that has them, or by head office.
        $open = $o->stage === 'sent' || $o->stage === 'accepted';

        return [
            'cancel' => $side === 'centre' && $free !== null, 'cancelWhy' => $side === 'centre' ? $free : null, 'pay' => $me instanceof StaffMember && $me->may(Ability::PayOrders) && $after && $o->pay_state === 'open' && $toPay > 0,
            // Nothing arrives before the vendor has the money that it asked for first.
            'receive' => $side === 'centre' && ($o->stage === 'on_way' || ($o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid'))), 'back' => $side === 'centre' && $o->stage === 'received' && $o->lines->contains(fn (OrderLine $l): bool => $this->returns->left($o, $l) > 0),
            'accept' => $side === 'vendor' && $o->stage === 'sent', 'refuse' => $head && $o->stage === 'sent', 'send' => $side === 'vendor' && $o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid'),
            'money' => ($head || ($side === 'vendor' && $o->pay_way === 'delivery')) && $after && $o->pay_state !== 'paid' && $toPay > 0, 'stop' => $head && in_array($o->stage, ['accepted', 'on_way'], true),
            'pass' => $side === 'vendor' && $o->branch_id !== null && $open, 'hand' => $head && $open && $o->vendor->branches()->where('open', true)->exists(),
        ];
    }

    /** @return array<string, mixed> */
    public function vendorPage(VendorMember $me, bool $all): array
    {
        $v = $me->vendor;
        $country = Country::of($v->country);
        $mine = fn () => Order::ofVendor($v->id)->when($me->branch_id, fn ($q, string $id) => $q->where('orders.branch_id', $id));
        $list = $mine()->with(['vendor', 'returns', 'branch'])->withCount('lines')->when(! $all, fn ($q) => $q->where(fn ($w) => $w->whereIn('stage', Order::RUNNING)->orWhere(fn ($p) => $p->where('stage', 'received')->where('pay_state', '<>', 'paid'))->orWhereHas('returns', fn ($r) => $r->whereIn('stage', ['asked', 'agreed', 'referee']))->orWhere('created_at', '>', now()->subDays(30))))->orderByDesc('number')->limit(100)->get();
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(7, 0));
        $sold = $mine()->whereIn('stage', ['accepted', 'on_way', 'received'])->where('created_at', '>=', $weeks[0])->get(['id', 'total_cents', 'created_at']);
        $month = now($country->timezone)->startOfMonth();
        $rows = $list->map(fn (Order $o): array => [...$this->row($o, $me->branch_id === null ? 'vendor' : 'branch'), 'branch' => $o->branch?->name, 'branchBy' => $this->branchBy($o, $country)]);
        $branches = $v->branches()->exists();

        return [
            'numbers' => [
                'answer' => $mine()->where('stage', 'sent')->count(), 'send' => $mine()->where('stage', 'accepted')->count(), 'back' => OrderReturn::query()->whereIn('stage', ['asked', 'agreed'])->whereHas('order', fn ($q) => $q->where('vendor_id', $v->id)->when($me->branch_id, fn ($b, string $id) => $b->where('branch_id', $id)))->count(),
                'month' => (int) $mine()->whereIn('stage', ['accepted', 'on_way', 'received'])->where('created_at', '>=', $month)->sum('total_cents'),
            ],
            'orders' => array_values($rows->sortByDesc(fn (array $r): int => $r['todo'] === null ? 0 : 1)->values()->all()), 'all' => $all, 'branches' => $branches,
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => (int) $sold->filter(fn (Order $o): bool => $o->created_at->betweenIncluded($w, $w->copy()->endOfWeek()))->sum('total_cents'), $weeks)],
            'most' => array_values(DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')->where('orders.vendor_id', $v->id)->when($me->branch_id, fn ($q, string $id) => $q->where('orders.branch_id', $id))->whereIn('orders.stage', ['accepted', 'on_way', 'received'])->where('orders.created_at', '>=', $weeks[0])->selectRaw('order_lines.name, sum(order_lines.amount) as n')->groupBy('order_lines.name')->orderByDesc('n')->orderBy('order_lines.name')->limit(6)->get()->map(fn (object $l): array => ['name' => $l->name, 'value' => (int) $l->n])->all()),
        ];
    }

    /** @return array<string, mixed> For HQ: numbers, and only the orders that a centre asked us to look at */
    public function forHq(): array
    {
        $since = now()->subDays(30);
        $all = Order::query()->where('created_at', '>=', $since)->toBase()->selectRaw("count(*) as n, count(*) filter (where stage = 'sent' and answer_by < now()) as late, count(*) filter (where stage in ('cancelled', 'refused')) as ended")->first();

        return [
            'orders' => ['month' => (int) ($all->n ?? 0), 'late' => (int) ($all->late ?? 0), 'ended' => (int) ($all->ended ?? 0)],
            'disputes' => array_values(OrderReturn::query()->with('order.vendor')->where('stage', 'referee')->oldest('updated_at')->limit(50)->get()->map(fn (OrderReturn $r): array => ['id' => $r->id, 'order' => $r->order->number, 'centre' => $r->order->centre_name, 'vendor' => $r->order->vendor->name, 'reason' => $r->reason, 'amount' => $r->amount_cents, 'since' => $this->time($r->updated_at)])->all()),
            // Vendors that keep centres waiting. This is a reason to call them.
            'slow' => array_values(Order::query()->with('vendor')->where('stage', 'sent')->where('answer_by', '<', now())->get()->groupBy('vendor_id')->map(fn (Collection $of): array => ['id' => (string) $of->first()?->vendor_id, 'name' => (string) $of->first()?->vendor->name, 'orders' => $of->count()])->sortByDesc('orders')->take(10)->values()->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function back(OrderReturn $r, string $side, Country $country): array
    {
        return [
            'id' => $r->id, 'reason' => $r->reason, 'words' => $r->words, 'wants' => $r->wants, 'lines' => array_map(fn (array $l): array => ['name' => $l['name'], 'amount' => $l['amount']], $r->lines), 'amount' => $r->amount_cents, 'stage' => $r->stage, 'answer' => $r->answer, 'how' => $r->how, 'asked' => $r->referee_words, 'judge' => $r->judge,
            'due' => $r->due_at?->copy()->setTimezone($country->timezone)->toDateString(), 'off' => $r->off, 'at' => $this->time($r->created_at), ...app(ServiceReport::class)->way($r, $side === 'branch' ? 'vendor' : $side, $country),
            'may' => [
                'answer' => $side === 'vendor' && $r->stage === 'asked', 'noMoney' => $side === 'vendor' && $r->stage === 'agreed' && $r->reason === 'cancelled', 'settle' => $side === 'vendor' && $r->stage === 'agreed', 'close' => $side === 'centre' && in_array($r->stage, ['settled', 'agreed'], true),
                'withdraw' => $side === 'centre' && $r->reason !== 'cancelled' && in_array($r->stage, ['asked', 'no'], true), 'referee' => $side === 'centre' && $this->returns->mayAskReferee($r),
            ],
        ];
    }

    /**
     * Where it is inside the vendor. The centre does not see this: it buys from the vendor.
     *
     * @return array<string, mixed>
     */
    private function places(Order $o, string $side, bool $head): array
    {
        if ($side === 'centre') {
            return [];
        }

        $address = $o->delivery['address'];

        return [
            'branch' => $o->branch?->name, 'branchBy' => $this->branchBy($o, Country::of($o->vendor->country)),
            'tried' => $head || $side === 'hq' ? array_map(fn (array $t): array => ['name' => $t['name'], 'why' => $t['why'], 'late' => $t['late'], 'at' => $this->time(new Carbon($t['at']))], $o->tried) : [],
            'branches' => $head && in_array($o->stage, ['sent', 'accepted'], true) ? array_values($o->vendor->branches()->where('open', true)->get()->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name, 'town' => $b->town, 'able' => $this->stock->hasAll($b, $o), 'near' => $b->servesAddress($address), 'here' => $b->id === $o->branch_id])->all()) : [],
            'picks' => $side === 'vendor' ? array_values(OrderPick::query()->with('stock')->where('order_id', $o->id)->where('amount', '>', 0)->orderBy('id')->get()->map(fn (OrderPick $p): array => ['line' => $p->order_line_id, 'batch' => $p->stock->batch, 'ends' => $p->stock->ends_on, 'amount' => $p->amount])->all()) : [],
        ];
    }

    private function branchBy(Order $o, Country $country): ?string
    {
        return $o->stage === 'sent' && $o->branch_by !== null ? $o->branch_by->copy()->setTimezone($country->timezone)->format('D j M, H:i') : null;
    }

    /** @return ?array<string, mixed> The newest offer of another vendor, with the prices of now */
    private function offer(Order $o, StaffMember|VendorMember|null $me): ?array
    {
        $offer = $o->offers->first();

        if ($offer === null) {
            return null;
        }

        $products = Product::query()->with('vendor')->whereKey(array_column($offer->lines, 'product'))->get()->keyBy('id');
        $lines = array_map(function (array $l) use ($products): array {
            $p = $products[$l['product']];

            return ['for' => $l['for'], 'product' => $this->catalogue->line($p), 'amount' => $l['amount'], 'sum' => $l['amount'] * $p->price_cents, 'before' => $l['price'] === $p->price_cents ? null : $l['price']];
        }, $offer->lines);
        $open = $offer->isOpen() && in_array($o->stage, ['sent', 'accepted'], true);

        return [
            'id' => $offer->id, 'vendor' => $offer->vendor->name, 'why' => $offer->why, 'stage' => $offer->stage === 'open' && ! $open ? 'ended' : $offer->stage, 'answer' => $offer->answer, 'lines' => $lines, 'total' => array_sum(array_column($lines, 'sum')), 'days' => (int) $products->max('days'),
            'ways' => $this->money->ways($offer->vendor), 'until' => $offer->ends_at->copy()->setTimezone(Country::of($o->vendor->country)->timezone)->format('D j M, H:i'), 'paid' => $o->pay_state !== 'open', 'may' => $open && $me instanceof StaffMember && $me->may(Ability::ApproveBuying),
        ];
    }

    /** @return ?array{id: string, number: int, of: string} The order that came in place of this one, or the one before it */
    private function instead(Order $o): ?array
    {
        $next = Order::ofCentre($o->for_centre_id)->where('replaces_id', $o->id)->first(['id', 'number']);
        $before = $o->replaces_id === null ? null : Order::ofCentre($o->for_centre_id)->find($o->replaces_id, ['id', 'number']);

        return match (true) {
            $next !== null => ['id' => $next->id, 'number' => $next->number, 'of' => 'next'], $before !== null => ['id' => $before->id, 'number' => $before->number, 'of' => 'before'], default => null,
        };
    }

    private function late(Order $o, Country $country): bool
    {
        return ($o->stage === 'sent' && $o->answer_by->isPast()) || (in_array($o->stage, ['accepted', 'on_way'], true) && $o->deliver_by !== null && $o->deliver_by < $country->today()->toDateString());
    }

    /** What comes back is solved by head office: it has the money. */
    private function forVendor(Order $o, bool $head = true): ?string
    {
        return match (true) {
            $head && $o->returns->contains('stage', 'asked') => 'Answer: something comes back', $head && $o->returns->contains('stage', 'agreed') => 'Solve what comes back', $o->stage === 'sent' => 'Say yes or no',
            $head && $o->pay_state === 'said' && $o->stage !== 'cancelled' => 'Look if the money is there', $o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid') => 'Send it', default => null,
        };
    }

    private function forCentre(Order $o, Country $country): ?string
    {
        return match (true) {
            $o->returns->contains('stage', 'settled') => 'Check if it is solved', $o->returns->contains(fn (OrderReturn $r): bool => $this->returns->mayAskReferee($r)) => 'You can ask HQ', $this->late($o, $country) => 'Late: wait, or cancel free',
            $o->pay_state === 'open' && $o->pay_way === 'first' && $o->stage === 'accepted' => 'Pay, then they send it', $o->pay_state === 'open' && $o->stage === 'received' && OrderDesk::toPay($o) > 0 => 'Pay', default => null,
        };
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone('Africa/Johannesburg')->format('j M, H:i');
    }
}
