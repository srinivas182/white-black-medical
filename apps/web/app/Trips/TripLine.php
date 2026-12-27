<?php

declare(strict_types=1);

namespace App\Trips;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One tap of the crew, with the time of the tap. Never changed.
 *
 * @property int $id
 * @property string $trip_id
 * @property string $key
 * @property string $kind tap, values, words, card, who, to, undo, handed or end
 * @property ?string $mark
 * @property array<string, mixed> $body
 * @property bool $late
 * @property string $made_by
 * @property Carbon $at
 * @property Carbon $created_at
 */
final class TripLine extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['trip_id', 'key', 'kind', 'mark', 'body', 'late', 'made_by', 'at'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'late' => 'boolean', 'at' => 'datetime'];
    }
}
