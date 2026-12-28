<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How far two results of one value may be apart. The laboratory says it, with its source. The newest one counts.
 *
 * @property int $id
 * @property string $test_id
 * @property string $part
 * @property string $kind plain, share or same
 * @property string $amount
 * @property string $source
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LabTrialLimit extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_trial_limits';

    protected $fillable = ['test_id', 'part', 'kind', 'amount', 'source', 'made_by'];

    protected function casts(): array
    {
        return [];
    }
}
