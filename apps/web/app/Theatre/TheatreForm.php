<?php

declare(strict_types=1);

namespace App\Theatre;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the hospital has written: the words of a consent in one language, or its own safety check.
 *
 * @property string $id
 * @property 'consent'|'check' $kind
 * @property string $lang
 * @property ?string $replaces_id
 * @property array<string, mixed> $body For a consent: words. For a check: the lines of each moment
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class TheatreForm extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'theatre_forms';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'lang', 'replaces_id', 'body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return list<array{key: string, words: string, want: bool, na: bool}> */
    public function lines(string $moment): array
    {
        return $this->body['moments'][$moment] ?? [];
    }
}
