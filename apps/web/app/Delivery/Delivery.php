<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Buying\Order;
use App\Shop\Branch;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The way of one order from the shelf to the door.
 *
 * @property string $id
 * @property string $order_id
 * @property string $vendor_id
 * @property string $branch_id
 * @property ?string $driver_id
 * @property string $stage pick, packed, loaded, on_way, back or done
 * @property ?string $day
 * @property int $place
 * @property bool $cold
 * @property int $boxes
 * @property ?string $packer
 * @property ?Carbon $packed_at
 * @property ?float $temp_packed
 * @property ?float $temp_left
 * @property ?float $temp_door
 * @property ?string $code
 * @property int $code_tries
 * @property int $trips
 * @property ?Carbon $left_at
 * @property ?Carbon $ended_at
 * @property ?Carbon $heard_at
 * @property ?string $receiver
 * @property ?string $proof code, wait or centre
 * @property ?string $problem
 * @property bool $photo
 * @property ?array{lat: float, long: float, within: int} $spot
 * @property ?string $paid cash, card or later
 * @property int $cash_cents
 * @property ?Carbon $cash_in_at
 * @property ?string $why
 * @property ?string $words
 * @property-read Order $order
 * @property-read Branch $branch
 * @property-read ?CrewMember $driver
 */
final class Delivery extends Model
{
    use HasUuids;

    protected $fillable = ['order_id', 'vendor_id', 'branch_id', 'driver_id', 'stage', 'day', 'place', 'cold', 'boxes', 'packer', 'packed_at', 'temp_packed', 'temp_left', 'temp_door', 'code', 'code_tries', 'trips', 'left_at', 'ended_at', 'heard_at', 'receiver', 'proof', 'problem', 'photo', 'spot', 'paid', 'cash_cents', 'cash_in_at', 'why', 'words'];

    protected $attributes = ['stage' => 'pick', 'place' => 0, 'cold' => false, 'boxes' => 0, 'code_tries' => 0, 'trips' => 0, 'photo' => false, 'cash_cents' => 0];

    protected $hidden = ['code', 'receiver', 'spot'];

    protected function casts(): array
    {
        return [
            'cold' => 'boolean', 'photo' => 'boolean', 'place' => 'integer', 'boxes' => 'integer', 'code_tries' => 'integer', 'trips' => 'integer', 'cash_cents' => 'integer', 'temp_packed' => 'float', 'temp_left' => 'float', 'temp_door' => 'float',
            'packer' => 'encrypted', 'code' => 'encrypted', 'receiver' => 'encrypted', 'spot' => 'encrypted:array',
            'packed_at' => 'datetime', 'left_at' => 'datetime', 'ended_at' => 'datetime', 'heard_at' => 'datetime', 'cash_in_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CrewMember, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(CrewMember::class, 'driver_id');
    }

    /** @return HasMany<DeliveryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class)->orderBy('id');
    }

    /** What stands on each box. */
    public function label(): string
    {
        return "BW{$this->order->number}";
    }
}
