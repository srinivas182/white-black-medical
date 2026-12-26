<?php

declare(strict_types=1);

namespace App\Therapy;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a patient tapped at home about one exercise on one day.
 *
 * @property string $exercise_id
 * @property string $day
 * @property array{state: string, pain: ?int, note: string} $body
 * @property string $key
 * @property Carbon $at
 */
final class TherapyTick extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['patient_id', 'plan_id', 'exercise_id', 'day', 'body', 'key', 'at'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'at' => 'datetime'];
    }
}
