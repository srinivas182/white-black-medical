<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Why one line is different. Said by somebody who did not type the chart.
 *
 * @property int $id
 * @property string $chart_id
 * @property int $line
 * @property string $reason
 * @property bool $care
 * @property ?string $words
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PilotAnswer extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['chart_id', 'line', 'reason', 'care', 'words', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['line' => 'integer', 'care' => 'boolean', 'words' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
