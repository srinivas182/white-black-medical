<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\News;
use App\Buying\Order;
use App\Buying\OrderLine;
use App\Buying\OrderPick;
use App\Buying\OrderTalk;
use App\Country\Country;
use App\Refusal;
use App\Safety\NoticeDesk;
use App\Shop\BranchStock;
use App\Shop\Product;
use App\Shop\StockBook;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** The warehouse: the right batch, all pieces, and the number on each box. */
final readonly class Packing
{
    public function __construct(private DeliveryRules $rules, private StockBook $stock, private OrderTalk $talk) {}

    /** The list for one order. Made new when the goods behind it have changed. */
    public function open(Order $order, CrewMember $by): Delivery
    {
        $order = $this->ready($order, $by);
        $delivery = $this->fileOf($order);

        if ($delivery->stage !== 'pick') {
            return $delivery;
        }

        // Takes another batch when one was called back, or ends too soon by now.
        $this->stock->batches($order, $by->name);
        $this->fits($delivery) || $this->fill($delivery, $order);

        return $delivery->load('items');
    }

    /** The office can plan a driver before the warehouse begins. */
    public function fileOf(Order $order): Delivery
    {
        $delivery = Delivery::query()->lockForUpdate()->firstOrCreate(['order_id' => $order->id], ['vendor_id' => $order->vendor_id, 'branch_id' => (string) $order->branch_id])->refresh();

        // The order went to another branch: there it begins again.
        if ($delivery->branch_id !== $order->branch_id) {
            $delivery->items()->delete();
            $delivery->update(['branch_id' => (string) $order->branch_id, 'driver_id' => null, 'day' => null, 'stage' => 'pick', 'packer' => null, 'packed_at' => null, 'temp_packed' => null, 'problem' => null, 'boxes' => 0]);
        }

        return $delivery->setRelation('order', $order);
    }

    /** One scan, or the number typed by hand. Empty: there is no number on the box. */
    public function scan(Delivery $delivery, string $itemId, string $code, ?int $amount): void
    {
        $this->mustBe($delivery, 'pick');
        $item = $delivery->items()->with('line')->lockForUpdate()->findOrFail($itemId);
        $name = $item->line->name;

        if ($item->isReady()) {
            throw new Refusal("You have all of {$name} already.");
        }

        $read = Barcode::read($code);
        $batch = $item->machine && $read->batch === null ? $item->batch : $read->batchOrTyped();

        if (mb_strlen($batch) > 60 || str_contains($batch, ',')) {
            throw new Refusal('This is not one batch number. Type only the number.');
        }

        if (NoticeDesk::calledBack($item->line->product_id, $batch ?: null)) {
            throw new Refusal('This batch was called back. Put it aside, not into the box.');
        }

        if ($item->batch !== '' && NoticeDesk::plain($batch) !== NoticeDesk::plain($item->batch)) {
            throw new Refusal($batch === '' ? "Scan or type the batch. It has to be {$item->batch}." : "This is batch {$batch}. Take {$item->batch}".($item->stock_id === null ? ', like the first ones.' : ': it ends first.'));
        }

        if ($item->batch === '' && $batch === '' && $item->line->sterile) {
            throw new Refusal('This is sterile, so it has a batch number. Look for LOT on the box.');
        }

        if ($read->endsOn !== null && $read->endsOn < Country::of($delivery->order->vendor->country)->today()->toDateString()) {
            throw new Refusal('This box has ended. Put it aside.');
        }

        if ($read->endsOn !== null && $item->ends_on !== null && $read->endsOn !== $item->ends_on) {
            throw new Refusal('The box says it ends on '.Carbon::parse($read->endsOn)->format('j M Y').', our book says '.Carbon::parse($item->ends_on)->format('j M Y').'. Ask your manager.');
        }

        if ($item->machine) {
            $this->addSerial($item, $read->serialOrTyped());
        } else {
            $left = $item->amount - $item->found;
            $amount ??= $left;

            if ($amount < 1 || $amount > $left) {
                throw new Refusal($left === 1 ? 'Only 1 is missing.' : "Only {$left} are missing.");
            }

            $item->found += $amount;
        }

        $item->stock_id === null && $item->batch === '' && $item->batch = $batch;
        $item->save();
    }

    /** Not enough on the shelf. The book learns it, and we look for another batch at once. */
    public function short(Delivery $delivery, string $itemId, int $there, CrewMember $by): void
    {
        $this->mustBe($delivery, 'pick');
        $item = $delivery->items()->with('line')->findOrFail($itemId);

        if ($item->stock_id === null) {
            throw new Refusal('This product is not counted here. Tell your manager.');
        }

        if ($there < 0 || $there >= $item->amount) {
            throw new Refusal('Type how many you found. It has to be fewer than on the list.');
        }

        $order = $delivery->order;
        $stock = BranchStock::query()->findOrFail($item->stock_id);
        $this->stock->putBack($order, $by->name);
        $this->stock->count($stock, $there, "Not on the shelf, order {$order->number}", $by);
        $this->stock->take($order, $by->name);
        $this->fill($delivery, $order);
    }

    /** Somebody of the office has to look. Written after the step itself was refused. */
    public function stuck(Delivery $delivery, string $why): void
    {
        $delivery->update(['problem' => mb_substr($why, 0, 300)]);
        $this->talk->toBranch($delivery->order, News::PickingStuck);
    }

    public function pack(Delivery $delivery, int $boxes, ?float $degrees, CrewMember $by): void
    {
        $this->mustBe($delivery, 'pick');
        $delivery->load('items');

        if (! $this->fits($delivery)) {
            throw new Refusal('The order has changed. Open the list again.');
        }

        if ($delivery->items->isEmpty() || ! $delivery->items->every(fn (DeliveryItem $i): bool => $i->isReady())) {
            throw new Refusal('Something is still missing on the list.');
        }

        $this->mustBeCold($delivery, $degrees);
        $delivery->update(['stage' => 'packed', 'boxes' => $boxes, 'temp_packed' => $degrees, 'packer' => $by->name, 'packed_at' => now(), 'problem' => null]);
    }

    /** Opens a box that is packed already. */
    public function again(Delivery $delivery): void
    {
        $this->mustBe($delivery, 'packed');

        if ($delivery->order->stage !== 'accepted') {
            throw new Refusal('This was on the road already. It stays as it was packed.');
        }

        $this->empty($delivery);
    }

    /** Before it leaves. Says what is wrong, and gives the box back to the warehouse. */
    public function whyNotGood(Delivery $delivery): ?string
    {
        $back = $delivery->items()->with('line')->get()->first(fn (DeliveryItem $i): bool => NoticeDesk::calledBack($i->line->product_id, $i->batch ?: null));
        // Something that was on the road already is not picked again: the office decides.
        $new = $delivery->order->stage === 'accepted';
        $why = match (true) {
            $back !== null => "{$back->line->name}, batch {$back->batch}, was called back. Give the box to the warehouse.",
            $new && ! $this->fits($delivery) => 'The order has changed after packing. Give the box to the warehouse.',
            default => null,
        };

        if ($why !== null) {
            $new && $this->empty($delivery);
            $delivery->update(['problem' => $why, 'driver_id' => null, ...($new ? [] : ['stage' => 'back'])]);
        }

        return $why;
    }

    public function mustBeCold(Delivery $delivery, ?float $degrees): void
    {
        if (! $delivery->cold) {
            return;
        }

        if ($degrees === null) {
            throw new Refusal('Read the thermometer in the box and type the number.');
        }

        if (! $this->rules->isCold($degrees)) {
            throw new Refusal("It has to be {$this->rules->coldWords()} in the box. Stop, and call your manager.");
        }
    }

    private function empty(Delivery $delivery): void
    {
        $delivery->items()->delete();
        $delivery->update(['stage' => 'pick', 'packer' => null, 'packed_at' => null, 'temp_packed' => null, 'boxes' => 0]);
    }

    private function addSerial(DeliveryItem $item, string $serial): void
    {
        if ($serial === '' || mb_strlen($serial) > 60) {
            throw new Refusal('Each machine has its own serial number. Look for SN on the plate or the box.');
        }

        if (in_array(NoticeDesk::plain($serial), array_map(NoticeDesk::plain(...), $item->serials), true)) {
            throw new Refusal('You have this one already. Take the next machine.');
        }

        $item->serials = [...$item->serials, $serial];
        $item->found = count($item->serials);
    }

    private function fill(Delivery $delivery, Order $order): void
    {
        $delivery->items()->delete();
        $products = Product::query()->whereKey($order->lines->pluck('product_id'))->get()->keyBy('id');
        $picks = $this->picks($delivery);

        foreach ($order->lines as $line) {
            $machine = (bool) ($products[$line->product_id]->shown['setup'] ?? false);
            $of = $picks->where('order_line_id', $line->id);

            foreach ($of as $pick) {
                $this->add($delivery, $line, $machine, $pick->amount, $pick);
            }

            $of->isEmpty() && $this->add($delivery, $line, $machine, $line->amount, null);
        }

        $delivery->update(['cold' => $products->contains(fn (Product $p): bool => $p->cold), 'problem' => null]);
        $delivery->load('items');
    }

    private function add(Delivery $delivery, OrderLine $line, bool $machine, int $amount, ?OrderPick $pick): void
    {
        DeliveryItem::create(['delivery_id' => $delivery->id, 'order_line_id' => $line->id, 'machine' => $machine, 'amount' => $amount, 'stock_id' => $pick?->stock_id, 'batch' => $pick->stock->batch ?? '', 'ends_on' => $pick?->stock->ends_on]);
    }

    /** Is the list still what the book has taken from the shelf for this order? */
    private function fits(Delivery $delivery): bool
    {
        $list = $delivery->items()->get();
        $taken = fn ($rows): array => $rows->filter(fn (DeliveryItem|OrderPick $r): bool => $r->stock_id !== null)->map(fn (DeliveryItem|OrderPick $r): string => "{$r->order_line_id}:{$r->stock_id}:{$r->amount}")->sort()->values()->all();

        return $list->isNotEmpty() && $taken($list) === $taken($this->picks($delivery));
    }

    /** @return Collection<int, OrderPick> */
    private function picks(Delivery $delivery)
    {
        return OrderPick::query()->with('stock')->where('order_id', $delivery->order_id)->where('amount', '>', 0)->orderBy('id')->get();
    }

    private function ready(Order $order, CrewMember $by): Order
    {
        $order = Order::ofVendor($by->vendor_id)->with(['vendor', 'lines'])->lockForUpdate()->findOrFail($order->id);

        if ($order->branch_id !== $by->branch_id) {
            throw new Refusal('This order went to another branch.');
        }

        if ($order->stage !== 'accepted' && $order->stage !== 'on_way') {
            throw new Refusal(in_array($order->stage, Order::ENDED, true) ? 'This order was cancelled. Put the goods back on the shelf.' : 'This order is not ready to pack.');
        }

        if ($order->pay_way === 'first' && $order->pay_state !== 'paid') {
            throw new Refusal('This one waits for the payment. Do not pack it yet.');
        }

        return $order;
    }

    private function mustBe(Delivery $delivery, string $stage): void
    {
        $now = Delivery::query()->lockForUpdate()->findOrFail($delivery->id)->stage;

        if ($now !== $stage) {
            throw new Refusal('Somebody was faster. Open the list again.');
        }
    }
}
