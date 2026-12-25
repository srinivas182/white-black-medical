<?php

declare(strict_types=1);

namespace App\Calls;

use App\Diary\Visit;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The online room of one visit.
 *
 * @property string $id
 * @property string $centre_id
 * @property string $visit_id
 * @property ?Carbon $invited_at
 * @property ?Carbon $agreed_at
 * @property ?int $agreed_version
 * @property ?string $agreed_by
 * @property ?string $want
 * @property ?string $place
 * @property ?string $reach
 * @property ?Carbon $came_at
 * @property ?Carbon $patient_seen_at
 * @property ?Carbon $staff_seen_at
 * @property ?Carbon $admitted_at
 * @property ?string $admitted_by
 * @property ?string $known
 * @property ?string $known_by
 * @property ?string $used
 * @property int $drops
 * @property ?string $ended
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property Visit $visit
 */
final class Call extends Model
{
    use BelongsToCentre, HasUuids;

    protected $guarded = ['id', 'centre_id'];

    protected $attributes = ['drops' => 0];

    protected function casts(): array
    {
        return [
            'place' => LockedByCentre::class, 'reach' => LockedByCentre::class, 'invited_at' => 'datetime', 'agreed_at' => 'datetime', 'came_at' => 'datetime', 'patient_seen_at' => 'datetime',
            'staff_seen_at' => 'datetime', 'admitted_at' => 'datetime', 'ended_at' => 'datetime', 'drops' => 'integer', 'agreed_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Visit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** @return HasMany<CallLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CallLine::class)->orderBy('created_at')->orderBy('id');
    }

    public static function there(?Carbon $seen): bool
    {
        return $seen !== null && $seen->gt(now()->subSeconds(RoomRules::THERE_SECONDS));
    }

    public function isRunning(): bool
    {
        return $this->admitted_at !== null && $this->ended_at === null;
    }
}
