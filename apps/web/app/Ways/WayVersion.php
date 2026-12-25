<?php

declare(strict_types=1);

namespace App\Ways;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Once in use, never changed: a visit has to be readable the way it was.
 *
 * @phpstan-type Step array{id: string, key: ?string, title: string, note: string, part: string, who: string, must: bool, sign: bool, minutes: ?int, place: bool, photo: string}
 *
 * @property string $id
 * @property string $way_id
 * @property int $number
 * @property string $state draft, asked, live or old
 * @property list<string> $services
 * @property list<Step> $steps
 * @property string $made_by
 * @property ?string $agreed_by
 * @property ?string $answer
 * @property ?Carbon $began_at
 * @property ?Carbon $ended_at
 * @property Carbon $updated_at
 * @property-read Way $way
 */
final class WayVersion extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['way_id', 'number', 'state', 'services', 'steps', 'made_by', 'agreed_by', 'answer', 'began_at', 'ended_at'];

    protected $attributes = ['state' => 'draft', 'services' => '[]', 'agreed_by' => null, 'answer' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'services' => 'array', 'steps' => 'array', 'began_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Way, $this> */
    public function way(): BelongsTo
    {
        return $this->belongsTo(Way::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, ['draft', 'asked'], true);
    }
}
