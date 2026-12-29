<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody scanned a band or a thing, and this came out.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property ?string $stay_id
 * @property ?string $patient_id
 * @property ?string $item_id
 * @property ?string $medicine_id
 * @property string $batch
 * @property string $result
 * @property bool $stopped
 * @property Carbon $created_at
 */
final class WardScan extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_scans';

    protected $fillable = ['key', 'made_by', 'stay_id', 'patient_id', 'item_id', 'medicine_id', 'batch', 'result', 'stopped'];

    protected $attributes = ['stay_id' => null, 'patient_id' => null, 'item_id' => null, 'medicine_id' => null, 'batch' => ''];

    protected function casts(): array
    {
        return ['stopped' => 'boolean'];
    }
}
