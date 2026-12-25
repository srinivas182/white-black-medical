<?php

declare(strict_types=1);

namespace App\Buying;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Shop\Branch;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMoney;
use App\Shop\Vendors;

/**
 * HQ keeps late orders moving. It never buys and never holds money, so to another vendor it can only offer:
 * another vendor is another contract, another price and another bank account. The centre says yes or no.
 */
final readonly class LateDesk
{
    public function __construct(private OrderRules $rules, private OrderTalk $talk, private BranchDesk $branches, private Vendors $vendors, private Catalogue $catalogue, private VendorMoney $money, private OrderDesk $desk, private BuyDesk $buying) {}

    public function isLate(Order $order): bool
    {
        return ($order->stage === 'sent' && $order->answer_by->isPast()) || (in_array($order->stage, ['accepted', 'on_way'], true) && $order->deliver_by !== null && $order->deliver_by < Country::of($order->vendor->country)->today()->toDateString());
    }

    /** After a call for example. Both sides read it. */
    public function note(Order $order, string $words, HqMember $by): void
    {
        $order = $this->late($order, $by);
        $this->talk->step($order, 'Black and White Medicals', 'hq_note', "writes: {$words}", ['why' => $words]);
        $this->talk->newsToCentre($order, News::HqWrote);
        $this->talk->newsToVendor($order, News::HqWrote);
    }

    public function toBranch(Order $order, Branch $to, HqMember $by): void
    {
        $order = $this->late($order, $by);
        $this->branches->hand($order, $to, $by);
        $this->talk->step($order->refresh(), 'Black and White Medicals', 'hq_branch', "gave it to the branch {$to->name} of {$order->vendor->name}");
        $this->talk->newsToCentre($order, News::AnotherBranch);
    }

    /** @param  array<string, array{product: string, amount: int}>  $choice  Per line of the late order */
    public function offer(Order $order, Vendor $vendor, array $choice, string $why, HqMember $by): OrderOffer
    {
        $order = $this->late($order, $by);
        $this->vendors->notOwn($vendor, $by);

        if ($order->stage === 'on_way') {
            throw new Refusal('It is on the way already. With a second order the centre would get it twice.');
        }

        if ($vendor->id === $order->vendor_id || $this->money->ways($vendor) === []) {
            throw new Refusal('Choose another vendor that centres can pay.');
        }

        OrderOffer::query()->where(['order_id' => $order->id, 'stage' => 'open'])->where('ends_at', '<=', now())->update(['stage' => 'ended']);

        if (OrderOffer::query()->where(['order_id' => $order->id, 'stage' => 'open'])->exists()) {
            throw new Refusal('The centre has an offer already and has not answered yet.');
        }

        $products = $this->catalogue->open()->where('vendor_id', $vendor->id)->whereKey(array_column($choice, 'product'))->get()->keyBy('id');
        $lines = [];

        foreach ($order->lines as $line) {
            $chosen = $choice[$line->id] ?? throw new Refusal("Choose something in place of {$line->name}.");
            $product = $products[$chosen['product']] ?? throw new Refusal('This product is not in the store any more.');

            if (in_array($product->id, array_column($lines, 'product'), true)) {
                throw new Refusal('Choose each product only once.');
            }

            $lines[] = ['for' => $line->name, 'product' => $product->id, 'amount' => $chosen['amount'], 'price' => $product->price_cents];
        }

        $offer = OrderOffer::create(['order_id' => $order->id, 'vendor_id' => $vendor->id, 'lines' => $lines, 'why' => $why, 'ends_at' => $this->rules->workdayEnd($this->rules->number('offerDays'), Country::of($order->vendor->country))]);
        // Both sides read this line. Who the other vendor is stands only on the offer, for the centre.
        $this->talk->step($order, 'Black and White Medicals', 'hq_offer', 'found another vendor for it. The centre decides');
        $this->talk->newsToCentre($order, News::AnotherVendor);

        return $offer;
    }

    /** Ends the late order and makes the new one, in one step or not at all. */
    public function take(OrderOffer $offer, string $way, int $expected, bool $understood, Centre $centre, StaffMember $by): Order
    {
        [$offer, $order] = $this->open($offer);

        if ($order->pay_state !== 'open' && ! $understood) {
            throw new Refusal('You paid the first vendor already. Tick that you have read what this means.');
        }

        // First the new one: when a price or a limit is in the way, the old order stays as it is.
        $new = $this->buying->instead($order, $offer, $way, $expected, $centre, $by);
        $this->desk->endForOther($order, $by, $new->vendor->name);
        $offer->update(['stage' => 'taken']);

        return $new;
    }

    public function refuse(OrderOffer $offer, string $why, StaffMember $by): void
    {
        [$offer, $order] = $this->open($offer);
        $offer->update(['stage' => 'no', 'answer' => $why]);
        $this->talk->step($order, $by, 'offer_no', "does not want the other vendor: {$why}", ['why' => $why]);
    }

    /**
     * What other vendors have for each line. The cheapest vendor that has all of it stands first: HQ earns nothing from the choice.
     *
     * @return list<array{id: string, name: string, days: int, total: int, lines: list<array{line: string, options: list<array<string, mixed>>}>}>
     */
    public function others(Order $order): array
    {
        $groups = Product::query()->whereKey($order->lines->pluck('product_id'))->pluck('group', 'id');
        $found = $this->catalogue->open()->with('vendor')->whereIn('group', $groups->unique()->values())->where('vendor_id', '<>', $order->vendor_id)->orderBy('price_cents')->orderBy('id')->limit(600)->get()->toBase()->groupBy('vendor_id');
        $all = [];

        foreach ($found as $products) {
            $vendor = $products->firstOrFail()->vendor;

            if ($this->money->ways($vendor) === []) {
                continue;
            }

            $lines = [];
            $first = [];

            foreach ($order->lines as $line) {
                $options = $products->where('group', $groups[$line->product_id] ?? '')->map(fn (Product $p): array => ['same' => $this->same($line->name, $p->shown['name'] ?? $p->name), 'product' => $p])->filter(fn (array $o): bool => $o['same'] > 0)->sortBy([['same', 'desc'], fn (array $a, array $b): int => $a['product']->price_cents <=> $b['product']->price_cents])->take(5)->values();

                if ($options->isEmpty()) {
                    continue 2;
                }

                $first[] = $options[0]['product']->price_cents * $line->amount;
                $lines[] = ['line' => $line->id, 'options' => array_values($options->map(fn (array $o): array => $this->catalogue->line($o['product']))->all())];
            }

            $all[] = ['id' => $vendor->id, 'name' => $vendor->name, 'days' => (int) collect($lines)->max(fn (array $l): int => $l['options'][0]['days']), 'total' => array_sum($first), 'lines' => $lines];
        }

        usort($all, fn (array $a, array $b): int => [$a['total'], $a['days']] <=> [$b['total'], $b['days']]);

        return array_slice($all, 0, 10);
    }

    /** How many words two names share. "Nitrile gloves" and "Gloves, latex" share one. A person still has to read them. */
    private function same(string $a, string $b): int
    {
        $words = function (string $name): array {
            preg_match_all('/\p{L}{3,}/u', mb_strtolower($name), $found);

            return array_map(fn (string $w): string => rtrim($w, 's'), $found[0]);
        };

        return count(array_intersect(array_unique($words($a)), $words($b)));
    }

    private function late(Order $order, HqMember $by): Order
    {
        $order = Order::query()->with(['vendor', 'lines', 'branch'])->lockForUpdate()->findOrFail($order->id);
        $this->vendors->notOwn($order->vendor, $by);

        return $this->isLate($order) ? $order : throw new Refusal('This order is not late any more.');
    }

    /** @return array{OrderOffer, Order} */
    private function open(OrderOffer $offer): array
    {
        $order = Order::query()->with(['vendor', 'lines'])->lockForUpdate()->findOrFail($offer->order_id);
        $offer = OrderOffer::query()->with('vendor')->lockForUpdate()->findOrFail($offer->id);

        return $offer->isOpen() && in_array($order->stage, ['sent', 'accepted'], true) ? [$offer, $order] : throw new Refusal('This offer is over. Look at the order again.');
    }
}
