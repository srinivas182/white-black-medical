<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step of a job.
 *
 * @property int $id
 * @property string $job_id
 * @property 'take'|'begin'|'back'|'done'|'off' $kind
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class JobLine extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['job_id', 'kind', 'words', 'key', 'made_by'];

    protected $attributes = ['words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
