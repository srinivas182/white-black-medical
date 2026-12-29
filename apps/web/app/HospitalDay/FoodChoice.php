<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What somebody eats at one meal. The newest line counts. Never changed.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $patient_id
 * @property string $key
 * @property string $day
 * @property string $meal_id
 * @property ?string $dish_id
 * @property ?string $made_by
 * @property Carbon $created_at
 */
final class FoodChoice extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'patient_id', 'key', 'day', 'meal_id', 'dish_id', 'made_by'];

    protected $attributes = ['dish_id' => null, 'made_by' => null];
}
