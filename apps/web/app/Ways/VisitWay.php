<?php

declare(strict_types=1);

namespace App\Ways;

use App\Diary\Visit;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Which version a visit goes by. Fixed when the patient arrives.
 *
 * @property string $id
 * @property string $visit_id
 * @property string $way_version_id
 * @property Carbon $created_at
 * @property-read Visit $visit
 * @property-read WayVersion $version
 */
final class VisitWay extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['visit_id', 'way_version_id'];

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return BelongsTo<WayVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WayVersion::class, 'way_version_id');
    }
}
