<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the patient may know about the day. A person of the ward has released it.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $words
 * @property string $day
 * @property ?string $at
 * @property ?string $task_id
 * @property string $made_by
 * @property ?string $done_by
 * @property ?Carbon $done_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class DayLine extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'words', 'day', 'at', 'task_id', 'made_by', 'done_by', 'done_at', 'off_by', 'off_at'];

    protected $attributes = ['at' => null, 'task_id' => null, 'done_by' => null, 'done_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'done_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
