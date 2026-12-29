<?php

declare(strict_types=1);

namespace App\Shelf;

use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One change. Nobody can change it afterwards, a mistake gets a line of its own.
 *
 * @property int $id
 * @property string $item_id
 * @property string $stock_id
 * @property string $kind in, given, used, ward, waste, count, back, out or here
 * @property int $amount
 * @property int $balance Of the item in the whole centre
 * @property ?string $words
 * @property ?string $patient_id
 * @property ?string $prescription_id
 * @property ?string $treatment_id
 * @property ?string $order_line_id
 * @property string $staff_member_id
 * @property string $key
 * @property Carbon $created_at
 * @property ShelfItem $item
 * @property ShelfStock $stock
 * @property StaffMember $person
 * @property ?Patient $patient
 * @property ?ShelfName $second
 */
final class ShelfMove extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $table = 'shelf_moves';

    protected $fillable = ['item_id', 'stock_id', 'kind', 'amount', 'balance', 'words', 'patient_id', 'prescription_id', 'treatment_id', 'order_line_id', 'staff_member_id', 'key'];

    protected $attributes = ['words' => null, 'patient_id' => null, 'prescription_id' => null, 'treatment_id' => null, 'order_line_id' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['words' => LockedByCentre::class, 'amount' => 'integer', 'balance' => 'integer', 'created_at' => 'datetime'];
    }

    /** Moved from one place to another: nothing came in or went out. */
    public const array INSIDE = ['out', 'here'];

    /** @return BelongsTo<ShelfItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ShelfItem::class, 'item_id');
    }

    /** @return BelongsTo<ShelfStock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(ShelfStock::class, 'stock_id');
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id')->withoutGlobalScope('real');
    }

    /** @return HasOne<ShelfName, $this> */
    public function second(): HasOne
    {
        return $this->hasOne(ShelfName::class, 'move_id');
    }
}
