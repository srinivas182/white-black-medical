<?php

declare(strict_types=1);

namespace App\Wards;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What belongs to taking somebody in: first of a planned day, then of the stay.
 *
 * @property string $id
 * @property ?string $plan_id
 * @property ?string $stay_id
 * @property Carbon $created_at
 */
final class Admission extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['plan_id', 'stay_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
