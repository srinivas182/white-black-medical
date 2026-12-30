<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The bill of one stay as the other system has it. Typed again, the newest one counts, and the old one stays.
 *
 * @phpstan-type SideLine array{words: string, count: ?int, cents: int, item: ?string}
 *
 * @property string $id
 * @property string $stay_id
 * @property list<SideLine> $lines
 * @property int $total_cents
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BillSide extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'lines', 'total_cents', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'total_cents' => 'integer', 'created_at' => 'datetime'];
    }
}
