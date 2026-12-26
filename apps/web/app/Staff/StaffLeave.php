<?php

declare(strict_types=1);

namespace App\Staff;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Days off. Why somebody is ill is never asked and never kept.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $kind
 * @property string $first_day
 * @property string $last_day
 * @property int $days
 * @property string $state asked, yes, no or back
 * @property ?string $words
 * @property ?string $answer
 * @property bool $proof
 * @property ?string $cover_id
 * @property ?string $days_away_id
 * @property string $asked_by
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property StaffMember $person
 */
final class StaffLeave extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'staff_leaves';

    protected $fillable = ['staff_member_id', 'kind', 'first_day', 'last_day', 'days', 'state', 'words', 'answer', 'proof', 'cover_id', 'days_away_id', 'asked_by', 'answered_by', 'answered_at', 'key'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'answer' => LockedByCentre::class, 'days' => 'integer', 'proof' => 'boolean', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }
}
