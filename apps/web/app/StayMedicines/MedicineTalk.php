<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The pharmacist says "fine", asks, proposes a dose, or asks to stop. The doctor answers.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $medicine_id
 * @property string $kind
 * @property ?string $words
 * @property ?string $source
 * @property ?string $end_as
 * @property ?string $end_words
 * @property ?string $end_by
 * @property ?Carbon $end_at
 * @property Carbon $created_at
 */
final class MedicineTalk extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'medicine_id', 'kind', 'words', 'source', 'end_as', 'end_words', 'end_by', 'end_at'];

    protected $attributes = ['words' => null, 'source' => null, 'end_as' => null, 'end_words' => null, 'end_by' => null, 'end_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'source' => LockedByCentre::class, 'end_words' => LockedByCentre::class, 'end_at' => 'datetime'];
    }
}
