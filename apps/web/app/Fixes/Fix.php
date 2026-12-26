<?php

declare(strict_types=1);

namespace App\Fixes;

use App\Support\HelpRequest;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One thing to repair or to make better, however many people have asked for it.
 *
 * @property string $id
 * @property int $number
 * @property string $title
 * @property string $kind
 * @property string $harm
 * @property string $state
 * @property ?string $words
 * @property string $by
 * @property string $key
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Fix extends Model
{
    use HasUuids;

    public const array OPEN = ['new', 'doing'];

    protected $fillable = ['title', 'kind', 'harm', 'state', 'words', 'by', 'key', 'ended_at'];

    protected $attributes = ['state' => 'new', 'words' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }

    /** @return HasMany<HelpRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(HelpRequest::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }
}
