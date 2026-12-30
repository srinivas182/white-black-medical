<?php

declare(strict_types=1);

namespace App\SafetyReview;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One thing that is not safe enough. Never changed: what happened to it stands in its lines.
 *
 * @property string $id
 * @property int $number
 * @property ?string $review_id Null: we found it ourselves
 * @property string $key
 * @property 'care'|'security' $kind
 * @property string $area
 * @property 'serious'|'middle'|'small' $weight
 * @property string $title
 * @property string $words
 * @property ?int $threat
 * @property ?string $made_by
 * @property string $made_name
 * @property Carbon $created_at
 */
final class ReviewPoint extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['review_id', 'key', 'kind', 'area', 'weight', 'title', 'words', 'threat', 'made_by', 'made_name'];

    protected $attributes = ['review_id' => null, 'threat' => null, 'made_by' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'threat' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return HasMany<ReviewLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReviewLine::class, 'point_id')->orderBy('id');
    }

    /** @return 'open'|'fixed'|'closed'|'kept' */
    public function state(string $today): string
    {
        $last = $this->lines->last();

        return match ($last?->kind) {
            'fixed' => 'fixed', 'good' => 'closed',
            // The time to live with it is over, so it is open again.
            'keep' => $last->until !== null && $last->until >= $today ? 'kept' : 'open',
            default => 'open',
        };
    }
}
