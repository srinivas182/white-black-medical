<?php

declare(strict_types=1);

namespace App\TheatreStock;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a vendor hears: these goods of yours were used. No patient, no operation and no surgeon.
 *
 * @property string $id
 * @property string $use_id
 * @property string $for_centre_id
 * @property string $centre_name
 * @property string $vendor_id
 * @property string $product_id
 * @property string $name
 * @property string $batch
 * @property string $serial
 * @property int $amount
 * @property string $day
 * @property bool $brought
 * @property ?Carbon $back_at
 * @property ?string $seen_by
 * @property ?Carbon $seen_at
 * @property ?string $answer
 * @property Carbon $created_at
 */
final class UsedGoods extends Model
{
    use HasUuids;

    protected $table = 'used_goods';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['use_id', 'for_centre_id', 'centre_name', 'vendor_id', 'product_id', 'name', 'batch', 'serial', 'amount', 'day', 'brought', 'back_at', 'seen_by', 'seen_at', 'answer'];

    protected $attributes = ['serial' => '', 'back_at' => null, 'seen_by' => null, 'seen_at' => null, 'answer' => null];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'day' => 'string', 'brought' => 'boolean', 'back_at' => 'datetime', 'seen_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
