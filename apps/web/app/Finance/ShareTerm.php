<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a doctor and the centre agreed, from a day on. Never changed: a new line follows.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $from_on
 * @property array{basis: string, points: int, fixed: int, services: array<string, array{points?: int, cents?: int}>, words: string} $terms
 * @property string $made_by
 * @property Carbon $created_at
 */
final class ShareTerm extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['staff_member_id', 'from_on', 'terms', 'made_by'];

    protected function casts(): array
    {
        return ['from_on' => 'string', 'terms' => LockedByCentre::class];
    }
}
