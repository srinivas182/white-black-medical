<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How one machine talks, and what its codes mean here. A person wrote it down once.
 *
 * @phpstan-type Code array{code: string, test: string, part: string, unit: string, ours: string}
 * @phpstan-type Control array{sample: string, code: string, level: string, unit: string}
 *
 * @property string $id
 * @property string $centre_id
 * @property string $machine_id
 * @property string $way astm, hl7 or file
 * @property string $sample_at
 * @property array<string, string> $columns
 * @property list<string> $plain
 * @property list<Code> $codes An empty test: not used here. "ours" is our unit on the day it was compared
 * @property list<Control> $controls
 * @property ?int $quiet_hours
 * @property string $state off, on or stopped
 * @property ?string $key_print
 * @property ?Carbon $key_at
 * @property ?Carbon $last_at
 * @property ?Carbon $beat_at
 * @property int $queue
 * @property ?string $trouble
 * @property string $set_by
 */
final class MachineLink extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'lab_links';

    protected $fillable = ['machine_id', 'way', 'sample_at', 'columns', 'plain', 'codes', 'controls', 'quiet_hours', 'state', 'key_print', 'key_at', 'last_at', 'beat_at', 'queue', 'trouble', 'set_by'];

    protected $attributes = ['state' => 'off', 'queue' => 0];

    protected $hidden = ['key_print'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'plain' => 'array', 'codes' => 'array', 'controls' => 'array', 'quiet_hours' => 'integer', 'queue' => 'integer', 'key_at' => 'datetime', 'last_at' => 'datetime', 'beat_at' => 'datetime'];
    }
}
