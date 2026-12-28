<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Why the two are different, by whom and when. Nobody can change it.
 *
 * @property int $id
 * @property string $row_id
 * @property string $state
 * @property bool $care
 * @property string $reason
 * @property ?string $words
 * @property ?int $say_id
 * @property ?string $result_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LabTrialAnswer extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_trial_answers';

    protected $fillable = ['row_id', 'state', 'care', 'reason', 'words', 'say_id', 'result_id', 'made_by'];

    protected function casts(): array
    {
        return ['care' => 'boolean', 'words' => LockedByCentre::class];
    }
}
