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
 * What was measured at one moment. Never changed: a correction is a new line that stands in its place.
 *
 * @property string $id
 * @property string $patient_id
 * @property ?string $visit_id
 * @property array<string, int|float|string> $values Empty: taken out as wrong
 * @property ?string $note
 * @property ?array{version: string, points: array<string, int>} $signals
 * @property ?string $corrects_id
 * @property ?string $why
 * @property Carbon $taken_at
 * @property string $taken_by
 * @property Carbon $created_at
 * @property StaffMember $person
 */
final class VitalSigns extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'vital_signs';

    protected $fillable = ['patient_id', 'visit_id', 'values', 'note', 'signals', 'corrects_id', 'why', 'taken_at', 'taken_by', 'key'];

    protected $attributes = ['visit_id' => null, 'note' => null, 'signals' => null, 'corrects_id' => null, 'why' => null];

    protected function casts(): array
    {
        return ['values' => LockedByCentre::class, 'note' => LockedByCentre::class, 'signals' => LockedByCentre::class, 'why' => LockedByCentre::class, 'taken_at' => 'datetime'];
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'taken_by');
    }
}
