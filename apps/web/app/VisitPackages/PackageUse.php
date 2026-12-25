<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Diary\Visit;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visit taken from a package. A mistake is undone, the line stays.
 *
 * @property string $id
 * @property string $patient_package_id
 * @property string $visit_id
 * @property string $taken_by
 * @property ?Carbon $undone_at
 * @property ?string $undone_by
 * @property ?string $undone_why
 * @property Carbon $created_at
 * @property Visit $visit
 */
final class PackageUse extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_package_id', 'visit_id', 'taken_by', 'undone_at', 'undone_by', 'undone_why'];

    protected $attributes = ['undone_at' => null, 'undone_by' => null, 'undone_why' => null];

    protected function casts(): array
    {
        return ['undone_at' => 'datetime', 'undone_why' => LockedByCentre::class];
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
