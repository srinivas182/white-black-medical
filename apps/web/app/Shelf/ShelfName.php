<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Centres\StaffMember;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The second name next to a line of the book.
 *
 * @property int $move_id
 * @property string $staff_member_id
 * @property Carbon $created_at
 * @property StaffMember $person
 */
final class ShelfName extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'shelf_names';

    protected $fillable = ['move_id', 'staff_member_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }
}
