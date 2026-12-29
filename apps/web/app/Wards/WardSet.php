<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Things that belong together, written by the hospital and signed by a doctor. Signed once it never changes: a change is a new version.
 *
 * @property string $id
 * @property ?string $replaces_id
 * @property string $name
 * @property list<array{key: string, kind: string, words: string, test: ?string, due: string}> $lines
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class WardSet extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['replaces_id', 'name', 'lines', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
