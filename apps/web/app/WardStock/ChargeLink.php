<?php

declare(strict_types=1);

namespace App\WardStock;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Which price of the hospital belongs to something in the cupboards. The newest line counts.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $item_id
 * @property ?string $stay_item_id
 * @property Carbon $created_at
 */
final class ChargeLink extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ward_charge_links';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'item_id', 'stay_item_id'];

    protected $attributes = ['stay_item_id' => null];

    protected function casts(): array
    {
        return [];
    }
}
