<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Cash that left the safe or came into it, next to what the drawers bring. Never changed.
 *
 * @property string $id
 * @property string $kind bank, out, in, count or undo
 * @property int $amount_cents
 * @property ?string $note
 * @property ?string $undoes_id
 * @property string $day
 * @property string $moved_by
 * @property Carbon $created_at
 * @property ?BankCheck $check
 */
final class SafeMove extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['kind', 'amount_cents', 'note', 'undoes_id', 'day', 'key', 'moved_by'];

    protected $attributes = ['note' => null, 'undoes_id' => null];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'note' => LockedByCentre::class, 'day' => 'string'];
    }

    /** @return HasOne<BankCheck, $this> */
    public function check(): HasOne
    {
        return $this->hasOne(BankCheck::class);
    }
}
