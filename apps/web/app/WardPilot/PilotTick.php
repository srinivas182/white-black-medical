<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something on the list of the hospital is ready, or not any more.
 *
 * @property int $id
 * @property string $pilot_id
 * @property string $ready
 * @property bool $done
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PilotTick extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['pilot_id', 'ready', 'done', 'made_by'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'created_at' => 'datetime'];
    }
}
