<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cash put into a drawer or taken out without a bill, such as change from the bank or milk for the kitchen. Never changed.
 *
 * @property string $id
 * @property string $drawer_id
 * @property int $amount_cents
 * @property string $reason
 * @property string $moved_by
 * @property Carbon $created_at
 */
final class DrawerMove extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['drawer_id', 'amount_cents', 'reason', 'key', 'moved_by'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'reason' => LockedByCentre::class];
    }
}
