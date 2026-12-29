<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something the patient needs. It is not the bell.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $kind
 * @property ?string $words
 * @property string $by
 * @property ?string $coming_by
 * @property ?Carbon $coming_at
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property Carbon $created_at
 */
final class PatientNeed extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'kind', 'words', 'by', 'coming_by', 'coming_at', 'done_by', 'done_at'];

    protected $attributes = ['words' => null, 'coming_by' => null, 'coming_at' => null, 'done_by' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'by' => LockedByCentre::class, 'coming_at' => 'datetime', 'done_at' => 'datetime'];
    }
}
