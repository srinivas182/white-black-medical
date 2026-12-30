<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The day of a department. A move is a new line with a reason.
 *
 * @property int $id
 * @property 'theatre'|'emergency' $department
 * @property ?string $goes_on
 * @property ?string $doctor_id
 * @property ?string $nurse_id
 * @property ?string $why
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StartDate extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $table = 'start_dates';

    protected $fillable = ['department', 'goes_on', 'doctor_id', 'nurse_id', 'why', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
