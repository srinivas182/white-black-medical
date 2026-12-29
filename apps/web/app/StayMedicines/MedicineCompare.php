<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Both lists were compared, with nothing left open.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $made_by
 * @property string $moment
 * @property ?string $ward_id
 * @property string $source
 * @property int $lines
 * @property int $differences
 * @property bool $nothing
 * @property Carbon $created_at
 */
final class MedicineCompare extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'made_by', 'moment', 'ward_id', 'source', 'lines', 'differences', 'nothing'];

    protected $attributes = ['ward_id' => null];

    protected function casts(): array
    {
        return ['lines' => 'integer', 'differences' => 'integer', 'nothing' => 'boolean'];
    }
}
