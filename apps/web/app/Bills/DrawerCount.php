<?php

declare(strict_types=1);

namespace App\Bills;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One count of a drawer. A second count is a second line, so everybody sees that it was counted again.
 *
 * @property string $id
 * @property string $drawer_id
 * @property array<int, int> $pieces
 * @property int $total_cents
 * @property int $expected_cents
 * @property string $counted_by
 * @property Carbon $created_at
 */
final class DrawerCount extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['drawer_id', 'pieces', 'total_cents', 'expected_cents', 'key', 'counted_by'];

    protected function casts(): array
    {
        return ['pieces' => 'array', 'total_cents' => 'integer', 'expected_cents' => 'integer'];
    }
}
