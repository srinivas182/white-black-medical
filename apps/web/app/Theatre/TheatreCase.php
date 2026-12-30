<?php

declare(strict_types=1);

namespace App\Theatre;

use App\FirstHour\Arrival;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One operation, from the yes to the signed note.
 *
 * @property string $id
 * @property string $key
 * @property ?string $patient_id
 * @property ?string $arrival_id
 * @property ?string $operation_id
 * @property int $version
 * @property string $what
 * @property 'left'|'right'|'both'|'none' $side
 * @property ?string $urgent
 * @property string $day
 * @property ?Carbon $at
 * @property string $surgeon_id
 * @property string $made_by
 * @property ?Carbon $closed_at
 * @property ?Carbon $off_at
 * @property ?string $off_words
 * @property Carbon $created_at
 * @property ?Patient $patient
 * @property ?Arrival $arrival
 */
final class TheatreCase extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'theatre_cases';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'patient_id', 'arrival_id', 'operation_id', 'version', 'what', 'side', 'urgent', 'day', 'at', 'surgeon_id', 'made_by', 'closed_at', 'off_by', 'off_at', 'off_words'];

    protected $attributes = ['patient_id' => null, 'arrival_id' => null, 'operation_id' => null, 'version' => 1, 'urgent' => null, 'at' => null, 'closed_at' => null, 'off_by' => null, 'off_at' => null, 'off_words' => null];

    protected function casts(): array
    {
        return ['version' => 'integer', 'what' => LockedByCentre::class, 'urgent' => LockedByCentre::class, 'off_words' => LockedByCentre::class, 'day' => 'string', 'at' => 'datetime', 'closed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withoutGlobalScope('real');
    }

    /** @return BelongsTo<Arrival, $this> */
    public function arrival(): BelongsTo
    {
        return $this->belongsTo(Arrival::class);
    }

    /** Whose file it is. Somebody without a name can get one later. */
    public function file(): ?Patient
    {
        return $this->patient ?? ($this->arrival?->patient_id === null ? null : Patient::query()->withoutGlobalScope('real')->find($this->arrival->patient_id));
    }

    public function name(): string
    {
        return $this->file()?->name() ?? $this->arrival?->name() ?? 'Unknown person';
    }
}
