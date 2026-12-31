<?php

declare(strict_types=1);

namespace App\Library;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Things from the shelf that fit together for a centre that begins. What was agreed never changes: a better one is made anew.
 *
 * @property string $id
 * @property string $country
 * @property string $title
 * @property string $about
 * @property list<string> $packages
 * @property list<string> $items
 * @property string $made_id
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?string $yes_by
 * @property ?Carbon $yes_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property ?string $off_why
 */
final class StarterSet extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['country', 'title', 'about', 'packages', 'items', 'made_id', 'made_by', 'yes_id', 'yes_by', 'yes_at', 'off_at', 'off_by', 'off_why'];

    protected $attributes = ['yes_id' => null, 'yes_by' => null, 'yes_at' => null, 'off_at' => null, 'off_by' => null, 'off_why' => null];

    protected function casts(): array
    {
        return ['packages' => 'array', 'items' => 'array', 'created_at' => 'datetime', 'yes_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
