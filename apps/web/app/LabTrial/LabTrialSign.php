<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has signed for one test, as the test was at that moment.
 *
 * @property int $id
 * @property string $trial_id
 * @property string $test_id
 * @property string $kind quality or doctor
 * @property string $print
 * @property int $many
 * @property bool $again
 * @property ?string $words
 * @property string $name
 * @property string $made_by
 * @property Carbon $created_at
 */
final class LabTrialSign extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'lab_trial_signs';

    protected $fillable = ['trial_id', 'test_id', 'kind', 'print', 'many', 'again', 'words', 'name', 'made_by'];

    protected function casts(): array
    {
        return ['many' => 'integer', 'again' => 'boolean', 'words' => LockedByCentre::class];
    }
}
