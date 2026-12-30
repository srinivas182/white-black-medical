<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How somebody comes home. The newest line counts.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $kind
 * @property ?string $words
 * @property ?Carbon $at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LeaveRide extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'kind', 'words', 'at', 'key', 'made_by'];

    protected $attributes = ['words' => null, 'at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'at' => 'datetime', 'created_at' => 'datetime'];
    }
}
