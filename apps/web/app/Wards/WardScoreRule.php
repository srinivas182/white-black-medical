<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A warning score as the hospital wrote it, signed by its clinical lead. The numbers are never ours. A signed one is never changed.
 *
 * @property string $id
 * @property ?string $replaces_id
 * @property string $name
 * @property string $source
 * @property int $from_age
 * @property ?int $to_age
 * @property bool $pregnant
 * @property array<string, list<array{to: int|float|null, points: int}>|array<string, int>> $parts
 * @property list<array{from: int, one: ?int, again: int, call: string, words: string}> $steps
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?string $signed_as
 * @property ?Carbon $signed_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class WardScoreRule extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['replaces_id', 'name', 'source', 'from_age', 'to_age', 'pregnant', 'parts', 'steps', 'made_by', 'signed_by', 'signed_as', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['signed_at' => null, 'signed_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['parts' => 'array', 'steps' => 'array', 'pregnant' => 'boolean', 'from_age' => 'integer', 'to_age' => 'integer', 'signed_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
