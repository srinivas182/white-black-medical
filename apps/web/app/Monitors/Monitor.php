<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One monitor of the hospital, and what its codes mean here.
 *
 * @phpstan-type Code array{code: string, sign: string, unit: string}
 * @phpstan-type Strange array{code: string, unit: string, why: string}
 *
 * @property string $id
 * @property string $name
 * @property string $place
 * @property string $serial
 * @property ?string $machine_id
 * @property list<Code> $codes An empty sign: not used here
 * @property 'off'|'on'|'stopped' $state
 * @property ?string $key_print
 * @property ?Carbon $key_at
 * @property ?Carbon $beat_at
 * @property ?Carbon $last_at
 * @property int $drift
 * @property list<Strange> $strange
 * @property string $set_by
 * @property Carbon $created_at
 */
final class Monitor extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['name', 'place', 'serial', 'machine_id', 'codes', 'state', 'key_print', 'key_at', 'beat_at', 'last_at', 'drift', 'strange', 'set_by'];

    protected $attributes = ['serial' => '', 'machine_id' => null, 'codes' => '[]', 'state' => 'off', 'key_print' => null, 'key_at' => null, 'beat_at' => null, 'last_at' => null, 'drift' => 0, 'strange' => '[]'];

    protected $hidden = ['key_print'];

    protected function casts(): array
    {
        return ['codes' => 'array', 'strange' => 'array', 'drift' => 'integer', 'key_at' => 'datetime', 'beat_at' => 'datetime', 'last_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
