<?php

declare(strict_types=1);

namespace App\SafetyReview;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened to one point. Nobody can change it.
 *
 * @property int $id
 * @property string $point_id
 * @property string $key
 * @property 'fixed'|'good'|'back'|'keep' $kind
 * @property string $words
 * @property ?string $proof
 * @property ?string $until
 * @property ?string $review_id
 * @property ?string $made_by
 * @property string $made_name
 * @property Carbon $created_at
 */
final class ReviewLine extends Model
{
    public const ?string UPDATED_AT = null;

    protected $fillable = ['point_id', 'key', 'kind', 'words', 'proof', 'until', 'review_id', 'made_by', 'made_name'];

    protected $attributes = ['proof' => null, 'until' => null, 'review_id' => null, 'made_by' => null];

    protected function casts(): array
    {
        return ['until' => 'string', 'created_at' => 'datetime'];
    }
}
