<?php

declare(strict_types=1);

namespace App\Website;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One state of the public website. Only what HQ changed stands in it, the rest comes from packages/domain/website.json.
 *
 * @property string $id
 * @property int $number
 * @property array{order: list<string>, off: list<string>, tones: array<string, string>, words: array<string, string>, pictures: array<string, string>} $content
 * @property string $state draft, asked, live or old
 * @property string $made_by
 * @property string $made_name
 * @property ?string $agreed_name
 * @property ?string $note
 * @property ?Carbon $asked_at
 * @property ?Carbon $live_at
 */
final class WebsiteVersion extends Model
{
    use HasUuids;

    protected $fillable = ['number', 'content', 'state', 'made_by', 'made_name', 'agreed_name', 'note', 'asked_at', 'live_at'];

    protected function casts(): array
    {
        return ['content' => 'array', 'asked_at' => 'datetime', 'live_at' => 'datetime'];
    }
}
