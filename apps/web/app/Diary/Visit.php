<?php

declare(strict_types=1);

namespace App\Diary;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Prices\Service;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $patient_id
 * @property string $staff_member_id
 * @property string $service_id
 * @property ?string $room_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property VisitState $state
 * @property ?string $reason
 * @property ?string $cancelled_because
 * @property ?Carbon $arrived_at
 * @property ?Carbon $inside_at
 * @property ?Carbon $done_at
 * @property ?Carbon $reminded_at
 * @property ?string $bill_id
 * @property bool $walk_in Came without an appointment
 * @property ?string $link_id Booked by the patient, through this link
 * @property Patient $patient
 * @property StaffMember $person
 * @property Service $service
 * @property ?Room $room
 */
final class Visit extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'staff_member_id', 'service_id', 'room_id', 'starts_at', 'ends_at', 'state', 'reason', 'cancelled_because', 'arrived_at', 'inside_at', 'done_at', 'reminded_at', 'bill_id', 'key', 'booked_by', 'link_id', 'at_once', 'walk_in'];

    protected $attributes = ['state' => 'booked', 'reason' => null, 'room_id' => null, 'cancelled_because' => null, 'arrived_at' => null, 'inside_at' => null, 'done_at' => null, 'reminded_at' => null, 'bill_id' => null, 'link_id' => null, 'walk_in' => false];

    protected function casts(): array
    {
        return [
            'walk_in' => 'boolean', 'state' => VisitState::class, 'reason' => LockedByCentre::class, 'cancelled_because' => LockedByCentre::class,
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'arrived_at' => 'datetime', 'inside_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
