<?php

declare(strict_types=1);

namespace App\Ambulances;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A service that drives for many centres. It keeps its own teams and people.
 *
 * @property string $id
 * @property string $name
 * @property string $phone
 * @property Carbon $created_at
 */
final class AmbulanceService extends Model
{
    use HasUuids;

    protected $table = 'ambulance_services';

    protected $fillable = ['name', 'phone'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
