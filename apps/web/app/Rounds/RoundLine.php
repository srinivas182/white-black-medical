<?php

declare(strict_types=1);

namespace App\Rounds;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the health worker tapped at the door. Never changed: the last one counts.
 *
 * @property string $id
 * @property string $round_id
 * @property array{state: string, tasks: array<string, string>, words: string, need: string} $body
 * @property string $made_by
 * @property string $key
 * @property Carbon $at
 */
final class RoundLine extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['round_id', 'body', 'made_by', 'key', 'at'];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'at' => 'datetime'];
    }
}
