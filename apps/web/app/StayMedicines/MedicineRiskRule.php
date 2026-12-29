<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who has to be looked at first, as the hospital wrote it and a second person signed it. The points are never ours.
 *
 * @property string $id
 * @property ?string $replaces_id
 * @property string $name
 * @property string $source
 * @property list<array{kind: string, points: int, from: ?int, words: list<string>}> $parts
 * @property int $first_from
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?string $signed_as
 * @property ?Carbon $signed_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class MedicineRiskRule extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['replaces_id', 'name', 'source', 'parts', 'first_from', 'made_by', 'signed_by', 'signed_as', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['replaces_id' => null, 'signed_by' => null, 'signed_as' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['parts' => 'array', 'first_from' => 'integer', 'signed_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
