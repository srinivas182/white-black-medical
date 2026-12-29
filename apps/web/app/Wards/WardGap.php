<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A time in which a ward worked on paper. It ends when all is typed in and a second person has looked.
 *
 * @property string $id
 * @property string $ward_id
 * @property Carbon $from_at
 * @property Carbon $until_at
 * @property string $why network, power, program or other
 * @property ?string $words
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?string $lesson
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class WardGap extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['ward_id', 'from_at', 'until_at', 'why', 'words', 'checked_by', 'checked_at', 'lesson', 'made_by', 'key'];

    protected $attributes = ['words' => null, 'checked_by' => null, 'checked_at' => null, 'lesson' => null];

    protected function casts(): array
    {
        return ['from_at' => 'datetime', 'until_at' => 'datetime', 'checked_at' => 'datetime', 'words' => LockedByCentre::class, 'lesson' => LockedByCentre::class];
    }
}
