<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One patient in one care programme.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $kind
 * @property string $base The day from which it counts
 * @property array{by: string, because: string} $agreed
 * @property string $version
 * @property bool $remind
 * @property bool $in_app
 * @property bool $ready
 * @property string $state on or ended
 * @property ?array{why: string, words: string} $ended
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property Patient $patient
 */
final class CarePlan extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'kind', 'base', 'agreed', 'version', 'remind', 'in_app', 'ready', 'state', 'ended', 'ended_at', 'started_by'];

    protected $attributes = ['state' => 'on', 'ended' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return [
            'kind' => LockedByCentre::class, 'base' => LockedByCentre::class, 'agreed' => LockedByCentre::class, 'ended' => LockedByCentre::class,
            'remind' => 'boolean', 'in_app' => 'boolean', 'ready' => 'boolean', 'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return HasMany<PlanStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(PlanStep::class, 'plan_id')->orderBy('due_on')->orderBy('position');
    }

    /** @return HasMany<PlanLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PlanLine::class, 'plan_id')->orderByDesc('id');
    }
}
