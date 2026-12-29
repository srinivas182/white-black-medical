<?php

declare(strict_types=1);

namespace App\Wards;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $patient_id
 * @property string $day
 * @property ?string $time HH:MM:SS
 * @property ?int $nights
 * @property ?string $ward_id
 * @property ?string $doctor_id
 * @property string $why
 * @property string $state planned, here or off
 * @property ?string $off_words
 * @property ?string $stay_id
 * @property string $made_by
 * @property ?Carbon $told_at
 * @property ?Carbon $reminded_at
 * @property Carbon $created_at
 * @property list<string> $wishes Ids of BedMark
 * @property Patient $patient
 */
final class StayPlan extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'day', 'time', 'nights', 'ward_id', 'doctor_id', 'why', 'state', 'off_words', 'stay_id', 'made_by', 'ended_by', 'ended_at', 'told_at', 'reminded_at', 'key', 'wishes'];

    protected $attributes = ['wishes' => '[]', 'time' => null, 'nights' => null, 'ward_id' => null, 'doctor_id' => null, 'state' => 'planned', 'off_words' => null, 'stay_id' => null, 'told_at' => null, 'reminded_at' => null];

    protected function casts(): array
    {
        return ['day' => 'string', 'wishes' => 'array', 'nights' => 'integer', 'why' => LockedByCentre::class, 'off_words' => LockedByCentre::class, 'ended_at' => 'datetime', 'told_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }
}
