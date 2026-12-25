<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many of one batch lie at one place.
 *
 * @property string $id
 * @property string $item_id
 * @property string $place_id
 * @property string $batch Empty: without a batch number
 * @property string $batch_plain
 * @property ?string $ends_on
 * @property int $count
 * @property ShelfItem $item
 * @property ShelfPlace $place
 */
final class ShelfStock extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_stock';

    protected $fillable = ['item_id', 'place_id', 'batch', 'batch_plain', 'ends_on', 'count'];

    protected $attributes = ['batch' => '', 'batch_plain' => '', 'ends_on' => null, 'count' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['count' => 'integer'];
    }

    /** @return BelongsTo<ShelfItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ShelfItem::class, 'item_id');
    }

    /** @return BelongsTo<ShelfPlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(ShelfPlace::class, 'place_id');
    }
}
