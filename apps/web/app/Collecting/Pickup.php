<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody goes to a patient and takes the samples there.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $staff_member_id
 * @property string $day
 * @property string $from
 * @property string $until
 * @property string $state plan, way, door, done, away, no, cannot or off
 * @property array{address: string, careful: string} $about
 * @property ?string $why
 * @property ?string $wish
 * @property ?Carbon $way_at
 * @property ?Carbon $door_at
 * @property ?Carbon $ended_at
 * @property ?bool $in_time
 * @property int $tubes
 * @property string $made_by
 * @property Patient $patient
 */
final class Pickup extends Model
{
    use BelongsToCentre, HasUuids;

    public const array OPEN = ['plan', 'way', 'door'];

    protected $table = 'lab_pickups';

    protected $fillable = ['patient_id', 'staff_member_id', 'day', 'from', 'until', 'state', 'about', 'why', 'wish', 'way_at', 'door_at', 'ended_at', 'in_time', 'tubes', 'made_by', 'key'];

    protected $attributes = ['state' => 'plan', 'tubes' => 0];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'why' => LockedByCentre::class, 'wish' => LockedByCentre::class, 'in_time' => 'boolean', 'tubes' => 'integer', 'way_at' => 'datetime', 'door_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
