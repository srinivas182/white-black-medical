<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One medicine of a stay. A change is a new line, and the old one stops.
 *
 * @phpstan-import-type Details from MedicineOrder
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $order_id
 * @property ?string $replaces_id
 * @property Details $details
 * @property string $from_day
 * @property ?string $until_day
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $stopped_words
 * @property Carbon $created_at
 */
final class StayMedicine extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'order_id', 'replaces_id', 'details', 'from_day', 'until_day', 'stopped_at', 'stopped_by', 'stopped_words'];

    protected $attributes = ['replaces_id' => null, 'until_day' => null, 'stopped_at' => null, 'stopped_by' => null, 'stopped_words' => null];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'stopped_words' => LockedByCentre::class, 'stopped_at' => 'datetime'];
    }
}
