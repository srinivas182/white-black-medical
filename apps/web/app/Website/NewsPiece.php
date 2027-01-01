<?php

declare(strict_types=1);

namespace App\Website;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One piece of news of the public website.
 *
 * @property string $id
 * @property string $slug
 * @property string $title
 * @property string $text
 * @property string $body
 * @property string $topic
 * @property string $page
 * @property ?string $idea
 * @property ?string $picture
 * @property ?Carbon $day
 * @property string $state draft, asked or agreed
 * @property string $made_by
 * @property string $made_name
 * @property ?string $agreed_name
 * @property ?string $note
 */
final class NewsPiece extends Model
{
    use HasUuids;

    protected $table = 'website_news';

    protected $fillable = ['slug', 'title', 'text', 'body', 'topic', 'page', 'idea', 'picture', 'day', 'state', 'made_by', 'made_name', 'agreed_name', 'note'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }
}
