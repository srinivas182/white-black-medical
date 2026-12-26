<?php

declare(strict_types=1);

namespace App\FirstWeeks;

use App\Centres\Centre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody of HQ shows a centre how it works. HQ reads this, so no name of the team and nothing about patients.
 *
 * @property string $id
 * @property string $for_centre_id
 * @property string $hq_member_id
 * @property string $trainer
 * @property string $kind
 * @property Carbon $starts_at
 * @property int $minutes
 * @property list<string> $topics
 * @property array<string, string> $results
 * @property ?int $people
 * @property string $state
 * @property ?string $note
 * @property string $key
 * @property-read Centre $centre
 */
final class Training extends Model
{
    use HasUuids;

    protected $fillable = ['for_centre_id', 'hq_member_id', 'trainer', 'kind', 'starts_at', 'minutes', 'topics', 'results', 'people', 'state', 'note', 'key'];

    protected $attributes = ['results' => '{}', 'state' => 'planned', 'people' => null, 'note' => null];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'topics' => 'array', 'results' => 'array', 'minutes' => 'integer', 'people' => 'integer'];
    }

    /** @return BelongsTo<Centre, $this> */
    public function centre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'for_centre_id');
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }
}
