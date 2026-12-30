<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody who came to the emergency department. A name is not needed to begin.
 *
 * @property string $id
 * @property string $key
 * @property int $number
 * @property array{name: string, age: string, sex: string} $who
 * @property string $what
 * @property string $way
 * @property Carbon $came_at
 * @property ?string $patient_id
 * @property ?string $trip_id
 * @property ?string $ambulance_ask_id
 * @property string $made_by
 * @property string $with_id
 * @property string $state on, over or off
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $ended_why
 * @property ?string $ended_words
 * @property ?string $bay_id
 * @property bool $bay_alone
 * @property bool $unnamed Came without a name
 * @property Carbon $created_at
 */
final class Arrival extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'arrivals';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'number', 'who', 'what', 'way', 'came_at', 'patient_id', 'trip_id', 'ambulance_ask_id', 'made_by', 'with_id', 'state', 'ended_at', 'ended_by', 'ended_why', 'ended_words', 'bay_id', 'bay_alone', 'unnamed'];

    protected $attributes = ['patient_id' => null, 'trip_id' => null, 'ambulance_ask_id' => null, 'state' => 'on', 'ended_at' => null, 'ended_by' => null, 'ended_why' => null, 'ended_words' => null, 'bay_id' => null, 'bay_alone' => false, 'unnamed' => false];

    protected function casts(): array
    {
        return ['number' => 'integer', 'bay_alone' => 'boolean', 'unnamed' => 'boolean', 'who' => LockedByCentre::class, 'what' => LockedByCentre::class, 'ended_words' => LockedByCentre::class, 'came_at' => 'datetime', 'ended_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Somebody without a name is called by what is known. */
    public function name(): string
    {
        return $this->who['name'] !== '' ? $this->who['name'] : (['female' => 'Unknown woman or girl', 'male' => 'Unknown man or boy'][$this->who['sex']] ?? 'Unknown person');
    }
}
