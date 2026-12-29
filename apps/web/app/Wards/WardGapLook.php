<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What stands on the paper of one patient is in the program. The newest line counts.
 *
 * @property string $id
 * @property string $gap_id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $kind in, none or again
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardGapLook extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['gap_id', 'stay_id', 'patient_id', 'kind', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
