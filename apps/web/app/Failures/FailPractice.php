<?php

declare(strict_types=1);

namespace App\Failures;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One practice of a plan, with a clock.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $places
 * @property list<string> $people
 * @property string $key
 * @property string $made_by
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property bool $stopped
 * @property ?string $words
 * @property Carbon $created_at
 * @property-read FailPlan $plan
 */
final class FailPractice extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['plan_id', 'places', 'people', 'key', 'made_by', 'ended_at', 'ended_by', 'stopped', 'words'];

    protected $attributes = ['ended_at' => null, 'ended_by' => null, 'stopped' => false, 'words' => null];

    protected function casts(): array
    {
        return ['people' => 'array', 'stopped' => 'boolean', 'words' => LockedByCentre::class, 'ended_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<FailPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(FailPlan::class, 'plan_id');
    }
}
