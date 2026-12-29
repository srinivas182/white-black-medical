<?php

declare(strict_types=1);

namespace App\Ambulances;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A car with its crew. Where it is, stands here only as long as it works.
 *
 * @property string $id
 * @property string $service_id
 * @property string $name
 * @property string $level
 * @property list<string> $can
 * @property bool $on
 * @property ?string $busy_for
 * @property ?float $lat
 * @property ?float $long
 * @property ?Carbon $spot_at
 * @property bool $gone
 */
final class AmbulanceTeam extends Model
{
    use HasUuids;

    protected $table = 'ambulance_teams';

    protected $fillable = ['service_id', 'name', 'level', 'can', 'on', 'busy_for', 'lat', 'long', 'spot_at', 'gone'];

    protected $attributes = ['on' => false, 'busy_for' => null, 'lat' => null, 'long' => null, 'spot_at' => null, 'gone' => false];

    protected function casts(): array
    {
        return ['can' => 'array', 'on' => 'boolean', 'gone' => 'boolean', 'lat' => 'float', 'long' => 'float', 'spot_at' => 'datetime'];
    }
}
