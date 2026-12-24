<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\Ability;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $centre_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property list<string> $roles
 * @property string $status invited, active or stopped
 * @property ?Carbon $first_opened_at
 */
final class StaffMember extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['account_id', 'name', 'phone', 'roles', 'status', 'first_opened_at'];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'roles' => 'array', 'first_opened_at' => 'datetime'];
    }

    public function may(Ability $ability): bool
    {
        return $ability->allowed($this->roles);
    }

    public function isOwner(): bool
    {
        return in_array('centre-owner', $this->roles, true);
    }
}
