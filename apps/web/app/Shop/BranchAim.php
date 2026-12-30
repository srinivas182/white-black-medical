<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a vendor has agreed with one of its branches, from a month on. A line is only added.
 *
 * @property string $id
 * @property string $branch_id
 * @property string $from_month
 * @property int $fee_cents For each order that has arrived
 * @property int $target Orders in a month
 * @property string $made_by
 * @property Carbon $created_at
 */
final class BranchAim extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['branch_id', 'from_month', 'fee_cents', 'target', 'made_by'];

    protected function casts(): array
    {
        return ['from_month' => 'string', 'fee_cents' => 'integer', 'target' => 'integer', 'created_at' => 'datetime'];
    }
}
