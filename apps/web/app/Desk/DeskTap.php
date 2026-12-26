<?php

declare(strict_types=1);

namespace App\Desk;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One tap from a desk without internet, after it came here. Nobody can change it.
 *
 * @property string $id
 * @property string $key
 * @property string $staff_member_id
 * @property string $kind
 * @property string $state done or by_hand
 * @property ?string $patient_id
 * @property ?string $visit_id
 * @property ?string $bill_id
 * @property ?string $words
 * @property Carbon $happened_at
 * @property Carbon $created_at
 */
final class DeskTap extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['key', 'staff_member_id', 'kind', 'state', 'patient_id', 'visit_id', 'bill_id', 'words', 'happened_at'];

    protected $attributes = ['patient_id' => null, 'visit_id' => null, 'bill_id' => null, 'words' => null];

    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'happened_at' => 'datetime'];
    }
}
