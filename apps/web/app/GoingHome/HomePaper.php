<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The page of one patient. Until a doctor has signed it, nobody at home sees it. After that only a new version changes it.
 *
 * @phpstan-import-type Line from HomeText
 *
 * @property string $id
 * @property string $stay_id
 * @property ?string $sheet_id
 * @property string $key
 * @property list<Line> $lines
 * @property ?string $asks_until
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class HomePaper extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'sheet_id', 'key', 'lines', 'asks_until', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['sheet_id' => null, 'asks_until' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['lines' => LockedByCentre::class, 'asks_until' => 'string', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
