<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Taken out of a cupboard for one patient. It is not the record of giving a medicine.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $stay_id
 * @property string $patient_id
 * @property string $item_id
 * @property string $stock_id
 * @property int $move_id
 * @property int $amount
 * @property string $day
 * @property ?Carbon $undone_at
 * @property ?string $undone_by
 * @property ?string $undone_words
 * @property Carbon $created_at
 */
final class StockUse extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_stock_uses';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'stay_id', 'patient_id', 'item_id', 'stock_id', 'move_id', 'amount', 'day', 'undone_at', 'undone_by', 'undone_words'];

    protected $attributes = ['undone_at' => null, 'undone_by' => null, 'undone_words' => null];

    protected function casts(): array
    {
        return ['move_id' => 'integer', 'amount' => 'integer', 'day' => 'string', 'undone_at' => 'datetime', 'undone_words' => LockedByCentre::class];
    }
}
