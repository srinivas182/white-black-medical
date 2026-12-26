<?php

declare(strict_types=1);

namespace App\Words;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One text of ours in another language.
 *
 * @property string $id
 * @property string $lang
 * @property string $word_id
 * @property string $en
 * @property string $text
 * @property string $state draft, half or checked
 * @property string $by
 * @property string $second
 * @property ?Carbon $checked_at
 * @property string $written_by
 * @property int $version
 */
final class WordText extends Model
{
    use HasUuids;

    protected $fillable = ['lang', 'word_id', 'en', 'text', 'state', 'by', 'second', 'checked_at', 'written_by', 'version'];

    protected $attributes = ['state' => 'draft', 'by' => '', 'second' => '', 'checked_at' => null, 'version' => 1];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'version' => 'integer'];
    }
}
