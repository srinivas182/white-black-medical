<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who looks after this person, and what the next one has to know. The newest line counts. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property 'take'|'give'|'leave' $kind
 * @property string $nurse_id
 * @property ?string $to_id
 * @property ?string $words
 * @property string $key
 * @property Carbon $created_at
 */
final class WardCare extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'kind', 'nurse_id', 'to_id', 'words', 'key'];

    protected $attributes = ['to_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class];
    }
}
