<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Centres\StaffMember;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * This monitor is with this patient. A person has said so, and it ends.
 *
 * @property string $id
 * @property string $key
 * @property string $monitor_id
 * @property string $case_id
 * @property Carbon $since
 * @property string $made_by
 * @property ?Carbon $till
 * @property ?string $ended
 * @property ?string $ended_by
 * @property ?string $sure_by
 * @property ?Carbon $sure_at
 */
final class MonitorLink extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'monitor_id', 'case_id', 'since', 'made_by', 'till', 'ended', 'ended_by', 'sure_by', 'sure_at'];

    protected $attributes = ['till' => null, 'ended' => null, 'ended_by' => null, 'sure_by' => null, 'sure_at' => null];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['since' => 'datetime', 'till' => 'datetime', 'sure_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Whatever ends an operation ends this too. The next patient must never write into this file. */
    public static function endAll(string $caseId, string $why, StaffMember $me, ?Carbon $at = null): void
    {
        self::query()->where('case_id', $caseId)->whereNull('till')->get()->each(fn (self $l) => $l->end($why, $me, $at));
    }

    public function end(string $why, StaffMember $me, ?Carbon $at = null): void
    {
        $till = $at === null || $at->isFuture() ? now() : $at;
        $this->update(['till' => $till->lt($this->since) ? $this->since : $till, 'ended' => $why, 'ended_by' => $me->id]);
    }
}
