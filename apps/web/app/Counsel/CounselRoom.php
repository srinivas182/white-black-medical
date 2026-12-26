<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One patient and one counsellor. The care team may know that it exists, not what is said.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $counsellor_id
 * @property string $state on or ended
 * @property array{by: string, because: string} $agreed
 * @property ?string $contact_on
 * @property ?string $safety_id The plan that counts now
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property Patient $patient
 * @property StaffMember $counsellor
 */
final class CounselRoom extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'counsellor_id', 'state', 'agreed', 'contact_on', 'safety_id', 'ended_at', 'key'];

    protected function casts(): array
    {
        return ['agreed' => LockedByCentre::class, 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function counsellor(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'counsellor_id');
    }
}
