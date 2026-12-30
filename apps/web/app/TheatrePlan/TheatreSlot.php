<?php

declare(strict_types=1);

namespace App\TheatrePlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use App\Theatre\TheatreCase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where and when an operation stands in the plan, with whom and with what.
 *
 * @property string $id
 * @property string $key
 * @property string $case_id
 * @property string $room_id
 * @property Carbon $from_at
 * @property Carbon $till_at
 * @property list<string> $team Besides the surgeon
 * @property list<string> $tools
 * @property ?string $anyway
 * @property string $made_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 * @property TheatreCase $case
 */
final class TheatreSlot extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'room_id', 'from_at', 'till_at', 'team', 'tools', 'anyway', 'made_by', 'off_by', 'off_at'];

    protected $attributes = ['anyway' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['from_at' => 'datetime', 'till_at' => 'datetime', 'team' => 'array', 'tools' => 'array', 'anyway' => LockedByCentre::class, 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<TheatreCase, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(TheatreCase::class);
    }

    /** Somebody gave the operation another time on its own page. The plan goes with it, as long as before. */
    public static function follow(TheatreCase $case, string $by): void
    {
        $slot = self::query()->where('case_id', $case->id)->whereNull('off_at')->first();

        if ($slot === null || $case->at === null || $case->at->equalTo($slot->from_at)) {
            return;
        }

        $slot->update(['off_by' => $by, 'off_at' => now()]);
        self::create([...$slot->only(['case_id', 'room_id', 'team', 'tools', 'anyway']), 'key' => (string) str()->uuid(), 'from_at' => $case->at, 'till_at' => $case->at->copy()->addSeconds((int) $slot->from_at->diffInSeconds($slot->till_at)), 'made_by' => $by]);
    }
}
