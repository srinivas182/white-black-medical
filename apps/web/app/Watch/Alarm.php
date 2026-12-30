<?php

declare(strict_types=1);

namespace App\Watch;

use App\Identity\HqMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something is broken, or was.
 *
 * @property string $id
 * @property string $kind
 * @property string $about
 * @property string $level now: day and night. day: only in the daytime
 * @property string $words
 * @property int $step
 * @property ?Carbon $called_at
 * @property ?string $taken_by
 * @property ?Carbon $taken_at
 * @property ?Carbon $ended_at
 * @property ?string $lesson
 * @property Carbon $created_at
 * @property-read ?HqMember $taker
 */
final class Alarm extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    /** A hospital called. People say when it is over, not the program. */
    public const array CALLS = ['hospital', 'practice'];

    protected $fillable = ['kind', 'about', 'level', 'words', 'step', 'called_at', 'taken_by', 'taken_at', 'ended_at', 'lesson', 'created_at'];

    protected $attributes = ['about' => '', 'step' => 0, 'called_at' => null, 'taken_by' => null, 'taken_at' => null, 'ended_at' => null, 'lesson' => null];

    protected function casts(): array
    {
        return ['step' => 'integer', 'called_at' => 'datetime', 'taken_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<HqMember, $this> Also somebody who has left HQ */
    public function taker(): BelongsTo
    {
        return $this->belongsTo(HqMember::class, 'taken_by')->withoutGlobalScope('working');
    }

    /** @return Builder<self> Over, it woke somebody, and nobody has said what it was */
    public static function toExplain(): Builder
    {
        return self::query()->where('level', 'now')->where('kind', '<>', 'test')->whereNotNull('ended_at')->whereNull('lesson')->where('ended_at', '>', now()->subDays(30));
    }
}
