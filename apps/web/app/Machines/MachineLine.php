<?php

declare(strict_types=1);

namespace App\Machines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line in the life of a machine. Lines are only added.
 *
 * @property int $id
 * @property string $machine_id
 * @property string $kind added, changed, out, use, asked, visit, away, service or gone
 * @property string $words
 * @property string $actor
 * @property ?string $job_id
 * @property Carbon $created_at
 */
final class MachineLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['machine_id', 'kind', 'words', 'actor', 'job_id'];

    protected $attributes = ['words' => '', 'job_id' => null];

    protected function casts(): array
    {
        return ['actor' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
