<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The list that a patient reads, as somebody released it.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $kind
 * @property list<array{state: string, name: string, how: string, for: string}> $lines
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property Carbon $created_at
 */
final class MedicineList extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'kind', 'lines', 'off_at', 'off_by'];

    protected $attributes = ['off_at' => null, 'off_by' => null];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'off_at' => 'datetime'];
    }
}
