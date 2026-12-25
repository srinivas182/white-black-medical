<?php

declare(strict_types=1);

namespace App\Shop;

use App\Buying\Order;
use App\Buying\OrderLine;
use App\Buying\OrderPick;
use App\Buying\OrderRules;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Refusal;
use App\Safety\NoticeDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What lies where, by batch. Every change is a line in stock_moves that nobody can change. */
final readonly class StockBook
{
    public function __construct(private OrderRules $rules, private VendorLog $log) {}

    /** New goods, also of a batch that is here already. */
    public function add(Branch $branch, Product $product, string $batch, ?string $endsOn, int $amount, string $note, VendorMember $by): void
    {
        $this->mustBeOwn($branch, $product);

        if (NoticeDesk::calledBack($product->id, $batch ?: null)) {
            throw new Refusal('This batch was called back. Put it aside, not on the shelf.');
        }

        $stock = $this->shelf($branch, $product->id, $batch, $endsOn);

        if ($stock->ends_on !== $endsOn) {
            throw new Refusal('This batch is here already with another end date. Look at the box again.');
        }

        $this->move($stock, 'in', $amount, $note, $by->name);
        $this->tell($product);
    }

    /** Counted by hand. The difference is written down with the reason. */
    public function count(BranchStock $stock, int $found, string $why, VendorMember|CrewMember $by): void
    {
        $stock = $this->locked($stock);

        if ($found === $stock->count) {
            return;
        }

        $before = $stock->count;
        $this->move($stock, 'count', $found - $before, $why, $by->name);
        $this->log->add($stock->branch->vendor_id, $by, 'stock.counted', ['product' => $stock->product->name, 'branch' => $stock->branch->name, 'before' => (string) $before, 'now' => (string) $found, 'why' => $why]);
        $this->tell($stock->product);
    }

    /** From one branch to another one of the same vendor. */
    public function bring(BranchStock $stock, Branch $to, int $amount, VendorMember $by): void
    {
        if ($to->vendor_id !== $stock->branch->vendor_id || $to->id === $stock->branch_id) {
            throw new Refusal('Choose another branch of yours.');
        }

        // Always in the same order, so two at the same moment never wait for each other.
        $there = $this->shelf($to, $stock->product_id, $stock->batch, $stock->ends_on);
        BranchStock::query()->whereKey([$stock->id, $there->id])->orderBy('id')->lockForUpdate()->get();
        [$stock, $there] = [$stock->refresh(), $there->refresh()];

        if ($amount > $stock->count) {
            throw new Refusal("Only {$stock->count} are here.");
        }

        $this->move($stock, 'there', -$amount, $to->name, $by->name);
        $this->move($there, 'here', $amount, $stock->branch->name, $by->name);
    }

    /** Is this product counted by the vendor at all? If not, a person knows what is there. */
    public function isCounted(string $productId): bool
    {
        return BranchStock::query()->where('product_id', $productId)->exists();
    }

    /** Can this branch send all of it, in batches that stay good long enough? */
    public function hasAll(Branch $branch, Order $order): bool
    {
        return $order->lines->every(fn (OrderLine $l): bool => ! $this->isCounted($l->product_id) || $this->good($branch->id, $l->product_id, $this->goodUntil($order))->sum('count') >= $l->amount);
    }

    /** How many of the goods of an order lie there, to choose between two branches. */
    public function pieces(Branch $branch, Order $order): int
    {
        return (int) $order->lines->sum(fn (OrderLine $l): int => (int) $this->good($branch->id, $l->product_id, $this->goodUntil($order))->sum('count'));
    }

    /** Takes the goods for an order from the shelf. What ends first goes first. */
    public function take(Order $order, string $actor): void
    {
        foreach ($order->lines as $line) {
            if (! $this->isCounted($line->product_id)) {
                continue;
            }

            if ($order->branch_id === null) {
                throw new Refusal('Choose the branch that sends it first.');
            }

            $left = $line->amount;

            foreach ($this->good($order->branch_id, $line->product_id, $this->goodUntil($order), true) as $stock) {
                $amount = min($left, $stock->count);

                if ($amount > 0) {
                    $this->move($stock, 'sold', -$amount, "Order {$order->number}", $actor, $order->id);
                    OrderPick::create(['order_id' => $order->id, 'order_line_id' => $line->id, 'stock_id' => $stock->id, 'amount' => $amount]);
                    $left -= $amount;
                }
            }

            if ($left > 0) {
                $here = $line->amount - $left;
                throw new Refusal("Only {$here} of {$line->name} are here that stay good for {$this->rules->number('leastDays')} days after delivery. Pass the order on, or count again.");
            }

            $this->tell(Product::query()->findOrFail($line->product_id));
        }
    }

    /** The order goes somewhere else, or ends before it was sent. */
    public function putBack(Order $order, string $actor): void
    {
        foreach (OrderPick::query()->with('stock.product')->where('order_id', $order->id)->where('amount', '>', 0)->orderBy('stock_id')->lockForUpdate()->get() as $pick) {
            $this->move($this->locked($pick->stock), 'back', $pick->amount, "Order {$order->number}", $actor, $order->id);
            $pick->update(['amount' => 0]);
            $this->tell($pick->stock->product);
        }
    }

    /** Goods that came back closed and fine. Only when we know which batch it was. False: count them in by hand. */
    public function cameBack(Order $order, string $lineId, int $amount, string $actor): bool
    {
        $picks = OrderPick::query()->with('stock.product')->where(['order_id' => $order->id, 'order_line_id' => $lineId])->where('amount', '>', 0)->get();
        $pick = $picks->first();

        if ($picks->count() !== 1 || $pick === null || $pick->amount < $amount || ! $pick->stock->isGoodOn(Country::of($order->vendor->country)->today()->toDateString())) {
            return false;
        }

        $this->move($this->locked($pick->stock), 'back', $amount, "Order {$order->number} came back", $actor, $order->id);
        $this->tell($pick->stock->product);

        return true;
    }

    /**
     * Just before sending: a batch can be called back or end while an order waits. Then we take another one.
     *
     * @return array<string, string> Batches per line, only for lines that came from the shelf
     */
    public function batches(Order $order, string $actor): array
    {
        $day = $this->goodUntil($order);
        $picks = fn (): Collection => OrderPick::query()->with('stock')->where('order_id', $order->id)->where('amount', '>', 0)->orderBy('id')->get()->toBase();

        $taken = $picks();
        // Nothing was taken when head office has a promised order, or when the count began after the yes.
        $missing = $order->lines->contains(fn (OrderLine $l): bool => ! $taken->contains('order_line_id', $l->id) && $this->isCounted($l->product_id));

        if ($missing || $taken->contains(fn (OrderPick $p): bool => ! $p->stock->isGoodOn($day))) {
            $this->putBack($order, $actor);
            $this->take($order, $actor);
        }

        return $picks()->groupBy('order_line_id')->map(fn (Collection $of): string => $of->map(fn (OrderPick $p): string => $p->stock->batch)->filter()->unique()->implode(', '))->all();
    }

    public function tellAll(Branch $branch): void
    {
        Product::query()->with('vendor')->whereIn('id', BranchStock::query()->where('branch_id', $branch->id)->select('product_id'))->get()->each($this->tell(...));
    }

    /** The last day on which a batch has to be good, to go into this order. */
    private function goodUntil(Order $order): string
    {
        $today = Country::of($order->vendor->country)->today();
        $there = $order->deliver_by === null ? $today->copy()->addDays($order->store_days) : Carbon::parse($order->deliver_by);

        return $there->addDays($this->rules->number('leastDays'))->toDateString();
    }

    /** @return Collection<int, BranchStock> */
    private function good(string $branchId, string $productId, string $day, bool $lock = false): Collection
    {
        return BranchStock::query()->where(['branch_id' => $branchId, 'product_id' => $productId])->where('count', '>', 0)->orderByRaw('ends_on asc nulls last')->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->toBase()
            ->filter(fn (BranchStock $s): bool => $s->isGoodOn($day))->values();
    }

    private function shelf(Branch $branch, string $productId, string $batch, ?string $endsOn): BranchStock
    {
        $key = ['branch_id' => $branch->id, 'product_id' => $productId, 'batch_plain' => NoticeDesk::plain($batch)];
        BranchStock::query()->insertOrIgnore([...$key, 'id' => (string) str()->uuid7(), 'batch' => $batch, 'ends_on' => $endsOn, 'count' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $stock = BranchStock::query()->where($key)->lockForUpdate()->firstOrFail();

        // An empty shelf remembers nothing: a typing mistake can be corrected.
        if ($stock->count === 0 && $stock->ends_on !== $endsOn) {
            $stock->update(['ends_on' => $endsOn, 'batch' => $batch]);
        }

        return $stock;
    }

    private function move(BranchStock $stock, string $kind, int $amount, string $note, string $actor, ?string $orderId = null): void
    {
        $stock->update(['count' => $stock->count + $amount]);
        DB::table('stock_moves')->insert(['stock_id' => $stock->id, 'kind' => $kind, 'amount' => $amount, 'note' => mb_substr($note, 0, 160), 'order_id' => $orderId, 'actor' => $actor, 'created_at' => now()]);
    }

    private function locked(BranchStock $stock): BranchStock
    {
        return BranchStock::query()->with(['branch', 'product'])->lockForUpdate()->findOrFail($stock->id);
    }

    /** The store says "in stock" only while something is there. */
    private function tell(Product $product): void
    {
        $today = Country::of($product->vendor->country)->today()->toDateString();
        $there = BranchStock::query()->where('product_id', $product->id)->where('count', '>', 0)->whereHas('branch', fn ($q) => $q->where('open', true))->get()->contains(fn (BranchStock $s): bool => $s->isGoodOn($today));
        $product->update(['stock' => $there ? 'here' : 'order']);
    }

    private function mustBeOwn(Branch $branch, Product $product): void
    {
        $branch->vendor_id === $product->vendor_id || abort(404);
    }
}
