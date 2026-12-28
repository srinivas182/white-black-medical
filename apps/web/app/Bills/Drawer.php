<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use App\Wards\StayMoney;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The cash of one person during one shift.
 *
 * open: money comes in. counted: the count differs, a reason is missing. waiting: needs a yes. agreed: finished.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $state
 * @property int $float_cents
 * @property bool $by_itself
 * @property Carbon $opened_at
 * @property ?string $closed_day
 * @property ?int $counted_cents
 * @property ?int $expected_cents
 * @property ?string $reason
 * @property ?string $note
 * @property ?string $decided_by
 * @property ?Carbon $decided_at
 */
final class Drawer extends Model
{
    use BelongsToCentre, HasUuids;

    public $timestamps = false;

    protected $fillable = ['staff_member_id', 'state', 'float_cents', 'by_itself', 'opened_at', 'closed_day', 'counted_cents', 'expected_cents', 'reason', 'note', 'decided_by', 'decided_at'];

    protected $attributes = ['state' => 'open', 'by_itself' => false, 'closed_day' => null, 'counted_cents' => null, 'expected_cents' => null, 'reason' => null, 'note' => null, 'decided_by' => null, 'decided_at' => null];

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('number');
    }

    /** @return HasMany<DrawerMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(DrawerMove::class)->orderBy('created_at');
    }

    /** @return HasMany<StayMoney, $this> Deposits for stays */
    public function deposits(): HasMany
    {
        return $this->hasMany(StayMoney::class)->orderBy('number');
    }

    /** @return HasMany<DrawerCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(DrawerCount::class)->orderBy('created_at');
    }

    /** From patients: for bills, and deposits before a stay. */
    public function cash(): int
    {
        return (int) $this->payments->where('way', PayWay::Cash)->sum('amount_cents') + (int) $this->deposits->where('way', PayWay::Cash)->sum('amount_cents');
    }

    /** What should lie in the drawer now. */
    public function expected(): int
    {
        return $this->expected_cents ?? $this->float_cents + (int) $this->moves->sum('amount_cents') + $this->cash();
    }

    /** Below zero: too little. Null: not counted yet. */
    public function difference(): ?int
    {
        return $this->counted_cents === null ? null : $this->counted_cents - $this->expected();
    }

    protected function casts(): array
    {
        return ['float_cents' => 'integer', 'by_itself' => 'boolean', 'opened_at' => 'datetime', 'closed_day' => 'string', 'counted_cents' => 'integer', 'expected_cents' => 'integer', 'reason' => LockedByCentre::class, 'note' => LockedByCentre::class, 'decided_at' => 'datetime'];
    }
}
