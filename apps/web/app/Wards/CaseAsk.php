<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A medical aid is asked for more days. The answer stands in StayPermission.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $kind more or again
 * @property string $way phone, portal, letter or mail
 * @property string $until_day
 * @property ?string $with_whom
 * @property ?string $number
 * @property string $words
 * @property ?int $permission_id
 * @property ?Carbon $answered_at
 * @property ?string $next_words
 * @property ?string $next_day
 * @property ?Carbon $off_at
 * @property ?string $off_words
 * @property string $made_by
 * @property string $key
 * @property Carbon $created_at
 */
final class CaseAsk extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'kind', 'way', 'until_day', 'with_whom', 'number', 'words', 'permission_id', 'answered_at', 'next_words', 'next_day', 'off_at', 'off_words', 'made_by', 'key'];

    protected $attributes = ['permission_id' => null, 'answered_at' => null, 'next_words' => null, 'next_day' => null, 'off_at' => null, 'off_words' => null];

    protected function casts(): array
    {
        return ['until_day' => 'string', 'next_day' => 'string', 'permission_id' => 'integer', 'answered_at' => 'datetime', 'off_at' => 'datetime', 'with_whom' => LockedByCentre::class, 'number' => LockedByCentre::class, 'words' => LockedByCentre::class, 'next_words' => LockedByCentre::class, 'off_words' => LockedByCentre::class];
    }
}
