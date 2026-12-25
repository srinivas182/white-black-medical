<?php

declare(strict_types=1);

namespace App\Delivery;

use App\Shop\Branch;
use App\Shop\Vendor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody of a branch who works with the delivery app. Never sees a price, a bank account or a patient,
 * and has no page on the website.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $branch_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property list<string> $duties
 * @property string $status invited, active or stopped
 * @property Carbon $invited_at
 * @property-read Vendor $vendor
 * @property-read Branch $branch
 */
final class CrewMember extends Model
{
    use HasUuids;

    public const string WAREHOUSE = 'warehouse';

    public const string DRIVER = 'driver';

    public const string TECHNICIAN = 'technician';

    public const int INVITATION_DAYS = 7;

    protected $fillable = ['vendor_id', 'branch_id', 'account_id', 'name', 'phone', 'duties', 'status', 'invited_at'];

    protected $attributes = ['status' => 'invited'];

    protected $hidden = ['name', 'phone'];

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'duties' => 'array', 'invited_at' => 'datetime'];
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

    public function does(string $duty): bool
    {
        return in_array($duty, $this->duties, true);
    }

    public function mayEnter(): bool
    {
        return $this->status === 'active' || ($this->status === 'invited' && $this->invited_at->copy()->addDays(self::INVITATION_DAYS)->isFuture());
    }

    /** All that the centre reads of a person. */
    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }
}
