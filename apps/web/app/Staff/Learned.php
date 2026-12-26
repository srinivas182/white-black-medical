<?php

declare(strict_types=1);

namespace App\Staff;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody did a training on a day.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $training_id
 * @property string $day
 * @property ?string $ends_on
 * @property string $proof
 * @property bool $gone
 * @property bool $reminded
 * @property string $made_by
 * @property Carbon $created_at
 * @property Training $training
 */
final class Learned extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'staff_learned';

    protected $fillable = ['staff_member_id', 'training_id', 'day', 'ends_on', 'proof', 'gone', 'reminded', 'made_by'];

    protected function casts(): array
    {
        return ['proof' => LockedByCentre::class, 'gone' => 'boolean', 'reminded' => 'boolean'];
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }
}
