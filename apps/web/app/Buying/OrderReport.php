<?php

declare(strict_types=1);

namespace App\Buying;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Shop\VendorMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One order, as the centre, the vendor or HQ sees it. */
final readonly class OrderReport
{
    public const array SIDES = ['centre', 'vendor', 'hq'];

    public function __construct(private OrderRules $rules, private Returns $returns, private VendorMoney $money, private Catalogue $catalogue) {}

    /** @return array<string, mixed> */
    public function row(Order $o, string $side): array
    {
        $country = Country::of($o->vendor->country);

        return [
            'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor->name, 'centre' => $o->centre_name, 'at' => $this->time($o->created_at), 'stage' => $o->stage, 'pay' => $o->pay_state, 'way' => $o->pay_way, 'total' => $o->total_cents, 'count' => (int) ($o->lines_count ?? $o->lines->count()),
            'todo' => $side === 'vendor' ? $this->forVendor($o) : $this->forCentre($o, $country), 'late' => $this->late($o, $country),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Order $o, StaffMember|VendorMember|null $me): array
    {
        $o->loadMissing(['vendor', 'lines', 'returns']);
        $country = Country::of($o->vendor->country);
        $side = $me instanceof StaffMember ? 'centre' : ($me instanceof VendorMember ? 'vendor' : 'hq');
        $photos = Product::query()->with('vendor')->whereKey($o->lines->pluck('product_id'))->get()->mapWithKeys(fn (Product $p): array => [$p->id => $this->catalogue->line($p)['photo']]);
        $after = in_array($o->stage, ['accepted', 'on_way', 'received'], true);
        $toPay = OrderDesk::toPay($o);
        $free = $this->rules->freeToCancel($o, $country);
        $account = $side === 'centre' && $after && $toPay > 0 && $o->pay_way !== 'delivery' ? $this->money->current($o->vendor) : null;
        $until = $o->lines->map(fn (OrderLine $l): ?string => $this->rules->returnUntil('unopened', $o, $l, $country))->filter()->first();
        $names = ['centre' => $o->centre_name, 'vendor' => $o->vendor->name, 'hq' => 'Black and White Medicals'];

        return [
            ...$this->row($o, $side),
            'lines' => $o->lines->map(fn (OrderLine $l): array => ['id' => $l->id, 'product' => $l->product_id, 'name' => $l->name, 'unit' => $l->unit, 'code' => $l->code, 'price' => $l->price_cents, 'amount' => $l->amount, 'left' => $o->stage === 'received' ? $this->returns->left($o, $l) : 0, 'sum' => $l->price_cents * $l->amount, 'batch' => $l->batch, 'sterile' => $l->sterile, 'warranty' => $l->warranty, 'photo' => $photos[$l->product_id] ?? null])->values()->all(),
            // A vendor that said no, or never answered, does not need the address any more. HQ never does.
            'delivery' => $side === 'hq' || ($side === 'vendor' && in_array($o->stage, Order::ENDED, true)) ? ['address' => '', 'person' => '', 'phone' => '', 'note' => ''] : $o->delivery,
            'vat' => $o->vat_cents, 'toPay' => $toPay, 'payBy' => $this->rules->payBy($o, $country), 'answerBy' => $o->stage === 'sent' ? $o->answer_by->copy()->setTimezone($country->timezone)->format('D j M, H:i') : null, 'deliverBy' => $o->deliver_by, 'laterThanStore' => $this->rules->laterThanStore($o, $country),
            'promise' => $country->today()->addDays($o->store_days)->toDateString(), 'invoice' => $o->invoice, 'carrier' => $o->carrier, 'reason' => $o->reason, 'returnUntil' => $until,
            'account' => $account === null ? null : ['details' => $account->details, 'changed' => ! $account->first && $account->starts_at !== null && $account->starts_at->gt(now()->subDays($this->rules->number('warnDays'))) ? $account->starts_at->copy()->setTimezone($country->timezone)->toDateString() : null],
            'contact' => ['name' => $o->vendor->name, 'phone' => $o->vendor->phone],
            'returns' => $o->returns->map(fn (OrderReturn $r): array => $this->back($r, $side, $country))->values()->all(),
            'events' => array_values(DB::table('order_events')->where('order_id', $o->id)->orderByDesc('id')->limit(100)->get()->map(fn (object $e): array => ['id' => (int) $e->id, 'actor' => $names[$e->side], 'text' => $e->text, 'at' => $this->time(new Carbon((string) $e->created_at))])->all()),
            'may' => [
                'cancel' => $side === 'centre' && $free !== null, 'cancelWhy' => $side === 'centre' ? $free : null, 'pay' => $me instanceof StaffMember && $me->may(Ability::PayOrders) && $after && $o->pay_state === 'open' && $toPay > 0,
                // Nothing arrives before the vendor has the money that it asked for first.
                'receive' => $side === 'centre' && ($o->stage === 'on_way' || ($o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid'))), 'back' => $side === 'centre' && $o->stage === 'received' && $o->lines->contains(fn (OrderLine $l): bool => $this->returns->left($o, $l) > 0),
                'accept' => $side === 'vendor' && $o->stage === 'sent', 'refuse' => $side === 'vendor' && $o->stage === 'sent', 'send' => $side === 'vendor' && $o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid'),
                'money' => $side === 'vendor' && $after && $o->pay_state !== 'paid' && $toPay > 0, 'stop' => $side === 'vendor' && in_array($o->stage, ['accepted', 'on_way'], true),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function vendorPage(Vendor $v, bool $all): array
    {
        $country = Country::of($v->country);
        $mine = fn () => Order::ofVendor($v->id);
        $list = $mine()->with(['vendor', 'returns'])->withCount('lines')->when(! $all, fn ($q) => $q->where(fn ($w) => $w->whereIn('stage', Order::RUNNING)->orWhere(fn ($p) => $p->where('stage', 'received')->where('pay_state', '<>', 'paid'))->orWhereHas('returns', fn ($r) => $r->whereIn('stage', ['asked', 'agreed', 'referee']))->orWhere('created_at', '>', now()->subDays(30))))->orderByDesc('number')->limit(100)->get();
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(7, 0));
        $sold = $mine()->whereIn('stage', ['accepted', 'on_way', 'received'])->where('created_at', '>=', $weeks[0])->get(['id', 'total_cents', 'created_at']);
        $month = now($country->timezone)->startOfMonth();
        $rows = $list->map(fn (Order $o): array => $this->row($o, 'vendor'));

        return [
            'numbers' => [
                'answer' => $mine()->where('stage', 'sent')->count(), 'send' => $mine()->where('stage', 'accepted')->count(), 'back' => OrderReturn::query()->whereIn('stage', ['asked', 'agreed'])->whereHas('order', fn ($q) => $q->where('vendor_id', $v->id))->count(),
                'month' => (int) $mine()->whereIn('stage', ['accepted', 'on_way', 'received'])->where('created_at', '>=', $month)->sum('total_cents'),
            ],
            'orders' => array_values($rows->sortByDesc(fn (array $r): int => $r['todo'] === null ? 0 : 1)->values()->all()), 'all' => $all,
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => (int) $sold->filter(fn (Order $o): bool => $o->created_at->betweenIncluded($w, $w->copy()->endOfWeek()))->sum('total_cents'), $weeks)],
            'most' => array_values(DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')->where('orders.vendor_id', $v->id)->whereIn('orders.stage', ['accepted', 'on_way', 'received'])->where('orders.created_at', '>=', $weeks[0])->selectRaw('order_lines.name, sum(order_lines.amount) as n')->groupBy('order_lines.name')->orderByDesc('n')->orderBy('order_lines.name')->limit(6)->get()->map(fn (object $l): array => ['name' => $l->name, 'value' => (int) $l->n])->all()),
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
            'due' => $r->due_at?->copy()->setTimezone($country->timezone)->toDateString(), 'off' => $r->off, 'at' => $this->time($r->created_at),
            'may' => [
                'answer' => $side === 'vendor' && $r->stage === 'asked', 'noMoney' => $side === 'vendor' && $r->stage === 'agreed' && $r->reason === 'cancelled', 'settle' => $side === 'vendor' && $r->stage === 'agreed', 'close' => $side === 'centre' && in_array($r->stage, ['settled', 'agreed'], true),
                'withdraw' => $side === 'centre' && $r->reason !== 'cancelled' && in_array($r->stage, ['asked', 'no'], true), 'referee' => $side === 'centre' && $this->returns->mayAskReferee($r),
            ],
        ];
    }

    private function late(Order $o, Country $country): bool
    {
        return ($o->stage === 'sent' && $o->answer_by->isPast()) || (in_array($o->stage, ['accepted', 'on_way'], true) && $o->deliver_by !== null && $o->deliver_by < $country->today()->toDateString());
    }

    private function forVendor(Order $o): ?string
    {
        return match (true) {
            $o->returns->contains('stage', 'asked') => 'Answer: something comes back', $o->returns->contains('stage', 'agreed') => 'Solve what comes back', $o->stage === 'sent' => 'Say yes or no',
            $o->pay_state === 'said' && $o->stage !== 'cancelled' => 'Look if the money is there', $o->stage === 'accepted' && ($o->pay_way !== 'first' || $o->pay_state === 'paid') => 'Send it', default => null,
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
