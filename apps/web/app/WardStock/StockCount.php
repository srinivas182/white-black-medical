<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody counted a cupboard. The differences stand in the book of the shelf.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $place_id
 * @property int $lines
 * @property int $differences
 * @property Carbon $created_at
 */
final class StockCount extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_stock_counts';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'place_id', 'lines', 'differences'];

    protected function casts(): array
    {
        return ['lines' => 'integer', 'differences' => 'integer'];
    }
}
