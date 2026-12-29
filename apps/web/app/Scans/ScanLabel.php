<?php

declare(strict_types=1);

namespace App\Scans;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An own label: a box, a bag, a loose strip, or a cupboard.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $code
 * @property ?string $item_id
 * @property ?string $place_id
 * @property string $batch
 * @property ?string $ends_on
 * @property Carbon $created_at
 */
final class ScanLabel extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'scan_labels';

    protected $fillable = ['key', 'made_by', 'code', 'item_id', 'place_id', 'batch', 'ends_on'];

    protected $attributes = ['item_id' => null, 'place_id' => null, 'batch' => '', 'ends_on' => null];

    protected function casts(): array
    {
        return ['ends_on' => 'string'];
    }
}
