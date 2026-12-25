<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\OrderLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pieces of one batch in a delivery.
 *
 * @property string $id
 * @property string $delivery_id
 * @property string $order_line_id
 * @property ?string $stock_id Null: the vendor does not count this product
 * @property string $batch
 * @property ?string $ends_on
 * @property int $amount
 * @property int $found
 * @property bool $machine
 * @property list<string> $serials
 * @property ?int $given
 * @property ?string $fault missing or broken
 * @property-read OrderLine $line
 */
final class DeliveryItem extends Model
{
    use HasUuids;

    protected $fillable = ['delivery_id', 'order_line_id', 'stock_id', 'batch', 'ends_on', 'amount', 'found', 'machine', 'serials', 'given', 'fault'];

    protected $attributes = ['batch' => '', 'found' => 0, 'machine' => false, 'serials' => '[]'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'found' => 'integer', 'given' => 'integer', 'machine' => 'boolean', 'serials' => 'array'];
    }

    /** @return BelongsTo<OrderLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function isReady(): bool
    {
        return $this->found === $this->amount;
    }
}
