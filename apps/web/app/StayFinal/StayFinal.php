<?php

declare(strict_types=1);

namespace App\StayFinal;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The bill of one stay, first as a draft. Written again, the old draft stays. Closed, it has a bill, and only the bill can be corrected.
 *
 * @phpstan-type Line array{item: string, name: string, unit: string, count: int, cents: int, found: int, why: string}
 * @phpstan-type Left array{key: string, name: string, count: int, unit: string, why: string}
 *
 * @property string $id
 * @property string $stay_id
 * @property ?string $list_id
 * @property list<Line> $lines
 * @property list<Left> $left_out
 * @property ?string $none_why Billed in another way, or not at all
 * @property ?string $words
 * @property int $total_cents
 * @property string $key
 * @property string $made_by
 * @property ?string $closed_by
 * @property ?Carbon $closed_at
 * @property ?string $bill_id
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class StayFinal extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'list_id', 'lines', 'left_out', 'none_why', 'words', 'total_cents', 'key', 'made_by', 'closed_by', 'closed_at', 'bill_id', 'off_at'];

    protected $attributes = ['list_id' => null, 'none_why' => null, 'words' => null, 'closed_by' => null, 'closed_at' => null, 'bill_id' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'left_out' => LockedByCentre::class, 'none_why' => LockedByCentre::class, 'words' => LockedByCentre::class, 'total_cents' => 'integer', 'closed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
