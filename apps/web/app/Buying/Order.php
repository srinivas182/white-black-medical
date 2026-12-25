<?php

declare(strict_types=1);

namespace App\Buying;

use App\Shop\Branch;
use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An order from one centre to one vendor. Both read it, so row security cannot guard it.
 * Always start with ofCentre() or ofVendor(), never with query().
 *
 * @phpstan-import-type Delivery from BuyRequest
 *
 * @property string $id
 * @property int $number
 * @property string $for_centre_id
 * @property string $vendor_id
 * @property string $request_id
 * @property string $centre_name
 * @property Delivery $delivery
 * @property int $total_cents
 * @property ?int $vat_cents
 * @property string $stage sent, accepted, on_way, received, cancelled or refused
 * @property string $pay_way first, delivery or later
 * @property string $pay_state open, said or paid
 * @property int $return_days
 * @property int $pay_days
 * @property int $store_days Until it is at the door, as the store said
 * @property Carbon $answer_by
 * @property ?string $deliver_by
 * @property ?Carbon $accepted_at
 * @property ?Carbon $sent_at
 * @property ?Carbon $received_at
 * @property ?Carbon $ended_at
 * @property ?string $invoice
 * @property ?string $carrier
 * @property ?string $reason
 * @property list<string> $told
 * @property ?string $branch_id Empty: head office
 * @property ?Carbon $branch_by
 * @property list<array{branch: string, name: string, why: string, late: bool, at: string}> $tried
 * @property ?string $replaces_id
 * @property-read ?Branch $branch
 * @property Carbon $created_at
 * @property-read Vendor $vendor
 */
final class Order extends Model
{
    use HasUuids;

    public const array RUNNING = ['sent', 'accepted', 'on_way'];

    public const array ENDED = ['cancelled', 'refused'];

    protected $fillable = ['for_centre_id', 'vendor_id', 'request_id', 'centre_name', 'delivery', 'total_cents', 'vat_cents', 'stage', 'pay_way', 'pay_state', 'return_days', 'pay_days', 'store_days', 'answer_by', 'deliver_by', 'accepted_at', 'sent_at', 'received_at', 'ended_at', 'invoice', 'carrier', 'reason', 'told', 'branch_id', 'branch_by', 'tried', 'replaces_id'];

    protected $attributes = ['stage' => 'sent', 'pay_state' => 'open', 'told' => '[]', 'tried' => '[]', 'branch_id' => null, 'branch_by' => null, 'replaces_id' => null, 'deliver_by' => null, 'accepted_at' => null, 'sent_at' => null, 'received_at' => null, 'ended_at' => null, 'invoice' => null, 'carrier' => null, 'reason' => null];

    protected function casts(): array
    {
        return ['delivery' => 'encrypted:array', 'told' => 'array', 'tried' => 'array', 'branch_by' => 'datetime', 'total_cents' => 'integer', 'vat_cents' => 'integer', 'return_days' => 'integer', 'pay_days' => 'integer', 'store_days' => 'integer', 'answer_by' => 'datetime', 'accepted_at' => 'datetime', 'sent_at' => 'datetime', 'received_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return Builder<self> */
    public static function ofCentre(string $centreId): Builder
    {
        return self::query()->where('for_centre_id', $centreId);
    }

    /** @return Builder<self> */
    public static function ofVendor(string $vendorId): Builder
    {
        return self::query()->where('vendor_id', $vendorId);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<OrderOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(OrderOffer::class)->latest()->orderByDesc('id');
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('name')->orderBy('id');
    }

    /** @return HasMany<OrderReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->oldest()->orderBy('id');
    }

    public function hasTold(string $what): bool
    {
        return in_array($what, $this->told, true);
    }
}
