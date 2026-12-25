<?php

declare(strict_types=1);

namespace App\Buying;

use App\Shop\BranchStock;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Boxes from one shelf that belong to one line of an order. Zero: put back.
 *
 * @property string $id
 * @property string $order_id
 * @property string $order_line_id
 * @property string $stock_id
 * @property int $amount
 * @property-read BranchStock $stock
 */
final class OrderPick extends Model
{
    use HasUuids;

    protected $fillable = ['order_id', 'order_line_id', 'stock_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<BranchStock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(BranchStock::class, 'stock_id');
    }
}
