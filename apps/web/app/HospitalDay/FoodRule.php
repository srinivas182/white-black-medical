<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody may eat. The newest line counts. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property bool $eats
 * @property ?string $kind_id
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FoodRule extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'eats', 'kind_id', 'words', 'made_by'];

    protected $attributes = ['kind_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['eats' => 'boolean', 'words' => LockedByCentre::class];
    }
}
