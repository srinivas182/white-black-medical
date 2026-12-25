<?php

declare(strict_types=1);

namespace App\Shop;

use App\Safety\NoticeDesk;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many of one batch lie in one branch.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $product_id
 * @property string $batch Empty: goods without a batch number
 * @property string $batch_plain
 * @property ?string $ends_on
 * @property int $count
 * @property-read Product $product
 * @property-read Branch $branch
 */
final class BranchStock extends Model
{
    use HasUuids;

    protected $table = 'branch_stock';

    protected $fillable = ['branch_id', 'product_id', 'batch', 'batch_plain', 'ends_on', 'count'];

    protected $attributes = ['batch' => '', 'batch_plain' => '', 'ends_on' => null, 'count' => 0];

    protected function casts(): array
    {
        return ['count' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** May somebody still get it? Not when it ends before this day, and not when it was called back. */
    public function isGoodOn(string $day): bool
    {
        return ($this->ends_on === null || $this->ends_on >= $day) && ! NoticeDesk::calledBack($this->product_id, $this->batch ?: null);
    }
}
