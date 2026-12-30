<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A lead has looked at the numbers, and says in own words what follows. The program never signs.
 *
 * @property int $id
 * @property string $pilot_id
 * @property string $kind doctor or nurse
 * @property string $print
 * @property int $charts
 * @property string $words
 * @property string $name
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PilotSign extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['pilot_id', 'kind', 'print', 'charts', 'words', 'name', 'made_by'];

    protected function casts(): array
    {
        return ['charts' => 'integer', 'words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
