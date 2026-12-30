<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One day of one patient in both systems, as they stood at that moment.
 *
 * @phpstan-import-type Item from ChartCompare
 *
 * @property string $id
 * @property string $pilot_id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $day
 * @property bool $picked
 * @property list<Item> $theirs
 * @property list<Item> $ours
 * @property int $minutes
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PilotChart extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['pilot_id', 'stay_id', 'patient_id', 'day', 'picked', 'theirs', 'ours', 'minutes', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['picked' => 'boolean', 'theirs' => LockedByCentre::class, 'ours' => LockedByCentre::class, 'minutes' => 'integer', 'created_at' => 'datetime'];
    }
}
