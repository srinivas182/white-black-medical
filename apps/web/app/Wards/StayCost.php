<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plan_id
 * @property int $total_cents
 * @property int $least_cents
 * @property int $most_cents
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayCost extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['plan_id', 'total_cents', 'least_cents', 'most_cents', 'words', 'made_by'];

    protected $attributes = ['words' => null];

    protected function casts(): array
    {
        return ['total_cents' => 'integer', 'least_cents' => 'integer', 'most_cents' => 'integer', 'words' => LockedByCentre::class];
    }
}
