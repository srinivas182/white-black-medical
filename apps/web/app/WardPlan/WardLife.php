<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person said that a ward works with us now, or that it goes back.
 *
 * @property int $id
 * @property string $ward_id
 * @property bool $live
 * @property ?string $why
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WardLife extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_lives';

    protected $fillable = ['ward_id', 'live', 'why', 'made_by'];

    protected function casts(): array
    {
        return ['live' => 'boolean', 'why' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
