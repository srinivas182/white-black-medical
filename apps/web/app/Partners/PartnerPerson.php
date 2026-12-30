<?php

declare(strict_types=1);

namespace App\Partners;

use App\Shop\VendorMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Somebody of a partner. A helper sees centres and talks, a lead sees the money too.
 *
 * @property string $id
 * @property string $partner_id
 * @property string $account_id
 * @property string $name
 * @property string $phone
 * @property string $role lead or helper
 * @property string $state invited, active or stopped
 * @property Carbon $invited_at
 * @property-read Partner $partner
 */
final class PartnerPerson extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'partner_people';

    protected $fillable = ['partner_id', 'account_id', 'name', 'phone', 'role', 'state', 'invited_at'];

    protected $attributes = ['state' => 'invited'];

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function leads(): bool
    {
        return $this->role === 'lead';
    }

    public function mayEnter(): bool
    {
        return $this->state === 'active' || ($this->state === 'invited' && $this->invited_at->copy()->addDays(VendorMember::INVITATION_DAYS)->isFuture());
    }

    protected function casts(): array
    {
        return ['name' => 'encrypted', 'phone' => 'encrypted', 'invited_at' => 'datetime'];
    }
}
