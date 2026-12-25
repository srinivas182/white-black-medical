<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\News;
use App\Buying\Order;
use App\Buying\OrderLine;
use App\Buying\OrderReturn;
use App\Buying\OrderRules;
use App\Buying\OrderTalk;
use App\Country\Country;
use App\Refusal;
use App\Shop\Product;

/** The goods are there, and the centre or its code says so. What was missing comes again, and machines wait for a technician. */
final readonly class AfterArrival
{
    public function __construct(private OrderRules $rules, private OrderTalk $talk) {}

    public function run(Order $order): void
    {
        $delivery = Delivery::query()->with('items.line')->where('order_id', $order->id)->first();
        $delivery?->proof === 'wait' && $delivery->update(['proof' => 'centre', 'problem' => null]);
        $delivery === null || $this->comeAgain($order, $delivery);
        $this->machines($order, $delivery);
    }

    /** Somebody of the office sends it another way, for example with a courier. */
    public static function byHand(Order $order): void
    {
        $delivery = Delivery::query()->with('driver')->where('order_id', $order->id)->lockForUpdate()->first();

        if ($delivery?->stage === 'loaded') {
            throw new Refusal("It is in the van of {$delivery->driver?->name} already.");
        }

        $delivery?->delete();
    }

    /** Written down at the door, so nobody of the centre has to type it again. */
    private function comeAgain(Order $order, Delivery $delivery): void
    {
        foreach (['missing', 'broken'] as $fault) {
            $items = $delivery->items->where('fault', $fault);

            if ($items->isEmpty()) {
                continue;
            }

            $lines = $items->groupBy('order_line_id')->map(fn ($of, string $id): array => ['line' => $id, 'name' => (string) $of->first()?->line->name, 'amount' => (int) $of->sum(fn (DeliveryItem $i): int => $i->amount - (int) $i->given)])->values()->all();
            OrderReturn::create([
                'order_id' => $order->id, 'reason' => $fault, 'words' => 'Written down at the door by the driver.', 'wants' => 'new', 'lines' => $lines, 'due_at' => $this->rules->workdayEnd($this->rules->number('refereeAfter'), Country::of($order->vendor->country)),
                'amount_cents' => (int) $items->sum(fn (DeliveryItem $i): int => ($i->amount - (int) $i->given) * $i->line->price_cents),
            ]);
            $what = implode(', ', array_map(fn (array $l): string => "{$l['amount']} × {$l['name']}", $lines));
            $this->talk->step($order, 'Black and White Medicals', 'return_asked', "wrote down at the door, {$fault}: {$what}");
        }

        $delivery->items->contains(fn (DeliveryItem $i): bool => $i->fault !== null) && $this->talk->newsToVendor($order, News::SomethingComesBack);
    }

    private function machines(Order $order, ?Delivery $delivery): void
    {
        if ($order->branch_id === null || SetupJob::query()->where('order_id', $order->id)->exists()) {
            return;
        }

        $products = Product::query()->whereKey($order->lines->pluck('product_id'))->get()->keyBy('id');

        foreach ($order->lines as $line) {
            $facts = $products[$line->product_id]->shown ?? [];

            if (! ($facts['setup'] ?? false)) {
                continue;
            }

            $items = $delivery?->items->where('order_line_id', $line->id);
            $serials = $items?->flatMap(fn (DeliveryItem $i): array => array_slice($i->serials, 0, $i->given ?? $i->amount))->values()->all() ?? [];
            $given = $items === null || $items->isEmpty() ? $line->amount : (int) $items->sum(fn (DeliveryItem $i): int => $i->given ?? $i->amount);

            foreach (range(1, $given) as $n) {
                $given > 0 && $this->job($order, $line, (bool) $facts['radiation'], $serials[$n - 1] ?? null);
            }
        }
    }

    private function job(Order $order, OrderLine $line, bool $radiation, ?string $serial): void
    {
        SetupJob::create(['order_id' => $order->id, 'order_line_id' => $line->id, 'vendor_id' => $order->vendor_id, 'branch_id' => (string) $order->branch_id, 'product' => mb_substr($line->name, 0, 160), 'radiation' => $radiation, 'sent_serial' => $serial]);
    }
}
