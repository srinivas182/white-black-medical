<?php

declare(strict_types=1);

namespace App\Quotes;

use App\Buying\BuyDesk;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Buying\OrderRules;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Machines\MachineRules;
use App\Prices\Money;
use App\Refusal;
use App\Service\ServiceDesk;
use App\Service\WorkNews;
use App\Service\WorkTalk;
use App\Shop\Catalogue;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** From a question to an order. We take no part of the price, and no money goes through us. */
final readonly class QuoteDesk
{
    public const string UPDATE = 'quotes';

    /** Who sends without asking somebody. */
    private const array HEAD = [VendorMember::ADMIN, VendorMember::STAFF];

    private const array ROLES = [...self::HEAD, VendorMember::SALES];

    public function __construct(private MachineRules $rules, private OrderRules $days, private WorkTalk $talk, private Catalogue $catalogue, private BuyDesk $buying, private OrderDesk $orders, private Looks $looks, private ServiceDesk $service) {}

    /**
     * The same question to up to three vendors. Each one reads only its own products, and not who else was asked.
     *
     * @param  list<string>  $vendorIds
     * @param  array<string, int>  $amounts  Per product
     * @param  array{address: string, person: string, phone: string, note: string}  $delivery
     */
    public function ask(string $need, array $vendorIds, array $amounts, array $delivery, Centre $centre, StaffMember $by): string
    {
        $vendors = Vendor::query()->whereKey($vendorIds)->orderBy('id')->get();
        $products = $this->catalogue->open()->with('vendor')->whereKey(array_keys($amounts))->get()->keyBy('id');

        if ($vendors->isEmpty() || $vendors->count() !== count($vendorIds) || $vendors->contains(fn (Vendor $v): bool => ! $this->service->helps($v))) {
            throw new Refusal('One of these vendors does not write prices here now. Choose another one.');
        }

        if ($products->count() !== count($amounts) || $products->contains(fn (Product $p): bool => ! in_array($p->vendor_id, $vendorIds, true))) {
            throw new Refusal('Something is not in the store any more. Take it out first.');
        }

        $ask = (string) str()->uuid7();

        foreach ($vendors as $vendor) {
            $quote = Quote::create(['ask_id' => $ask, 'for_centre_id' => $centre->id, 'centre_name' => $this->looks->of($centre)->name(), 'vendor_id' => $vendor->id, 'asked_by' => $by->id, 'need' => $need, 'delivery' => $delivery, 'answer_by' => $this->days->workdayEnd($this->rules->number('answerDays'), Country::of($vendor->country))])->refresh();
            $this->write($quote, 0, array_values($products->where('vendor_id', $vendor->id)->map(fn (Product $p): array => ['product' => $p->id, 'amount' => $amounts[$p->id], 'price' => $p->price_cents])->all()), $products);
            $this->say($quote, $by, 'quote.asked');
            $this->toVendor($quote, WorkNews::QuoteAsked);
        }

        return $ask;
    }

    /**
     * A new version each time. The centre says yes to one version, never to a price that changed behind its back.
     *
     * @param  list<array{product: string, amount: int, price: int}>  $lines
     */
    public function answer(Quote $quote, array $lines, int $days, string $until, string $words, VendorMember $by): Quote
    {
        $quote = $this->fresh($quote, Quote::OPEN);
        $this->mayWork($quote, $by);
        $products = $this->catalogue->open()->with('vendor')->where('vendor_id', $quote->vendor_id)->whereKey(array_column($lines, 'product'))->get()->keyBy('id');

        if ($lines === [] || $products->count() !== count($lines)) {
            throw new Refusal('Choose products that stand in the store now.');
        }

        foreach ($lines as $l) {
            $l['price'] > $products[$l['product']]->price_cents && throw new Refusal("{$products[$l['product']]->name} costs less in the store. A price for one centre is never higher.");
        }

        $country = Country::of($quote->vendor->country);
        $total = array_sum(array_map(fn (array $l): int => $l['amount'] * $l['price'], $lines));
        $limit = $quote->vendor->sales_discount;
        // One line far under the store price counts, also when the whole looks fine.
        $check = ! in_array($by->role, self::HEAD, true) && array_any($lines, fn (array $l): bool => $products[$l['product']]->price_cents * (100 - $limit) > $l['price'] * 100);
        $quote->update([
            'version' => $quote->version + 1, 'stage' => $check ? 'check' : 'sent', 'total_cents' => $total, 'vat_cents' => $quote->vendor->vat_number === null ? null : Money::vatInside($total, $country->vatRateOn($country->today()->toDateString())),
            'days' => $days, 'valid_until' => $until, 'words' => $words ?: null, 'owner_id' => $quote->owner_id ?? $by->id, 'sent_by' => $check ? null : $by->id, 'sent_at' => $check ? null : now(), 'told' => [],
        ]);
        $this->write($quote, $quote->version, $lines, $products);

        if ($check) {
            $this->talk->toVendor($quote->vendor, [VendorMember::ADMIN], WorkNews::QuoteCheck, $quote->number);
        } else {
            $this->sent($quote, $by);
        }

        return $quote;
    }

    /** Head office says yes to a price that a sales agent may not give alone. */
    public function release(Quote $quote, int $version, VendorMember $by): void
    {
        $quote = $this->fresh($quote, ['check']);

        if (! in_array($by->role, self::HEAD, true) || $quote->owner_id === $by->id) {
            throw new Refusal('Somebody of head office has to say yes to this.');
        }

        $quote->version === $version || throw new Refusal('The price has changed. Look at it again.');
        $quote->update(['stage' => 'sent', 'sent_by' => $by->id, 'sent_at' => now()]);
        $this->sent($quote, $by);
    }

    public function decline(Quote $quote, string $reason, VendorMember $by): void
    {
        $quote = $this->fresh($quote, Quote::OPEN);
        $this->mayWork($quote, $by);
        $quote->update(['stage' => 'declined', 'reason' => $reason, 'owner_id' => $quote->owner_id ?? $by->id]);
        $this->say($quote, $by, 'quote.declined', ['why' => $reason]);
        $this->toCentre($quote, WorkNews::QuoteDeclined);
    }

    /** Head office gives it to somebody. */
    public function give(Quote $quote, VendorMember $to, VendorMember $by): void
    {
        $quote = $this->fresh($quote, Quote::OPEN);

        if ($to->vendor_id !== $quote->vendor_id || $to->status !== 'active' || ! in_array($to->role, self::ROLES, true) || ! in_array($by->role, self::HEAD, true)) {
            throw new Refusal('Choose somebody of your team who writes prices.');
        }

        $quote->update(['owner_id' => $to->id]);
        $this->toVendor($quote, WorkNews::QuoteAsked);
    }

    /** The yes makes the order. The vendor has promised already, so it does not have to say yes again. */
    public function accept(Quote $quote, int $version, int $total, string $way, Centre $centre, StaffMember $by): Order
    {
        $quote = $this->fresh($quote, ['sent']);
        $country = Country::of($quote->vendor->country);
        $quote->version === $version || throw new Refusal('The price has changed. Look at it again before you say yes.');
        $quote->valid_until < $country->today()->toDateString() && throw new Refusal('This price has ended. Ask for a new one.');
        $order = $this->buying->fromQuote($quote, $way, $total, $centre, $by);
        $quote->update(['stage' => 'accepted', 'order_id' => $order->id]);
        $this->say($quote, $by, 'quote.yes', ['order' => (string) $order->number]);
        $sender = $quote->sender;

        try {
            // Without a branch that has the goods a person has to look, so it waits for a yes like any other order.
            $sender?->status === 'active' && DB::transaction(fn () => $this->orders->accept($order->refresh(), $country->today()->addDays((int) $quote->days)->toDateString(), null, $sender));
        } catch (Refusal) {
            $order->refresh();
        }

        $this->toVendor($quote, WorkNews::QuoteYes);

        foreach (Quote::ofCentre($centre->id)->with('vendor')->where('ask_id', $quote->ask_id)->whereKeyNot($quote->id)->whereIn('stage', Quote::OPEN)->orderBy('id')->lockForUpdate()->get() as $other) {
            $other->update(['stage' => 'withdrawn', 'reason' => 'They took another price']);
            $this->toVendor($other, WorkNews::QuoteNo);
        }

        return $order->refresh();
    }

    public function no(Quote $quote, string $reason, StaffMember $by): void
    {
        $quote = $this->fresh($quote, Quote::OPEN);
        $quote->update(['stage' => $quote->stage === 'sent' ? 'no' : 'withdrawn', 'reason' => $reason]);
        $this->say($quote, $by, 'quote.no', ['why' => $reason]);
        $this->toVendor($quote, WorkNews::QuoteNo);
    }

    /** Somebody without the right to buy found the price, and asks for a yes. */
    public function askForYes(Quote $quote, StaffMember $by): void
    {
        $quote = $this->fresh($quote, ['sent']);
        $people = $this->buying->approvers((int) $quote->total_cents);
        in_array('approver', $quote->told, true) && throw new Refusal('They have a message already.');
        $this->talk->toCentre($quote->for_centre_id, $quote->centre_name, array_values($people->map(fn (StaffMember $s): string => $s->id)->all()), WorkNews::QuoteWaits, $quote->number, route('centre.quote', $quote->ask_id));
        $quote->update(['told' => [...$quote->told, 'approver']]);
    }

    /** A sales agent works on own quotes and on those that nobody has taken. */
    public function mayWork(Quote $quote, VendorMember $me): void
    {
        abort_unless($quote->vendor_id === $me->vendor_id && (in_array($me->role, self::HEAD, true) || ($me->role === VendorMember::SALES && in_array($quote->owner_id, [null, $me->id], true))), 404);
    }

    public function mayRelease(VendorMember $me): bool
    {
        return in_array($me->role, self::HEAD, true);
    }

    public function toCentre(Quote $quote, WorkNews $news): void
    {
        $this->talk->toCentre($quote->for_centre_id, $quote->centre_name, [$quote->asked_by], $news, $quote->number, route('centre.quote', $quote->ask_id));
    }

    public function toVendor(Quote $quote, WorkNews $news): void
    {
        $this->talk->toVendor($quote->vendor, self::ROLES, $news, $quote->number, null, $quote->owner_id);
    }

    private function sent(Quote $quote, VendorMember $by): void
    {
        $this->say($quote, $by, 'quote.sent', ['total' => Money::text((int) $quote->total_cents, Country::of($quote->vendor->country)->sign)]);
        $this->toCentre($quote, WorkNews::QuoteSent);
    }

    /**
     * @param  list<array{product: string, amount: int, price: int}>  $lines
     * @param  Collection<string, Product>  $products
     */
    private function write(Quote $quote, int $version, array $lines, Collection $products): void
    {
        foreach ($lines as $l) {
            $p = $products[$l['product']];
            $face = $p->shown ?? $p->wanted;
            QuoteLine::create(['quote_id' => $quote->id, 'version' => $version, 'product_id' => $p->id, 'name' => $face['name'], 'unit' => $face['unit'], 'amount' => $l['amount'], 'price_cents' => $l['price'], 'store_cents' => $p->price_cents]);
        }

        $quote->unsetRelation('lines');
    }

    /** @param  array<string, string>  $details */
    private function say(Quote $quote, StaffMember|VendorMember $by, string $action, array $details = []): void
    {
        $this->talk->step($quote->for_centre_id, $quote->centre_name, $quote->vendor, $by, $action, ['number' => (string) $quote->number, ...$details]);
    }

    /** @param  list<string>  $stages */
    private function fresh(Quote $quote, array $stages): Quote
    {
        $quote = Quote::query()->with('vendor')->lockForUpdate()->findOrFail($quote->id);

        return in_array($quote->stage, $stages, true) ? $quote : throw new Refusal('This has moved on. Look at it again.');
    }
}
