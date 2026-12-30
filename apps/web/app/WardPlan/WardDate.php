<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The day of a ward. A move is a new line with a reason.
 *
 * @property int $id
 * @property string $ward_id
 * @property ?string $goes_on
 * @property ?string $doctor_id
 * @property ?string $nurse_id
 * @property ?string $why
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WardDate extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'ward_dates';

    protected $fillable = ['ward_id', 'goes_on', 'doctor_id', 'nurse_id', 'why', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
