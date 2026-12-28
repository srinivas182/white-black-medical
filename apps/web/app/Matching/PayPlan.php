<?php

declare(strict_types=1);

namespace App\Matching;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A patient pays in parts. No interest, no fee.
 *
 * @property string $id
 * @property string $patient_id
 * @property int $cents
 * @property string $state offered, agreed, no or ended
 * @property string $way app or paper
 * @property ?string $why
 * @property string $made_by
 * @property string $key
 * @property ?Carbon $said_at
 * @property ?Carbon $ended_at
 * @property Carbon $created_at
 */
final class PayPlan extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'pay_plans';

    protected $fillable = ['patient_id', 'cents', 'state', 'way', 'why', 'made_by', 'key', 'said_at', 'ended_at'];

    protected $attributes = ['state' => 'offered', 'way' => '', 'why' => null, 'said_at' => null, 'ended_at' => null];

    /** @return HasMany<PayPlanDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(PayPlanDay::class, 'plan_id')->orderBy('due_on')->orderBy('id');
    }

    /** @return HasMany<PayPlanBill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(PayPlanBill::class, 'plan_id')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['cents' => 'integer', 'why' => LockedByCentre::class, 'said_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
