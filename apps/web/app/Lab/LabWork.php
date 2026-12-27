<?php

declare(strict_types=1);

namespace App\Lab;

use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One test of one tube, from the moment it arrives until the patient has heard the result.
 *
 * @property string $id
 * @property string $sample_id
 * @property string $patient_id
 * @property string $test_id
 * @property string $test
 * @property ?string $machine_id
 * @property string $ordered_by
 * @property bool $urgent
 * @property bool $careful
 * @property bool $outside Another laboratory did it
 * @property string $state todo, typed, out or off
 * @property Carbon $came_at
 * @property ?Carbon $due_at
 * @property int $version
 * @property ?string $result_id
 * @property ?string $typed_by
 * @property ?Carbon $typed_at
 * @property ?string $released_id
 * @property ?Carbon $released_at
 * @property ?Carbon $first_out_at
 * @property string $flag
 * @property string $call open, done or empty
 * @property ?Carbon $called_at
 * @property bool $doubt
 * @property ?string $seen_by
 * @property ?Carbon $seen_at
 * @property ?string $shown_id
 * @property ?string $shown_by
 * @property ?Carbon $shown_at
 * @property ?Carbon $told_at
 * @property ?string $holder_id Who has it now, while it cannot wait
 * @property ?Carbon $holder_at
 * @property ?string $advice
 * @property string $sign open, done or empty: see LabSigning
 * @property ?Carbon $raised_at Nobody confirmed it in time
 * @property LabSample $sample
 * @property Patient $patient
 */
final class LabWork extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_works';

    protected $fillable = ['sample_id', 'patient_id', 'test_id', 'test', 'machine_id', 'ordered_by', 'urgent', 'careful', 'outside', 'state', 'came_at', 'due_at', 'version', 'result_id', 'typed_by', 'typed_at', 'released_id', 'released_at', 'first_out_at', 'flag', 'call', 'called_at', 'doubt', 'seen_by', 'seen_at', 'shown_id', 'shown_by', 'shown_at', 'told_at', 'advice', 'sign', 'raised_at', 'holder_id', 'holder_at'];

    protected $attributes = ['state' => 'todo', 'version' => 0, 'flag' => '', 'call' => '', 'doubt' => false, 'sign' => '', 'outside' => false];

    protected function casts(): array
    {
        return ['test' => LockedByCentre::class, 'advice' => LockedByCentre::class, 'urgent' => 'boolean', 'careful' => 'boolean', 'outside' => 'boolean', 'doubt' => 'boolean', 'version' => 'integer', 'came_at' => 'datetime', 'due_at' => 'datetime', 'typed_at' => 'datetime', 'released_at' => 'datetime', 'first_out_at' => 'datetime', 'called_at' => 'datetime', 'seen_at' => 'datetime', 'shown_at' => 'datetime', 'raised_at' => 'datetime', 'told_at' => 'datetime', 'holder_at' => 'datetime'];
    }

    /** @return BelongsTo<LabSample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(LabSample::class, 'sample_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
