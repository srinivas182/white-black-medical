<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A few minutes together, each day. It says what was said, and never by whom.
 *
 * @property string $id
 * @property string $pilot_id
 * @property string $day
 * @property list<string> $people
 * @property list<array{key: string, kind: string, words: string}> $points
 * @property string $go on or pause
 * @property ?string $words
 * @property int $seconds
 * @property string $key
 * @property string $made_by
 * @property Carbon $created_at
 */
final class PilotTalk extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['pilot_id', 'day', 'people', 'points', 'go', 'words', 'seconds', 'key', 'made_by'];

    protected function casts(): array
    {
        return ['people' => 'array', 'points' => LockedByCentre::class, 'words' => LockedByCentre::class, 'seconds' => 'integer', 'created_at' => 'datetime'];
    }
}
