<?php

declare(strict_types=1);

namespace App\Finance;

use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\Centre;
use Illuminate\Support\Collection;

/** Orders of the store in the costs of the centre. The centre pays the vendor itself, and the vendor gives money back itself. */
final readonly class StoreMoney
{
    /** The vendor said yes, so it counts. */
    public const array AGREED = ['agreed', 'settled', 'closed'];

    /** The vendor says that the money went back. */
    public const array BACK = ['settled', 'closed'];

    /**
     * What came back, or came off, after the order stood in the costs. Without it the costs are too high.
     *
     * @return Collection<int, OrderReturn>
     */
    public function back(Centre $centre): Collection
    {
        $costs = CentreCost::query()->whereNull('ended')->whereNotNull('order_id')->get(['id', 'order_id', 'less'])->keyBy('order_id');
        $known = CentreCost::query()->whereNotNull('return_id')->pluck('return_id')->all();

        if ($costs->isEmpty()) {
            return collect();
        }

        return OrderReturn::query()->with(['order.vendor'])->whereHas('order', fn ($q) => $q->where('for_centre_id', $centre->id))->whereIn('order_id', $costs->keys())->whereNotIn('id', $known)
            ->where('wants', 'money')->whereIn('stage', self::AGREED)->oldest()->orderBy('id')->get()->toBase()
            ->filter(fn (OrderReturn $r): bool => ($r->off || in_array($r->stage, self::BACK, true)) && ! in_array($r->id, $costs->get($r->order_id)->less ?? [], true))->values();
    }

    /** The VAT in a part of an order. A mix of rates is shared out evenly: the credit note of the vendor counts. */
    public static function vatOf(Order $order, int $cents): int
    {
        return $order->total_cents === 0 ? 0 : (int) round(($order->vat_cents ?? 0) * $cents / $order->total_cents);
    }
}
