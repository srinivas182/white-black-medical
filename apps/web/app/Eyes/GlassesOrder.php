<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Glasses that somebody makes for a patient.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $script_id
 * @property array{frame: string, from: string, words: string} $about
 * @property string $state ordered, here, ready, collected or cancelled
 * @property string $ordered_on
 * @property string $due_on
 * @property ?string $collected_on
 * @property GlassesScript $script
 * @property Patient $patient
 */
final class GlassesOrder extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'script_id', 'about', 'state', 'ordered_on', 'due_on', 'collected_on', 'made_by', 'key'];

    protected $attributes = ['state' => 'ordered', 'collected_on' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class];
    }

    /** @return BelongsTo<GlassesScript, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(GlassesScript::class, 'script_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
