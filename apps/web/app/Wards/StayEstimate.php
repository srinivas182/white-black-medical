<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How an estimate was made. The prices are written down as they were.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $list_id
 * @property int $cost_id
 * @property list<array{name: string, unit: string, count: int, cents: int}> $lines
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayEstimate extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['plan_id', 'list_id', 'cost_id', 'lines', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'cost_id' => 'integer'];
    }
}
