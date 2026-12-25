<?php

declare(strict_types=1);

namespace App\Safety;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One centre that got a notice. Always start with ofCentre(), or with the notice.
 *
 * @property string $id
 * @property string $notice_id
 * @property string $for_centre_id
 * @property ?int $bought
 * @property bool $certain
 * @property ?Carbon $seen_at
 * @property ?Carbon $done_at
 * @property ?int $found
 * @property-read SafetyNotice $notice
 */
final class NoticeCentre extends Model
{
    use HasUuids;

    protected $fillable = ['notice_id', 'for_centre_id', 'bought', 'certain', 'seen_at', 'done_at', 'found'];

    protected $attributes = ['bought' => null, 'certain' => true, 'seen_at' => null, 'done_at' => null, 'found' => null];

    protected function casts(): array
    {
        return ['bought' => 'integer', 'certain' => 'boolean', 'found' => 'integer', 'seen_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /** @return Builder<self> */
    public static function ofCentre(string $centreId): Builder
    {
        return self::query()->where('for_centre_id', $centreId);
    }

    /** @return BelongsTo<SafetyNotice, $this> */
    public function notice(): BelongsTo
    {
        return $this->belongsTo(SafetyNotice::class, 'notice_id');
    }
}
