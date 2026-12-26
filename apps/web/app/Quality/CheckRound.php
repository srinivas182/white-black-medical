<?php

declare(strict_types=1);

namespace App\Quality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One round, as it was. Nobody can change it, and nobody who was watched stands in it.
 *
 * @property string $id
 * @property string $list_id
 * @property string $place
 * @property list<array{key: string, text: string, answer?: string, seen?: int, good?: int}> $answers
 * @property ?string $words
 * @property int $good
 * @property int $seen
 * @property string $done_by
 * @property Carbon $created_at
 */
final class CheckRound extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $table = 'quality_rounds';

    protected $fillable = ['list_id', 'place', 'answers', 'words', 'good', 'seen', 'done_by', 'key'];

    protected $attributes = ['words' => null];

    protected function casts(): array
    {
        return ['answers' => 'array', 'words' => LockedByCentre::class, 'good' => 'integer', 'seen' => 'integer'];
    }
}
