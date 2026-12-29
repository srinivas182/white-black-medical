<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a doctor ordered on the ward in one go. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property ?string $set_id
 * @property ?string $lab_order_id
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardOrder extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['id', 'stay_id', 'patient_id', 'set_id', 'lab_order_id', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
