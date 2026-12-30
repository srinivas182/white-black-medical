<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody who stands beside the team and helps.
 *
 * @property string $id
 * @property 'theatre'|'emergency' $department
 * @property string $day
 * @property int $from_minute
 * @property int $until_minute
 * @property string $who
 * @property ?Carbon $off_at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartHelp extends Model
{
    use BelongsToCentre;
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_helps';

    protected $fillable = ['id', 'department', 'day', 'from_minute', 'until_minute', 'who', 'off_at', 'made_by'];

    protected function casts(): array
    {
        return ['who' => LockedByCentre::class, 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
