<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The patient lets a colleague read, until a day.
 *
 * @property string $id
 * @property string $room_id
 * @property string $staff_member_id
 * @property string $until_on
 * @property string $yes
 * @property ?Carbon $closed_at
 */
final class CounselDoor extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['room_id', 'staff_member_id', 'until_on', 'yes', 'opened_by', 'closed_at'];

    protected function casts(): array
    {
        return ['yes' => LockedByCentre::class, 'closed_at' => 'datetime'];
    }
}
