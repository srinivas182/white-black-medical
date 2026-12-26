<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visit of a programme.
 *
 * @phpstan-type Dose array{how: string, day: ?string, batch: string, why: string}
 *
 * @property string $id
 * @property string $plan_id
 * @property string $patient_id
 * @property int $position
 * @property string $name
 * @property int $every
 * @property string $from_on
 * @property string $due_on
 * @property string $late_on The last day that is in time
 * @property string $state open, done, skip or gone
 * @property ?string $done_on
 * @property ?string $done_by
 * @property ?array{words: string, doses: array<string, Dose>, only?: list<string>} $result
 * @property ?string $treatment_id
 * @property int $told
 * @property ?Carbon $told_at
 * @property Carbon $created_at
 * @property CarePlan $plan
 */
final class PlanStep extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'care_plan_steps';

    protected $fillable = ['plan_id', 'patient_id', 'position', 'name', 'every', 'from_on', 'due_on', 'late_on', 'state', 'done_on', 'done_by', 'result', 'treatment_id', 'told', 'told_at'];

    protected $attributes = ['every' => 0, 'state' => 'open', 'done_on' => null, 'done_by' => null, 'result' => null, 'treatment_id' => null, 'told' => 0, 'told_at' => null];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'result' => LockedByCentre::class, 'told_at' => 'datetime'];
    }

    /** @return BelongsTo<CarePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class, 'plan_id');
    }

    /** done, skip, gone, ahead, due or late */
    public function now(string $today): string
    {
        return match (true) {
            $this->state !== 'open' => $this->state, $today < $this->from_on => 'ahead', $today > $this->late_on => 'late', default => 'due',
        };
    }
}
