<?php

declare(strict_types=1);

namespace App\Failures;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who does what when something fails. Written by the hospital, counts after the yes of a second person. The newest agreed one counts.
 *
 * @phpstan-type Step array{key: string, words: string, who: string, minutes: ?int}
 *
 * @property string $id
 * @property string $kind power, network or server
 * @property list<Step> $steps
 * @property int $days
 * @property string $words
 * @property string $key
 * @property string $made_by
 * @property string $state waits, agreed or no
 * @property ?string $answered_by
 * @property ?Carbon $answered_at
 * @property ?string $no_words
 * @property Carbon $created_at
 */
final class FailPlan extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'steps', 'days', 'words', 'key', 'made_by', 'state', 'answered_by', 'answered_at', 'no_words'];

    protected $attributes = ['state' => 'waits', 'answered_by' => null, 'answered_at' => null, 'no_words' => null];

    protected function casts(): array
    {
        return ['steps' => LockedByCentre::class, 'days' => 'integer', 'words' => LockedByCentre::class, 'no_words' => LockedByCentre::class, 'answered_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
