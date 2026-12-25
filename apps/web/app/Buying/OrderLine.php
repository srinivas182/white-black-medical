<?php

declare(strict_types=1);

namespace App\Buying;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A product as it was on the day of the order.
 *
 * @property string $id
 * @property string $order_id
 * @property string $product_id
 * @property string $name
 * @property string $unit
 * @property string $code
 * @property int $price_cents
 * @property int $amount
 * @property bool $sterile
 * @property int $warranty Months
 * @property ?string $batch
 */
final class OrderLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['order_id', 'product_id', 'name', 'unit', 'code', 'price_cents', 'amount', 'sterile', 'warranty', 'batch'];

    protected $attributes = ['batch' => null];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'amount' => 'integer', 'sterile' => 'boolean', 'warranty' => 'integer'];
    }
}
