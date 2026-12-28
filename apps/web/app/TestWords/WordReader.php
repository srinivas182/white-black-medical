<?php

declare(strict_types=1);

namespace App\TestWords;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A doctor or a native speaker who reads our texts, with a link of the own and without an account.
 *
 * @property string $id
 * @property string $kind doctor or speaker
 * @property ?string $lang
 * @property string $name
 * @property ?string $number
 * @property ?string $looked_up_on
 * @property bool $test
 * @property string $link_print
 * @property string $code_print
 * @property int $tries
 * @property string $until
 * @property ?Carbon $last_at
 * @property ?Carbon $stopped_at
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WordReader extends Model
{
    use HasUuids;

    protected $table = 'word_readers';

    protected $fillable = ['kind', 'lang', 'name', 'number', 'looked_up_on', 'test', 'link_print', 'code_print', 'tries', 'until', 'last_at', 'stopped_at', 'made_by'];

    protected $attributes = ['tries' => 0];

    protected $hidden = ['link_print', 'code_print'];

    protected function casts(): array
    {
        return ['test' => 'boolean', 'tries' => 'integer', 'last_at' => 'datetime', 'stopped_at' => 'datetime'];
    }
}
