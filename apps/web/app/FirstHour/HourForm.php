<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A set of things to do, or the fixed order of a handover. The hospital writes it, a doctor who did not write it signs. Signed once it never changes.
 *
 * @property string $id
 * @property string $kind set, handover or sort
 * @property ?string $replaces_id
 * @property string $name
 * @property list<array{key: string, kind: string, words: string, minutes: ?int, help: string, must: bool, again?: ?int}> $lines
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class HourForm extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'hour_forms';

    protected $fillable = ['kind', 'replaces_id', 'name', 'lines', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
