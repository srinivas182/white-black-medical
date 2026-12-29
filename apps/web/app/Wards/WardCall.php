<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The ward calls a doctor. What happened to it stands in WardCallLine.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $urgency now, soon or today
 * @property string $what
 * @property ?string $now
 * @property string $ask
 * @property string $made_by
 * @property string $doctor_id
 * @property string $state open, coming, said, here or off
 * @property ?Carbon $limit_at
 * @property ?Carbon $answered_at
 * @property ?string $answered_by
 * @property ?Carbon $told_next_at
 * @property string $key
 * @property Carbon $created_at
 */
final class WardCall extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'urgency', 'what', 'now', 'ask', 'made_by', 'doctor_id', 'state', 'limit_at', 'answered_at', 'answered_by', 'told_next_at', 'key'];

    protected $attributes = ['state' => 'open', 'limit_at' => null, 'answered_at' => null, 'answered_by' => null, 'told_next_at' => null];

    protected function casts(): array
    {
        return ['what' => LockedByCentre::class, 'now' => LockedByCentre::class, 'ask' => LockedByCentre::class, 'limit_at' => 'datetime', 'answered_at' => 'datetime', 'told_next_at' => 'datetime'];
    }
}
