<?php

declare(strict_types=1);

namespace App\Patients;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody told us that this person has died. A mistake is taken back, never deleted.
 *
 * @property string $id
 * @property string $patient_id
 * @property array{day: ?string, told: string} $body
 * @property string $staff_id
 * @property ?Carbon $off_at
 * @property ?string $off_why
 * @property Carbon $created_at
 */
final class PatientDeath extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['patient_id', 'body', 'staff_id', 'off_by', 'off_at', 'off_why'];

    protected $attributes = ['off_by' => null, 'off_at' => null, 'off_why' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'off_why' => LockedByCentre::class, 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
