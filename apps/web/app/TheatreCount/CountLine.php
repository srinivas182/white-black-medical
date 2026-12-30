<?php

declare(strict_types=1);

namespace App\TheatreCount;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One line of the count of an operation. Never changed.
 *
 * @property int $id
 * @property string $key
 * @property string $case_id
 * @property 'in'|'undo'|'count'|'settle'|'without'|'team'|'nosample' $kind
 * @property array<string, mixed> $body
 * @property string $staff_id
 * @property ?string $second_id
 * @property Carbon $created_at
 */
final class CountLine extends Model
{
    use BelongsToCentre;

    protected $table = 'theatre_counts';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'case_id', 'kind', 'body', 'staff_id', 'second_id'];

    protected $attributes = ['second_id' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'created_at' => 'datetime'];
    }

    /** @return Collection<int, self> In the order in which they were written */
    public static function of(string $caseId): Collection
    {
        return self::query()->where('case_id', $caseId)->orderBy('id')->get()->toBase();
    }
}
