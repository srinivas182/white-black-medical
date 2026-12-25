<?php

declare(strict_types=1);

namespace App\Ways;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Somebody did a step, left it out, or took that back. The database lets us only add lines.
 *
 * @property string $id
 * @property string $visit_id
 * @property string $step
 * @property string $kind done, skipped or back
 * @property ?string $answer
 * @property ?string $words
 * @property ?int $took
 * @property string $staff_member_id
 * @property Carbon $created_at
 * @property-read StaffMember $person
 * @property-read ?WayProof $proof
 */
final class WayMark extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['visit_id', 'step', 'kind', 'answer', 'words', 'took', 'staff_member_id', 'key'];

    protected $attributes = ['answer' => null, 'words' => null, 'took' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'took' => 'integer'];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** @return HasOne<WayProof, $this> */
    public function proof(): HasOne
    {
        return $this->hasOne(WayProof::class);
    }
}
