<?php

declare(strict_types=1);

namespace App\Safety;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something went wrong, or almost.
 *
 * @property string $id
 * @property int $number
 * @property string $kind
 * @property string $harm What the reporter chose
 * @property int $level 1 is the worst
 * @property string $words
 * @property string $place
 * @property string $day
 * @property ?string $patient_id
 * @property ?string $reported_by Null: without a name
 * @property string $stage open, working or closed
 * @property ?string $learned
 * @property list<string> $causes Keys of quality.json
 * @property ?Carbon $closed_at
 * @property Carbon $created_at
 */
final class Incident extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['number', 'kind', 'harm', 'level', 'words', 'place', 'day', 'patient_id', 'reported_by', 'stage', 'learned', 'causes', 'closed_at'];

    protected $attributes = ['patient_id' => null, 'reported_by' => null, 'stage' => 'open', 'learned' => null, 'causes' => '[]', 'closed_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'place' => LockedByCentre::class, 'learned' => LockedByCentre::class, 'causes' => 'array', 'number' => 'integer', 'level' => 'integer', 'closed_at' => 'datetime'];
    }

    /** @return HasMany<IncidentStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(IncidentStep::class)->orderBy('due_at')->orderBy('id');
    }
}
