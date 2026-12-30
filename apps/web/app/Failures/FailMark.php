<?php

declare(strict_types=1);

namespace App\Failures;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A step worked, or did not. The newest line of a step counts.
 *
 * @property int $id
 * @property string $practice_id
 * @property string $step
 * @property string $state done, missing or open
 * @property ?string $words
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FailMark extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['practice_id', 'step', 'state', 'words', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
