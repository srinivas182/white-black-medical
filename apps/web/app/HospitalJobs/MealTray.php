<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who got the tray, and who did not. The newest line counts.
 *
 * @property int $id
 * @property string $stay_id
 * @property string $day
 * @property string $meal_id
 * @property 'brought'|'left' $kind
 * @property ?string $why
 * @property bool $asked
 * @property string $made_by
 * @property Carbon $created_at
 */
final class MealTray extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'day', 'meal_id', 'kind', 'why', 'asked', 'key', 'made_by'];

    protected $attributes = ['why' => null, 'asked' => false];

    protected function casts(): array
    {
        return ['asked' => 'boolean', 'created_at' => 'datetime'];
    }
}
