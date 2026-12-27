<?php

declare(strict_types=1);

namespace App\Trips;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One emergency trip. It is handed over once, and then it is closed.
 *
 * @phpstan-type Who array{name: string, age: string, sex: string}
 *
 * @property string $id
 * @property string $key
 * @property int $number
 * @property string $state on, handed or off
 * @property Who $who
 * @property ?string $patient_id
 * @property bool $to_us
 * @property ?Carbon $due_at
 * @property ?string $ended
 * @property ?array{name: string, job: string, place: string, way: string} $taken
 * @property ?string $taken_by
 * @property ?Carbon $handed_at
 * @property ?Carbon $closed_at
 * @property string $made_by
 * @property Carbon $started_at
 */
final class Trip extends Model
{
    use BelongsToCentre, HasUuids;

    public const array NOBODY = ['name' => '', 'age' => '', 'sex' => 'unknown'];

    protected $fillable = ['key', 'number', 'state', 'who', 'patient_id', 'to_us', 'due_at', 'ended', 'taken', 'taken_by', 'handed_at', 'closed_at', 'made_by', 'started_at'];

    protected $attributes = ['state' => 'on', 'patient_id' => null, 'to_us' => false, 'due_at' => null, 'ended' => null, 'taken' => null, 'taken_by' => null, 'handed_at' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'who' => LockedByCentre::class, 'taken' => LockedByCentre::class, 'to_us' => 'boolean', 'due_at' => 'datetime', 'handed_at' => 'datetime', 'closed_at' => 'datetime', 'started_at' => 'datetime'];
    }

    /** @return HasMany<TripLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(TripLine::class)->orderBy('at')->orderBy('id');
    }

    /** Somebody without a name is called by what is known. */
    public function name(): string
    {
        if ($this->who['name'] !== '') {
            return $this->who['name'];
        }

        return ['female' => 'Unknown woman or girl', 'male' => 'Unknown man or boy'][$this->who['sex']] ?? 'Unknown person';
    }
}
