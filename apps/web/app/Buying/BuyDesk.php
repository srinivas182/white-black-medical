<?php

declare(strict_types=1);

namespace App\Buying;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Quotes\Quote;
use App\Quotes\QuoteLine;
use App\Refusal;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\VendorMoney;
use Illuminate\Support\Collection;

/** From a basket to orders. Works inside the centre. */
final readonly class BuyDesk
{
    public function __construct(private Catalogue $catalogue, private VendorMoney $money, private OrderRules $rules, private OrderTalk $talk, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private BranchDesk $branches) {}

    /** Zero takes it out. */
    public function put(string $productId, int $amount, StaffMember $by): void
    {
        $mine = BasketLine::query()->where('staff_member_id', $by->id);

        if ($amount === 0) {
            $mine->where('product_id', $productId)->delete();

            return;
        }

        $product = $this->catalogue->open()->with('vendor')->find($productId) ?? throw new Refusal('This product is not in the store any more.');

        if ($this->money->ways($product->vendor) === []) {
            throw new Refusal("{$product->vendor->name} has not said yet how you can pay. We asked them. Please try again later.");
        }

        if ((clone $mine)->where('product_id', '<>', $productId)->count() >= $this->rules->number('mostInBasket')) {
            throw new Refusal('Your basket is full. Send it first, then go on.');
        }

        $line = (clone $mine)->where('product_id', $productId)->first();
        $line === null
            ? BasketLine::create(['staff_member_id' => $by->id, 'product_id' => $productId, 'amount' => $amount, 'price_cents' => $product->price_cents])
            : $line->update(['amount' => $amount, 'price_cents' => $product->price_cents]);
    }

    /** @param  array{address: string, person: string, phone: string, note: string}  $delivery */
    public function ask(string $why, array $delivery, Centre $centre, StaffMember $by): BuyRequest
    {
        // Two taps on the button: the second one finds an empty basket.
        $basket = BasketLine::query()->where('staff_member_id', $by->id)->orderBy('id')->lockForUpdate()->get();

        if ($basket->isEmpty()) {
            throw new Refusal('Your basket is empty.');
        }

        $products = $this->products(array_values($basket->map(fn (BasketLine $l): string => $l->product_id)->all()));
        $total = $basket->sum(fn (BasketLine $l): int => $l->amount * $products[$l->product_id]->price_cents);
        $request = BuyRequest::create(['asked_by' => $by->id, 'why' => $why, 'delivery' => $delivery, 'lines' => $basket->map(fn (BasketLine $l): array => ['product' => $l->product_id, 'name' => $products[$l->product_id]->name, 'amount' => $l->amount, 'price' => $products[$l->product_id]->price_cents])->values()->all()]);
        BasketLine::query()->whereKey($basket->modelKeys())->delete();
        $this->log->centre($by, 'buy.asked', ['total' => Money::text($total), 'why' => $why]);

        if (! $this->mayApprove($by, $total)) {
            foreach ($this->approvers($total) as $person) {
                $this->messenger->toStaff('order_asked', ['centre' => $this->looks->of($centre)->name(), 'name' => $by->name, 'total' => Money::text($total), 'link' => route('centre.buy', $request->id)], $person->phone);
            }
        }

        return $request;
    }

    /**
     * The yes counts for exactly what was on the screen.
     *
     * @param  array<string, int>  $amounts  Per product. Zero leaves it out.
     * @param  array<string, string>  $ways  Per vendor
     * @return list<Order>
     */
    public function approve(BuyRequest $request, array $amounts, array $ways, int $expected, Centre $centre, StaffMember $by): array
    {
        $request = $this->waiting($request);
        $lines = [];

        foreach ($request->lines as $line) {
            $amount = $amounts[$line['product']] ?? $line['amount'];
            $amount > 0 && $lines[] = [...$line, 'amount' => $amount];
        }

        if ($lines === []) {
            throw new Refusal('Nothing is left to buy. Say no instead, with a reason.');
        }

        $products = $this->products(array_column($lines, 'product'));
        $total = array_sum(array_map(fn (array $l): int => $l['amount'] * $products[$l['product']]->price_cents, $lines));

        if ($total !== $expected) {
            throw new Refusal('A price has changed. Look at the new total before you say yes.');
        }

        if (! $this->mayApprove($by, $total)) {
            throw new Refusal('This is above your limit. The owner has to say yes.');
        }

        $request->update(['state' => 'approved', 'answered_by' => $by->id, 'answered_at' => now(), 'lines' => array_map(fn (array $l): array => [...$l, 'price' => $products[$l['product']]->price_cents], $lines)]);
        $this->log->centre($by, 'buy.approved', ['total' => Money::text($total)]);
        $orders = [];

        foreach (collect($lines)->groupBy(fn (array $l): string => $products[$l['product']]->vendor_id) as $vendorId => $group) {
            $orders[] = $this->order($request, array_values($group->all()), $products, $ways[$vendorId] ?? '', $centre, $by);
        }

        return $orders;
    }

    /** The goods of an offer in place of a late order. The same limits count, and exactly the total on the screen. */
    public function instead(Order $late, OrderOffer $offer, string $way, int $expected, Centre $centre, StaffMember $by): Order
    {
        $products = $this->products(array_column($offer->lines, 'product'));
        $lines = array_map(fn (array $l): array => ['product' => $l['product'], 'name' => $products[$l['product']]->name, 'amount' => $l['amount'], 'price' => $products[$l['product']]->price_cents], $offer->lines);
        $total = array_sum(array_map(fn (array $l): int => $l['amount'] * $l['price'], $lines));

        if ($total !== $expected) {
            throw new Refusal('A price has changed. Look at the new total before you say yes.');
        }

        if (! $this->mayApprove($by, $total)) {
            throw new Refusal('This is above your limit. The owner has to say yes.');
        }

        $before = BuyRequest::query()->findOrFail($late->request_id);
        $request = BuyRequest::create(['asked_by' => $before->asked_by, 'why' => "In place of order {$late->number}", 'delivery' => $before->delivery, 'lines' => $lines]);
        $request->update(['state' => 'approved', 'answered_by' => $by->id, 'answered_at' => now()]);
        $this->log->centre($by, 'buy.approved', ['total' => Money::text($total)]);

        return $this->order($request, $lines, $products, $way, $centre, $by, $late->id);
    }

    /** A price that the vendor wrote for this centre. The limits count, and exactly the total on the screen. */
    public function fromQuote(Quote $quote, string $way, int $expected, Centre $centre, StaffMember $by): Order
    {
        $said = $quote->current();
        $products = $this->products(array_values($said->map(fn (QuoteLine $l): string => $l->product_id)->all()));
        $lines = array_values($said->map(fn (QuoteLine $l): array => ['product' => $l->product_id, 'name' => $l->name, 'amount' => $l->amount, 'price' => $l->price_cents])->all());

        if ($quote->total_cents !== $expected) {
            throw new Refusal('The price has changed. Look at it again before you say yes.');
        }

        if (! $this->mayApprove($by, $expected)) {
            throw new Refusal('This is above your limit. The owner has to say yes.');
        }

        $request = BuyRequest::create(['asked_by' => $quote->asked_by, 'why' => "Price {$quote->number}: {$quote->need}", 'delivery' => $quote->delivery, 'lines' => $lines]);
        $request->update(['state' => 'approved', 'answered_by' => $by->id, 'answered_at' => now()]);
        $this->log->centre($by, 'buy.approved', ['total' => Money::text($expected)]);

        return $this->order($request, $lines, $products, $way, $centre, $by, null, $quote);
    }

    public function refuse(BuyRequest $request, string $reason, StaffMember $by): void
    {
        $request = $this->waiting($request);
        $request->update(['state' => 'refused', 'answered_by' => $by->id, 'answered_at' => now(), 'reason' => $reason]);
        $this->log->centre($by, 'buy.refused', ['why' => $reason]);
    }

    public function withdraw(BuyRequest $request, StaffMember $by): void
    {
        $request = $this->waiting($request);

        if ($request->asked_by !== $by->id) {
            throw new Refusal('Only the person who asked can take it back.');
        }

        $request->update(['state' => 'withdrawn', 'answered_at' => now()]);
        $this->log->centre($by, 'buy.withdrawn');
    }

    public function setLimit(int $cents, StaffMember $by): void
    {
        $settings = BuySettings::current();
        $before = $settings->manager_limit_cents;
        $settings->fill(['manager_limit_cents' => $cents])->save();
        $this->log->centre($by, 'buy.limit', ['before' => Money::text($before), 'now' => Money::text($cents)]);
    }

    public function mayApprove(StaffMember $who, int $total): bool
    {
        return $who->may(Ability::ApproveBuying) && ($who->isOwner() || $total <= BuySettings::current()->manager_limit_cents);
    }

    /** @return Collection<int, StaffMember> */
    public function approvers(int $total): Collection
    {
        return StaffMember::query()->where('status', 'active')->get()->toBase()->filter(fn (StaffMember $m): bool => $this->mayApprove($m, $total))->values();
    }

    /**
     * @param  list<array{product: string, name: string, amount: int, price: int}>  $lines
     * @param  Collection<string, Product>  $products
     */
    private function order(BuyRequest $request, array $lines, Collection $products, string $way, Centre $centre, StaffMember $by, ?string $replaces = null, ?Quote $quote = null): Order
    {
        // In the store the price of now counts. In a quote it is the one that the vendor promised.
        $price = fn (array $l): int => $quote === null ? $products[$l['product']]->price_cents : $l['price'];
        $goods = collect($lines)->map(fn (array $l): Product => $products[$l['product']]);
        $vendor = $goods->firstOrFail()->vendor;

        if (! in_array($way, $this->money->ways($vendor), true)) {
            throw new Refusal("Choose how you pay {$vendor->name}.");
        }

        $country = Country::of($vendor->country);
        $total = array_sum(array_map(fn (array $l): int => $l['amount'] * $price($l), $lines));
        $order = Order::create([
            'for_centre_id' => $centre->id, 'vendor_id' => $vendor->id, 'request_id' => $request->id, 'centre_name' => $this->looks->of($centre)->name(), 'delivery' => $request->delivery, 'total_cents' => $total,
            'vat_cents' => $vendor->vat_number === null ? null : Money::vatInside($total, $country->vatRateOn($country->today()->toDateString())), 'pay_way' => $way, 'return_days' => $vendor->return_days, 'pay_days' => $vendor->pay_days,
            'replaces_id' => $replaces, 'store_days' => $quote->days ?? (int) $goods->max('days'), 'answer_by' => $this->rules->workdayEnd($vendor->answer_days, $country),
        ])->refresh();

        foreach ($lines as $l) {
            $p = $products[$l['product']];
            $face = $p->shown ?? $p->wanted;
            OrderLine::create(['order_id' => $order->id, 'product_id' => $p->id, 'name' => $face['name'], 'unit' => $face['unit'], 'code' => $face['code'], 'price_cents' => $price($l), 'amount' => $l['amount'], 'sterile' => $face['sterile'], 'warranty' => $face['warranty']]);
        }

        $this->talk->step($order, $by, 'ordered', 'ordered', ['total' => Money::text($total, $country->sign)]);
        $this->branches->start($order);
        $this->talk->toBranch($order, ($order->branch_by ?? $order->answer_by)->copy()->setTimezone($country->timezone)->format('D j M, H:i'));

        return $order;
    }

    private function waiting(BuyRequest $request): BuyRequest
    {
        $request = BuyRequest::query()->lockForUpdate()->findOrFail($request->id);

        return $request->state === 'waiting' ? $request : throw new Refusal('This request is answered already.');
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, Product>
     */
    private function products(array $ids): Collection
    {
        $found = $this->catalogue->open()->with('vendor')->whereKey($ids)->get()->toBase()->keyBy('id');

        if ($found->count() !== count(array_unique($ids))) {
            throw new Refusal('Something is not in the store any more. Take it out first.');
        }

        return $found;
    }
}
