<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happens with one medicine, decided by a doctor. The newest line counts.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $phase
 * @property ?string $home_id
 * @property ?string $medicine_id
 * @property string $answer
 * @property ?string $words
 * @property string $doctor_id
 * @property Carbon $created_at
 */
final class MedicineAnswer extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'phase', 'home_id', 'medicine_id', 'answer', 'words', 'doctor_id'];

    protected $attributes = ['home_id' => null, 'medicine_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
