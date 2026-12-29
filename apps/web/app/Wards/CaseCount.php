<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a stay costs until now, and most likely until its end. The prices are written down as they were.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $list_id
 * @property string $day
 * @property ?string $end_day
 * @property list<array{name: string, unit: string, count: int, cents: int}> $now_lines
 * @property null|list<array{name: string, unit: string, count: int, cents: int}> $end_lines
 * @property int $now_cents
 * @property ?int $end_cents
 * @property int $least_cents
 * @property int $most_cents
 * @property ?string $words
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class CaseCount extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'list_id', 'day', 'end_day', 'now_lines', 'end_lines', 'now_cents', 'end_cents', 'least_cents', 'most_cents', 'words', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['day' => 'string', 'end_day' => 'string', 'now_lines' => LockedByCentre::class, 'end_lines' => LockedByCentre::class, 'words' => LockedByCentre::class, 'now_cents' => 'integer', 'end_cents' => 'integer', 'least_cents' => 'integer', 'most_cents' => 'integer'];
    }
}
