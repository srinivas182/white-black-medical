<?php

declare(strict_types=1);

namespace App\Diary;

use App\Patients\Patient;
use App\Prices\Service;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody who wants an earlier time.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $service_id
 * @property ?string $staff_member_id
 * @property string $until
 * @property string $part any, morning or afternoon
 * @property ?Carbon $offered_at
 * @property Patient $patient
 * @property Service $service
 */
final class Waiting extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'waiting_list';

    protected $fillable = ['patient_id', 'service_id', 'staff_member_id', 'until', 'part', 'offered_at'];

    protected $attributes = ['staff_member_id' => null, 'offered_at' => null];

    protected function casts(): array
    {
        return ['until' => 'string', 'offered_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
