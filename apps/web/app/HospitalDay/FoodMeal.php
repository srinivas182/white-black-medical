<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A meal of the day, and until when a patient can choose.
 *
 * @property string $id
 * @property string $name
 * @property string $at
 * @property string $until
 * @property bool $day_before
 * @property bool $active
 * @property string $made_by
 * @property Carbon $created_at
 */
final class FoodMeal extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['name', 'at', 'until', 'day_before', 'active', 'made_by'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'day_before' => 'boolean'];
    }
}
