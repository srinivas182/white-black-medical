<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One message of a question. Never changed.
 *
 * @property int $id
 * @property string $request_id
 * @property bool $from_hq
 * @property string $author
 * @property string $words
 * @property Carbon $created_at
 */
final class HelpMessage extends Model
{
    public const null UPDATED_AT = null;

    protected $fillable = ['request_id', 'from_hq', 'author', 'words'];

    protected function casts(): array
    {
        return ['from_hq' => 'boolean', 'author' => 'encrypted', 'words' => 'encrypted'];
    }
}
