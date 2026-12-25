<?php

declare(strict_types=1);

namespace App\Quotes;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One product of a price. Lines are only added: each version has its own.
 *
 * @property string $id
 * @property string $quote_id
 * @property int $version
 * @property string $product_id
 * @property string $name
 * @property string $unit
 * @property int $amount
 * @property int $price_cents
 * @property int $store_cents
 */
final class QuoteLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['quote_id', 'version', 'product_id', 'name', 'unit', 'amount', 'price_cents', 'store_cents'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'amount' => 'integer', 'price_cents' => 'integer', 'store_cents' => 'integer'];
    }
}
