<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who opens patients of which ward. The hospital writes it, we have no rule. The newest line counts.
 *
 * @property int $id
 * @property bool $on
 * @property int $before_minutes
 * @property int $after_minutes
 * @property int $open_minutes
 * @property list<string> $always Roles that see every ward
 * @property string $words Who decided it
 * @property string $made_by
 * @property Carbon $created_at
 */
final class WardAccessRule extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['on', 'before_minutes', 'after_minutes', 'open_minutes', 'always', 'words', 'made_by'];

    protected function casts(): array
    {
        return ['on' => 'boolean', 'before_minutes' => 'integer', 'after_minutes' => 'integer', 'open_minutes' => 'integer', 'always' => 'array', 'words' => LockedByCentre::class];
    }
}
