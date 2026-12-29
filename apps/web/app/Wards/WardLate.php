<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line from the paper of a ward, typed in later. Two names: who did it, and who typed it. Never changed: a wrong line gets a second one.
 *
 * @property string $id
 * @property string $gap_id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $kind task, care, seen, call or wrong
 * @property ?string $task_id
 * @property ?string $on_id
 * @property ?string $words
 * @property Carbon $happened_at
 * @property string $done_by
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardLate extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['gap_id', 'stay_id', 'patient_id', 'kind', 'task_id', 'on_id', 'words', 'happened_at', 'done_by', 'made_by', 'key'];

    protected $attributes = ['task_id' => null, 'on_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'happened_at' => 'datetime'];
    }
}
