<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something to do for one patient, with a person and a day.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $title
 * @property string $for_id
 * @property string $due_on
 * @property string $source
 * @property ?string $work_id
 * @property ?string $letter_id
 * @property ?string $test_id
 * @property string $made_by
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?string $ended
 * @property Carbon $created_at
 * @property Patient $patient
 */
final class FollowUp extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'title', 'for_id', 'due_on', 'source', 'work_id', 'letter_id', 'test_id', 'made_by', 'done_at', 'done_by', 'ended', 'key'];

    protected function casts(): array
    {
        return ['title' => LockedByCentre::class, 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
