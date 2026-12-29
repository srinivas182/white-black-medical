<?php

declare(strict_types=1);

namespace App\EmergencyBoard;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A place in the emergency department.
 *
 * @property string $id
 * @property string $name
 * @property bool $many
 * @property int $place
 * @property string $made_by
 * @property ?Carbon $dirty_since
 * @property ?string $ready_by
 * @property ?Carbon $ready_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class ArrivalBay extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'arrival_bays';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['name', 'many', 'place', 'made_by', 'dirty_since', 'ready_by', 'ready_at', 'off_at'];

    protected $attributes = ['dirty_since' => null, 'ready_by' => null, 'ready_at' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['many' => 'boolean', 'place' => 'integer', 'dirty_since' => 'datetime', 'ready_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
