<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How many the hospital wants in a cupboard. The newest line counts, and the number is never ours.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $place_id
 * @property string $item_id
 * @property int $least
 * @property int $full
 * @property Carbon $created_at
 */
final class StockLevel extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_stock_levels';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'place_id', 'item_id', 'least', 'full'];

    protected function casts(): array
    {
        return ['least' => 'integer', 'full' => 'integer'];
    }
}
