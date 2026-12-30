<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\Ability;
use App\OwnStart\TryingGate;
use App\Packages\Modules;
use App\Security\LockedByCentre;
use App\Start\PracticeGate;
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
 * @property ?Carbon $invited_at
 * @property Carbon $created_at
 */
final class StaffMember extends Model
{
    use BelongsToCentre, HasUuids;

    public const int INVITATION_DAYS = 7;

    protected $fillable = ['account_id', 'name', 'phone', 'roles', 'status', 'first_opened_at', 'invited_at'];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'roles' => 'array', 'first_opened_at' => 'datetime', 'invited_at' => 'datetime'];
    }

    public function may(Ability $ability): bool
    {
        $module = $ability->module();

        return $ability->allowed($this->roles) && ! app(PracticeGate::class)->closes($ability) && ! app(TryingGate::class)->closes($ability) && ($module === null || app(Modules::class)->open($module));
    }

    /** An invitation works for seven days. Null: this person is not waiting. */
    public function invitationEnds(): ?Carbon
    {
        return $this->status === 'invited' ? ($this->invited_at ?? $this->created_at)->copy()->addDays(self::INVITATION_DAYS) : null;
    }

    public function mayEnter(): bool
    {
        return $this->status === 'active' || (bool) $this->invitationEnds()?->isFuture();
    }

    public function isOwner(): bool
    {
        return in_array('centre-owner', $this->roles, true);
    }
}
