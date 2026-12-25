<?php

declare(strict_types=1);

namespace App\Talks;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Who was asked.
 *
 * @property string $id
 * @property string $talk_id
 * @property ?string $staff_member_id
 * @property ?array{name: string, field: string, number: string, phone: string, known: string} $details
 * @property string $state asked, advised, declined or stopped
 * @property ?Carbon $opened_at
 * @property ?Carbon $open_until
 * @property Carbon $created_at
 * @property Talk $talk
 * @property ?StaffMember $person
 */
final class TalkGuest extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['talk_id', 'staff_member_id', 'details', 'state', 'opened_at', 'open_until'];

    protected $attributes = ['staff_member_id' => null, 'details' => null, 'state' => 'asked', 'opened_at' => null, 'open_until' => null];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'opened_at' => 'datetime', 'open_until' => 'datetime'];
    }

    /** @return BelongsTo<Talk, $this> */
    public function talk(): BelongsTo
    {
        return $this->belongsTo(Talk::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function name(): string
    {
        return $this->details['name'] ?? $this->person->name ?? '';
    }

    /** A doctor elsewhere: only while it is open, and only for some days. */
    public function mayLook(): bool
    {
        return $this->details !== null && $this->state !== 'stopped' && $this->state !== 'declined' && $this->talk->ended_at === null && $this->open_until?->isFuture() === true;
    }
}
