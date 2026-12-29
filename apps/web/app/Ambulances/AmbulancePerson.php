<?php

declare(strict_types=1);

namespace App\Ambulances;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody of a service. The control room sees all trips, a crew only its own one.
 *
 * @property string $id
 * @property string $service_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $role room or crew
 * @property ?string $team_id
 * @property string $state invited, active or stopped
 * @property Carbon $invited_at
 */
final class AmbulancePerson extends Model
{
    use HasUuids;

    protected $table = 'ambulance_people';

    protected $fillable = ['service_id', 'account_id', 'name', 'phone', 'role', 'team_id', 'state', 'invited_at'];

    protected $attributes = ['team_id' => null];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'invited_at' => 'datetime'];
    }

    public function room(): bool
    {
        return $this->role === 'room';
    }

    public function mayEnter(int $days): bool
    {
        return $this->state === 'active' || ($this->state === 'invited' && $this->invited_at->copy()->addDays($days)->isFuture());
    }
}
