<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * This bill belongs to this stay. A person said so.
 *
 * @property string $id
 * @property string $plan_id
 * @property string $bill_id
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayBill extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['plan_id', 'bill_id', 'made_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
