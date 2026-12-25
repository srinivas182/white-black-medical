<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A batch that nobody may get any more. It stays closed for good.
 *
 * @property string $id
 * @property int $number
 * @property string $item_id
 * @property ?string $batch Null: all batches
 * @property string $batch_plain
 * @property string $why
 * @property ?string $notice_id
 * @property ?string $started_by
 * @property ?Carbon $told_at
 * @property Carbon $created_at
 * @property ShelfItem $item
 * @property ?StaffMember $starter
 * @property Collection<int, ShelfPullPerson> $people
 */
final class ShelfPull extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'shelf_pulls';

    protected $fillable = ['number', 'item_id', 'batch', 'batch_plain', 'why', 'notice_id', 'started_by', 'told_at'];

    protected $attributes = ['batch' => null, 'batch_plain' => '', 'notice_id' => null, 'started_by' => null, 'told_at' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['number' => 'integer', 'why' => LockedByCentre::class, 'told_at' => 'datetime'];
    }

    /** @return BelongsTo<ShelfItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ShelfItem::class, 'item_id');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'started_by');
    }

    /** @return HasMany<ShelfPullPerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(ShelfPullPerson::class, 'pull_id');
    }
}
