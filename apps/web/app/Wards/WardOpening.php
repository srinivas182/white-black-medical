<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody opened a patient of another ward, and said why. Nobody can change it.
 *
 * @property string $id
 * @property string $patient_id
 * @property ?string $ward_id
 * @property string $staff_member_id
 * @property string $why
 * @property Carbon $until_at
 * @property Carbon $created_at
 */
final class WardOpening extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['patient_id', 'ward_id', 'staff_member_id', 'why', 'until_at'];

    protected function casts(): array
    {
        return ['why' => LockedByCentre::class, 'until_at' => 'datetime'];
    }
}
