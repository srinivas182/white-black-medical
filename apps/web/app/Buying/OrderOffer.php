<?php

declare(strict_types=1);

namespace App\Buying;

use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Another vendor for a late order, found by HQ. The centre decides.
 *
 * @property string $id
 * @property string $order_id
 * @property string $vendor_id
 * @property list<array{for: string, product: string, amount: int, price: int}> $lines
 * @property string $why
 * @property string $stage open, taken, no or ended
 * @property ?string $answer
 * @property Carbon $ends_at
 * @property Carbon $created_at
 * @property-read Order $order
 * @property-read Vendor $vendor
 */
final class OrderOffer extends Model
{
    use HasUuids;

    protected $fillable = ['order_id', 'vendor_id', 'lines', 'why', 'stage', 'answer', 'ends_at'];

    protected $attributes = ['stage' => 'open', 'answer' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function isOpen(): bool
    {
        return $this->stage === 'open' && $this->ends_at->isFuture();
    }

    /** The vendor answered after all, or the order ended. */
    public static function endFor(string $orderId): void
    {
        self::query()->where(['order_id' => $orderId, 'stage' => 'open'])->update(['stage' => 'ended']);
    }
}
