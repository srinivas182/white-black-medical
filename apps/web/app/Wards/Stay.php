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
 * @property int $number
 * @property string $patient_id
 * @property ?string $visit_id
 * @property string $state asked, in, gone or no
 * @property ?string $ward_id
 * @property string $why
 * @property string $asked_by
 * @property Carbon $asked_at
 * @property ?string $in_by
 * @property ?Carbon $in_at
 * @property ?string $ready_by
 * @property ?Carbon $ready_at
 * @property ?string $way
 * @property ?string $end_words
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 * @property list<string> $wishes Ids of BedMark
 * @property ?string $likely_on
 * @property Patient $patient
 */
final class Stay extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['number', 'patient_id', 'visit_id', 'state', 'ward_id', 'why', 'asked_by', 'asked_at', 'in_by', 'in_at', 'ready_by', 'ready_at', 'way', 'end_words', 'ended_by', 'ended_at', 'key', 'wishes', 'likely_on'];

    protected $attributes = ['wishes' => '[]', 'likely_on' => null, 'state' => 'asked', 'visit_id' => null, 'ward_id' => null, 'in_by' => null, 'in_at' => null, 'ready_by' => null, 'ready_at' => null, 'way' => null, 'end_words' => null, 'ended_by' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'wishes' => 'array', 'likely_on' => 'string', 'why' => LockedByCentre::class, 'end_words' => LockedByCentre::class, 'asked_at' => 'datetime', 'in_at' => 'datetime', 'ready_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
