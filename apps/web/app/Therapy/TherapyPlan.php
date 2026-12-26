<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A goal of a patient, and the way there.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $state on or ended
 * @property array{kind: string, problem: string, goal: string, measure: string, unit: string, start: float, target: float} $about
 * @property array{by: string, because: string} $agreed
 * @property int $sessions
 * @property int $stop_at
 * @property bool $in_app
 * @property ?array{day: string, pain: int, exercise: string} $alert
 * @property ?Carbon $alert_at
 * @property ?string $ended
 * @property string $made_by
 * @property Carbon $created_at
 * @property Patient $patient
 */
final class TherapyPlan extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'state', 'about', 'agreed', 'sessions', 'stop_at', 'in_app', 'alert', 'alert_at', 'ended', 'ended_at', 'made_by', 'key'];

    protected $attributes = ['state' => 'on', 'alert' => null, 'alert_at' => null, 'ended' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'agreed' => LockedByCentre::class, 'alert' => LockedByCentre::class, 'ended' => LockedByCentre::class, 'in_app' => 'boolean', 'alert_at' => 'datetime', 'ended_at' => 'datetime', 'sessions' => 'integer', 'stop_at' => 'integer'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return HasMany<TherapyExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(TherapyExercise::class, 'plan_id')->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<TherapySession, $this> */
    public function sessionsHeld(): HasMany
    {
        return $this->hasMany(TherapySession::class, 'plan_id')->orderBy('day')->orderBy('created_at');
    }

    /** @return HasMany<TherapyTick, $this> */
    public function ticks(): HasMany
    {
        return $this->hasMany(TherapyTick::class, 'plan_id')->orderBy('at')->orderBy('created_at');
    }
}
