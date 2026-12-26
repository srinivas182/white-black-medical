<?php

declare(strict_types=1);

namespace App\Words;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who wrote or checked which text, and when. Nobody can change it later.
 *
 * @property string $lang
 * @property string $word_id
 * @property string $what
 * @property string $text
 * @property string $name
 * @property string $by
 * @property Carbon $created_at
 */
final class WordEvent extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['lang', 'word_id', 'what', 'text', 'name', 'by'];
}
