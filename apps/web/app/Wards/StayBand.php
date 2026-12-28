<?php

declare(strict_types=1);

namespace App\Wards;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The band at the wrist. There is none without a check. A new one ends the old one.
 *
 * @property string $id
 * @property string $stay_id
 * @property string $check_id
 * @property bool $known
 * @property string $code
 * @property string $made_by
 * @property Carbon $created_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by
 * @property ?string $end_words
 */
final class StayBand extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['stay_id', 'check_id', 'known', 'code', 'made_by', 'ended_at', 'ended_by', 'end_words'];

    protected function casts(): array
    {
        return ['known' => 'boolean', 'ended_at' => 'datetime', 'end_words' => LockedByCentre::class];
    }
}
