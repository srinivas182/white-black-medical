<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a centre asks for, and how far it is.
 *
 * @phpstan-type Spot array{name: string, address: string, lat: ?float, long: ?float, typed?: bool}
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property int $number
 * @property ?string $patient_id
 * @property array{name: string, born: ?string} $who
 * @property string $words
 * @property array{name: string, phone: string} $call
 * @property Spot $from_place
 * @property Spot $to_place
 * @property string $level
 * @property list<string> $can
 * @property ?Carbon $for_at
 * @property string $state
 * @property ?string $service_id
 * @property ?string $team_id
 * @property ?string $team_name
 * @property ?Carbon $come_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_why
 * @property Carbon $created_at
 */
final class AmbulanceAsk extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ambulance_asks';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'number', 'patient_id', 'who', 'words', 'call', 'from_place', 'to_place', 'level', 'can', 'for_at', 'state', 'service_id', 'team_id', 'team_name', 'come_at', 'ended_at', 'ended_why'];

    protected $attributes = ['patient_id' => null, 'for_at' => null, 'state' => 'asked', 'service_id' => null, 'team_id' => null, 'team_name' => null, 'come_at' => null, 'ended_at' => null, 'ended_why' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'who' => LockedByCentre::class, 'words' => LockedByCentre::class, 'call' => LockedByCentre::class, 'from_place' => LockedByCentre::class, 'to_place' => LockedByCentre::class, 'can' => 'array', 'for_at' => 'datetime', 'come_at' => 'datetime', 'ended_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Somebody of a service is on it now. Only then does that service read who the patient is. */
    public function running(): bool
    {
        return in_array($this->state, ['taken', 'way', 'there', 'left', 'arrived'], true);
    }

    public function open(): bool
    {
        return $this->state === 'asked' || $this->running();
    }
}
