<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody explained the costs. Who, when, and what was said.
 *
 * @property string $id
 * @property string $stay_id
 * @property ?string $count_id
 * @property string $with_whom
 * @property string $words
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class CaseTalk extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'count_id', 'with_whom', 'words', 'made_by', 'key'];

    protected function casts(): array
    {
        return ['with_whom' => LockedByCentre::class, 'words' => LockedByCentre::class];
    }
}
