<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A task that was not possible at its hour: why, and the new hour. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $task_id
 * @property string $words
 * @property ?Carbon $from_at
 * @property Carbon $to_at
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardTaskMove extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'task_id', 'words', 'from_at', 'to_at', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'from_at' => 'datetime', 'to_at' => 'datetime'];
    }
}
