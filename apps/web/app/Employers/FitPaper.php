<?php

declare(strict_types=1);

namespace App\Employers;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $number
 * @property string $key
 * @property string $employer_id
 * @property string $worker_id
 * @property string $patient_id
 * @property ?string $seat_id
 * @property string $kind fit, limits or unfit
 * @property ?string $limits
 * @property ?string $until
 * @property array{worker: string, job: string, employer: string, doctor: string, registration: string, centre: string, address: ?string} $details
 * @property string $doctor_id
 * @property ?string $replaces_id
 * @property Carbon $created_at
 */
final class FitPaper extends Model
{
    use BelongsToCentre, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'fit_papers';

    protected $fillable = ['number', 'key', 'employer_id', 'worker_id', 'patient_id', 'seat_id', 'kind', 'limits', 'until', 'details', 'doctor_id', 'replaces_id'];

    protected $attributes = ['seat_id' => null, 'limits' => null, 'until' => null, 'replaces_id' => null];

    protected function casts(): array
    {
        return ['limits' => LockedByCentre::class, 'details' => LockedByCentre::class, 'number' => 'integer'];
    }
}
