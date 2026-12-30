<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * This holds one person back now.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $reason_id
 * @property ?string $words
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 */
final class LeaveHold extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'reason_id', 'words', 'key', 'made_by', 'ended_at', 'ended_by'];

    protected $attributes = ['words' => null, 'ended_at' => null, 'ended_by' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
