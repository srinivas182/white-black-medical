<?php

declare(strict_types=1);

namespace App\Eyes;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A signed prescription for glasses. Exactly the text in it was signed.
 *
 * @property string $id
 * @property string $patient_id
 * @property int $number
 * @property string $test_id
 * @property string $document
 * @property string $signed paper, service or practice
 * @property string $day
 * @property string $ends_on
 * @property string $signed_by
 * @property bool $in_app
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_because
 * @property Patient $patient
 */
final class GlassesScript extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'number', 'test_id', 'document', 'signed', 'seal', 'day', 'ends_on', 'signed_by', 'in_app', 'stopped_at', 'stopped_by', 'stopped_because', 'key'];

    protected $attributes = ['seal' => null, 'stopped_at' => null, 'stopped_by' => null, 'stopped_because' => null];

    protected function casts(): array
    {
        return ['document' => LockedByCentre::class, 'seal' => LockedByCentre::class, 'stopped_because' => LockedByCentre::class, 'in_app' => 'boolean', 'stopped_at' => 'datetime', 'number' => 'integer'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function state(string $today): string
    {
        return $this->stopped_at !== null ? 'stopped' : ($this->ends_on < $today ? 'over' : 'good');
    }
}
