<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One ward works in two systems. The old one leads until the hospital says something else.
 *
 * @property string $id
 * @property string $ward_id
 * @property string $system
 * @property string $from_on
 * @property string $to_on
 * @property int $least
 * @property int $minutes
 * @property list<array{key: string, words: string}> $ready
 * @property string $words
 * @property string $doctor_id
 * @property string $nurse_id
 * @property string $key
 * @property string $made_by
 * @property ?Carbon $begun_at
 * @property ?string $begun_by
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $why
 * @property Carbon $created_at
 */
final class WardPilot extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'system', 'from_on', 'to_on', 'least', 'minutes', 'ready', 'words', 'doctor_id', 'nurse_id', 'key', 'made_by', 'begun_at', 'begun_by', 'stopped_at', 'stopped_by', 'why'];

    protected $attributes = ['begun_at' => null, 'begun_by' => null, 'stopped_at' => null, 'stopped_by' => null, 'why' => null];

    protected function casts(): array
    {
        return ['least' => 'integer', 'minutes' => 'integer', 'ready' => LockedByCentre::class, 'words' => LockedByCentre::class, 'why' => LockedByCentre::class, 'begun_at' => 'datetime', 'stopped_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
