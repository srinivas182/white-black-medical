<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A patient who got a batch that was pulled back.
 *
 * @property string $id
 * @property string $pull_id
 * @property string $patient_id
 * @property int $amount
 * @property string $day
 * @property bool $sure
 * @property string $state found, sent or call
 * @property ?Carbon $told_at
 * @property ?Carbon $reached_at
 * @property ?string $reached_by
 * @property ?string $note
 * @property Patient $patient
 * @property ?StaffMember $caller
 */
final class ShelfPullPerson extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_pull_people';

    protected $fillable = ['pull_id', 'patient_id', 'amount', 'day', 'sure', 'state', 'told_at', 'reached_at', 'reached_by', 'note'];

    protected $attributes = ['sure' => true, 'state' => 'found', 'told_at' => null, 'reached_at' => null, 'reached_by' => null, 'note' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'sure' => 'boolean', 'told_at' => 'datetime', 'reached_at' => 'datetime', 'note' => LockedByCentre::class];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id')->withoutGlobalScope('real');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'reached_by');
    }
}
