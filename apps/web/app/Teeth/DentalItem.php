<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing to do in a plan.
 *
 * @property string $id
 * @property string $patient_id
 * @property string $plan_id
 * @property int $step
 * @property array{tooth: ?int, surfaces: list<string>, job: string, words: string} $about
 * @property ?string $service_id
 * @property ?int $price_cents
 * @property string $state open, done or dropped
 * @property ?string $done_on
 * @property ?string $done_by
 * @property ?string $why
 * @property ?string $treatment_id
 * @property DentalPlan $plan
 */
final class DentalItem extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['patient_id', 'plan_id', 'step', 'position', 'about', 'service_id', 'price_cents', 'state', 'done_on', 'done_by', 'why', 'treatment_id'];

    protected $attributes = ['service_id' => null, 'price_cents' => null, 'state' => 'open', 'done_on' => null, 'done_by' => null, 'why' => null, 'treatment_id' => null];

    protected function casts(): array
    {
        return ['about' => LockedByCentre::class, 'why' => LockedByCentre::class, 'step' => 'integer', 'price_cents' => 'integer'];
    }

    /** @return BelongsTo<DentalPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(DentalPlan::class, 'plan_id');
    }
}
