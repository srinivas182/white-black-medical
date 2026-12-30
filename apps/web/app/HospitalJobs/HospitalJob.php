<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody asks. What happens to it stands in its lines.
 *
 * @property string $id
 * @property string $kind_id
 * @property ?string $stay_id
 * @property string $place
 * @property string $goal
 * @property ?string $needs
 * @property bool $first
 * @property ?Carbon $at
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 * @property Collection<int, JobLine> $lines
 * @property JobKind $kind
 */
final class HospitalJob extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind_id', 'stay_id', 'place', 'goal', 'needs', 'first', 'at', 'key', 'made_by'];

    protected $attributes = ['stay_id' => null, 'needs' => null, 'at' => null];

    protected function casts(): array
    {
        return ['needs' => LockedByCentre::class, 'first' => 'boolean', 'at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return HasMany<JobLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JobLine::class, 'job_id')->orderBy('id');
    }

    /** @return BelongsTo<JobKind, $this> */
    public function kind(): BelongsTo
    {
        return $this->belongsTo(JobKind::class, 'kind_id');
    }

    /** @return 'open'|'taken'|'going'|'done'|'off' */
    public function state(): string
    {
        return match ($this->lines->last()?->kind) {
            'take' => 'taken', 'begin' => 'going', 'done' => 'done', 'off' => 'off', default => 'open'
        };
    }

    /** Who does it now. */
    public function by(): ?string
    {
        return in_array($this->state(), ['taken', 'going'], true) ? $this->lines->last()?->made_by : null;
    }

    /** Since when it waits. A planned one waits from its hour on. */
    public function since(): Carbon
    {
        return $this->at !== null && $this->at->gt($this->created_at) ? $this->at : $this->created_at;
    }
}
