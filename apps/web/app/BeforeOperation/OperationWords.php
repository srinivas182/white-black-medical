<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The same sheet in another language. No patient sees it before somebody else, who speaks it, has compared both.
 *
 * @property string $id
 * @property string $sheet_id
 * @property string $lang
 * @property array{name: string, parts: array<string, array{title: string, words: string}>, questions: array<string, string>, stops: array<string, string>} $body
 * @property string $made_by
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class OperationWords extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'operation_words';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['sheet_id', 'lang', 'body', 'made_by', 'checked_by', 'checked_at', 'off_at'];

    protected $attributes = ['checked_by' => null, 'checked_at' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'checked_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
