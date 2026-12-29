<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something to do for the people on the ward.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $order_id
 * @property string $words
 * @property string $due now, today or stay
 * @property int $place
 * @property 'task'|'measure' $kind
 * @property ?Carbon $due_at The hour. Null: it has none
 * @property ?int $every Comes back after so many minutes
 * @property ?Carbon $done_at
 * @property ?string $done_by
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property ?string $end_words
 * @property Carbon $created_at
 */
final class WardTask extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'order_id', 'words', 'due', 'place', 'kind', 'due_at', 'every', 'done_at', 'done_by', 'off_at', 'off_by', 'end_words'];

    protected $attributes = ['kind' => 'task', 'due_at' => null, 'every' => null, 'done_at' => null, 'done_by' => null, 'off_at' => null, 'off_by' => null, 'end_words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'end_words' => LockedByCentre::class, 'place' => 'integer', 'every' => 'integer', 'due_at' => 'datetime', 'done_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
