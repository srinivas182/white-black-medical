<?php

declare(strict_types=1);

namespace App\TheatrePlan;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A room of the theatre, or a tool of which there is only one.
 *
 * @property string $id
 * @property 'room'|'tool' $kind
 * @property string $name
 * @property int $minutes
 * @property string $made_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class TheatrePlace extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'name', 'minutes', 'made_by', 'off_at'];

    protected $attributes = ['minutes' => 0, 'off_at' => null];

    protected function casts(): array
    {
        return ['minutes' => 'integer', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
