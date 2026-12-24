<?php

declare(strict_types=1);

namespace App\Care;

use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What was done, and what was used for it. Never changed: a mistake is taken back with a second line.
 *
 * @property string $id
 * @property string $patient_id
 * @property ?string $visit_id
 * @property ?string $service_id
 * @property string $what For a line that takes back: the reason
 * @property list<array{name: string, count: int, batch: string}> $items
 * @property ?string $undoes_id
 * @property string $done_by
 * @property Carbon $created_at
 * @property StaffMember $person
 */
final class Treatment extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'visit_id', 'service_id', 'what', 'items', 'undoes_id', 'done_by', 'key'];

    protected $attributes = ['visit_id' => null, 'service_id' => null, 'undoes_id' => null];

    protected function casts(): array
    {
        return ['what' => LockedByCentre::class, 'items' => LockedByCentre::class];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'done_by');
    }
}
