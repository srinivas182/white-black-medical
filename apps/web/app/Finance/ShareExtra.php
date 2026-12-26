<?php

declare(strict_types=1);

namespace App\Finance;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An amount next to the share, such as a correction of a closed month. Never changed.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $month
 * @property array{cents: int, words: string} $body
 * @property ?string $undoes_id
 * @property string $made_by
 */
final class ShareExtra extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['staff_member_id', 'month', 'body', 'undoes_id', 'made_by', 'key'];

    protected $attributes = ['undoes_id' => null];

    protected function casts(): array
    {
        return ['month' => 'string', 'body' => LockedByCentre::class];
    }
}
