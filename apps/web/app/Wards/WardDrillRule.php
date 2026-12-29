<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How often a ward practises. The hospital writes it. The newest line counts.
 *
 * @property string $id
 * @property int $days
 * @property string $words Who decided it
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardDrillRule extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['days', 'words', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['days' => 'integer'];
    }
}
