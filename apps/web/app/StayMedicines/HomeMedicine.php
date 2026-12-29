<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody took before the stay, as it was told or read.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property array{name: string, strength: string, how: string} $details
 * @property string $source
 * @property ?Carbon $gone_at
 * @property ?string $gone_by
 * @property ?string $gone_words
 * @property Carbon $created_at
 */
final class HomeMedicine extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'details', 'source', 'gone_at', 'gone_by', 'gone_words'];

    protected $attributes = ['gone_at' => null, 'gone_by' => null, 'gone_words' => null];

    protected function casts(): array
    {
        return ['details' => LockedByCentre::class, 'gone_words' => LockedByCentre::class, 'gone_at' => 'datetime'];
    }
}
