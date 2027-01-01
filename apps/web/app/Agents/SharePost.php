<?php

declare(strict_types=1);

namespace App\Agents;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A post of the library that HQ has written or changed. It counts when a second person has agreed.
 *
 * @property string $id
 * @property string $key
 * @property string $for
 * @property string $title
 * @property string $text
 * @property string $ask
 * @property string $tag
 * @property bool $hidden
 * @property string $state
 * @property string $made_id
 * @property string $made_by
 * @property ?string $agreed_by
 * @property Carbon $created_at
 */
final class SharePost extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'for', 'title', 'text', 'ask', 'tag', 'hidden', 'state', 'made_id', 'made_by', 'agreed_by'];

    protected $attributes = ['hidden' => false, 'agreed_by' => null];

    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }
}
