<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * It began, the first days are over, or it went back.
 *
 * @property int $id
 * @property 'theatre'|'emergency' $department
 * @property 'live'|'over'|'back' $state
 * @property ?string $why
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartLife extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_lives';

    protected $fillable = ['department', 'state', 'why', 'made_by'];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
