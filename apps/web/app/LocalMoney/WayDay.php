<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody has compared one day with the list of the service. A second look is a new row.
 *
 * @property int $id
 * @property string $way_id
 * @property string $day
 * @property int $there_cents
 * @property ?string $words
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WayDay extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['way_id', 'day', 'there_cents', 'words', 'made_by'];

    protected $attributes = ['words' => null];

    protected function casts(): array
    {
        return ['there_cents' => 'integer', 'words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
