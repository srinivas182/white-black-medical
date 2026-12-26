<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a dentist wants to do, in steps, with the price that the patient says yes or no to.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $state draft, offered, yes, no or ended
 * @property array{title: string, other: string, risks: string} $about
 * @property int $total_cents
 * @property ?string $until
 * @property ?string $offered_on
 * @property bool $in_app
 * @property ?array{by: string, who: string, way: string, because: string} $answer
 * @property ?Carbon $answered_at
 * @property string $made_by
 * @property Carbon $created_at
 * @property Patient $patient
 * @property Collection<int, DentalItem> $items
 */
final class DentalPlan extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'state', 'about', 'total_cents', 'until', 'offered_on', 'in_app', 'answer', 'answered_at', 'made_by', 'key'];

    protected $attributes = ['state' => 'draft', 'total_cents' => 0, 'until' => null, 'offered_on' => null, 'in_app' => false, 'answer' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'in_app' => 'boolean', 'answered_at' => 'datetime', 'total_cents' => 'integer'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return HasMany<DentalItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DentalItem::class, 'plan_id')->orderBy('step')->orderBy('position');
    }
}
