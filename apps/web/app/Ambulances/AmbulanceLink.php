<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A centre works with a service. It has seen the licence on paper.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property ?string $service_id
 * @property string $name
 * @property string $person
 * @property string $phone
 * @property string $licence_until
 * @property string $state invited, on or stopped
 * @property ?string $ended_by
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 */
final class AmbulanceLink extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ambulance_links';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'service_id', 'name', 'person', 'phone', 'licence_until', 'state', 'ended_by', 'ended_at'];

    protected $attributes = ['service_id' => null, 'state' => 'invited', 'ended_by' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['person' => LockedByCentre::class, 'phone' => LockedByCentre::class, 'ended_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
