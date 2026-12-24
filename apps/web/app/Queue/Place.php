<?php

declare(strict_types=1);

namespace App\Queue;

use App\Diary\Room;
use App\Diary\Visit;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A place in the queue of one day. Who waits and who is inside follows from the visit, so the two never disagree.
 *
 * @property string $id
 * @property string $visit_id
 * @property int $number
 * @property Carbon $due_at
 * @property Urgency $urgency
 * @property ?string $urgent_because
 * @property bool $anyone
 * @property ?string $room_id
 * @property ?Carbon $called_at
 * @property int $skipped
 * @property bool $by_patient
 * @property Visit $visit
 * @property ?Room $room
 */
final class Place extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'queue_places';

    protected $fillable = ['visit_id', 'day', 'number', 'due_at', 'urgency', 'urgent_because', 'anyone', 'room_id', 'called_at', 'skipped', 'by_patient'];

    protected $attributes = ['urgency' => 2, 'urgent_because' => null, 'anyone' => false, 'room_id' => null, 'called_at' => null, 'skipped' => 0, 'by_patient' => false];

    protected function casts(): array
    {
        return ['urgency' => Urgency::class, 'urgent_because' => LockedByCentre::class, 'anyone' => 'boolean', 'by_patient' => 'boolean', 'number' => 'integer', 'skipped' => 'integer', 'due_at' => 'datetime', 'called_at' => 'datetime'];
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
