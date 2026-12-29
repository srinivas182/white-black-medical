<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A door where patients are fetched or brought.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $name
 * @property string $address
 * @property ?float $lat
 * @property ?float $long
 * @property ?string $off_by
 * @property ?Carbon $off_at
 */
final class AmbulancePlace extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'ambulance_places';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'name', 'address', 'lat', 'long', 'off_by', 'off_at'];

    protected $attributes = ['lat' => null, 'long' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['lat' => 'float', 'long' => 'float', 'off_at' => 'datetime'];
    }
}
