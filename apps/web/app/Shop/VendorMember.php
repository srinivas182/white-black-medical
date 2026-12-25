<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody who works for a vendor.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $role
 * @property ?string $branch_id Empty: head office
 * @property-read ?Branch $branch
 * @property string $status invited, active or stopped
 * @property Carbon $invited_at
 * @property-read Vendor $vendor
 */
final class VendorMember extends Model
{
    use HasUuids;

    public const string ADMIN = 'vendor-admin';

    public const string STAFF = 'vendor-catalogue-and-order-staff';

    /** Sees one branch and nothing else of the vendor. */
    public const string BRANCH = 'distributor-or-branch-manager';

    /** Writes quotes. Sees no orders, no money and no work of others. */
    public const string SALES = 'sales-agent';

    /** Goods that come back, repairs and loans. No bank account, no prices of the store. */
    public const string RETURNS = 'returns-officer';

    /** These hear of orders. */
    public const array ORDERS = [self::ADMIN, self::STAFF, self::BRANCH];

    public const int INVITATION_DAYS = 7;

    protected $fillable = ['vendor_id', 'account_id', 'name', 'phone', 'role', 'status', 'invited_at', 'branch_id'];

    protected $hidden = ['name', 'phone'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'invited_at' => 'datetime'];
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

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN;
    }

    public function mayEnter(): bool
    {
        return $this->status === 'active' || ($this->status === 'invited' && $this->invited_at->copy()->addDays(self::INVITATION_DAYS)->isFuture());
    }
}
