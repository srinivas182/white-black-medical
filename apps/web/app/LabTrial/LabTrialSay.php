<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the other system says about one test of one tube. The newest one counts. Nobody can change it.
 *
 * @property int $id
 * @property string $trial_id
 * @property string $test_id
 * @property string $code
 * @property list<array{key: string, value: string, unit: string}> $values
 * @property string $way typed or file
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LabTrialSay extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_trial_says';

    protected $fillable = ['trial_id', 'test_id', 'code', 'values', 'way', 'made_by'];

    protected function casts(): array
    {
        return ['values' => LockedByCentre::class];
    }
}
