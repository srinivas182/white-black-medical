<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Patients\Patient;
use App\Scripts\Prescription;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A patient asks for a new prescription of the same medicine. Yes is only possible with a signature.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $prescription_id
 * @property list<int> $lines
 * @property ?string $words
 * @property string $state open, yes, no, come or off
 * @property ?string $answer
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property ?string $new_id
 * @property Carbon $due_at
 * @property Carbon $created_at
 * @property Patient $patient
 * @property Prescription $script
 */
final class RepeatAsk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'prescription_id', 'lines', 'words', 'state', 'answer', 'answered_by', 'answered_at', 'new_id', 'due_at', 'key'];

    protected $attributes = ['state' => 'open', 'words' => null, 'answer' => null, 'answered_by' => null, 'answered_at' => null, 'new_id' => null];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'words' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'answered_at' => 'datetime', 'due_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<Prescription, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id');
    }

    public function inTime(): ?bool
    {
        return $this->answered_at?->lte($this->due_at);
    }
}
