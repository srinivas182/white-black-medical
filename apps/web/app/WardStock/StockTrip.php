<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * On the way between the shelf and a ward. One person gives it, another one receives it.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $item_id
 * @property string $from_id
 * @property string $to_id
 * @property string $way_stock_id
 * @property bool $back
 * @property int $amount
 * @property ?int $received
 * @property ?string $received_by
 * @property ?Carbon $received_at
 * @property ?string $received_words
 * @property ?string $settled_as
 * @property ?string $settled_by
 * @property ?Carbon $settled_at
 * @property ?string $settled_words
 * @property Carbon $created_at
 */
final class StockTrip extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_stock_trips';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'item_id', 'from_id', 'to_id', 'way_stock_id', 'back', 'amount', 'received', 'received_by', 'received_at', 'received_words', 'settled_as', 'settled_by', 'settled_at', 'settled_words'];

    protected $attributes = ['received' => null, 'received_by' => null, 'received_at' => null, 'received_words' => null, 'settled_as' => null, 'settled_by' => null, 'settled_at' => null, 'settled_words' => null];

    protected function casts(): array
    {
        return ['back' => 'boolean', 'amount' => 'integer', 'received' => 'integer', 'received_at' => 'datetime', 'settled_at' => 'datetime', 'received_words' => LockedByCentre::class, 'settled_words' => LockedByCentre::class];
    }
}
