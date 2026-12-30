<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the hospital says about one kind of operation. One person writes it, a doctor who did not write it signs, and then it stays.
 *
 * @property string $id
 * @property ?string $replaces_id
 * @property string $name
 * @property array{parts: list<array{key: string, title: string, words: string}>, questions: list<array{key: string, words: string, kind: string, tell: string}>, stops: list<array{key: string, words: string, minutes: int}>} $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class OperationSheet extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'operation_sheets';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['replaces_id', 'name', 'body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
