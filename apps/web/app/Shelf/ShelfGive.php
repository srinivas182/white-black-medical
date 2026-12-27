<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Centres\StaffMember;
use App\Scripts\Prescription;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Medicine that is ready for a patient. It counts only after the second look.
 *
 * @property string $id
 * @property string $prescription_id
 * @property int $line
 * @property string $item_id
 * @property int $amount
 * @property string $state ready, done or stopped
 * @property list<array{stock: string, amount: int}> $picks
 * @property string $prepared_by
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?string $alone
 * @property ?string $early Why before the day that the doctor wrote
 * @property Carbon $created_at
 * @property ShelfItem $item
 * @property Prescription $script
 * @property StaffMember $maker
 * @property ?StaffMember $checker
 */
final class ShelfGive extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_gives';

    protected $fillable = ['prescription_id', 'line', 'item_id', 'amount', 'state', 'picks', 'prepared_by', 'checked_by', 'checked_at', 'alone', 'key', 'early'];

    protected $attributes = ['state' => 'ready', 'checked_by' => null, 'checked_at' => null, 'alone' => null, 'early' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['line' => 'integer', 'amount' => 'integer', 'picks' => 'array', 'checked_at' => 'datetime', 'alone' => LockedByCentre::class, 'early' => LockedByCentre::class];
    }

    /** @return BelongsTo<ShelfItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ShelfItem::class, 'item_id');
    }

    /** @return BelongsTo<Prescription, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'prepared_by');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'checked_by');
    }
}
