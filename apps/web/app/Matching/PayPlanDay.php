<?php

declare(strict_types=1);

namespace App\Matching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One day of a payment plan.
 *
 * @property int $id
 * @property string $plan_id
 * @property string $due_on
 * @property int $cents
 * @property ?Carbon $told_at
 * @property ?Carbon $late_at
 */
final class PayPlanDay extends Model
{
    use BelongsToCentre;

    public $timestamps = false;

    protected $table = 'pay_plan_days';

    protected $fillable = ['plan_id', 'due_on', 'cents', 'told_at', 'late_at'];

    protected $attributes = ['told_at' => null, 'late_at' => null];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'told_at' => 'datetime', 'late_at' => 'datetime'];
    }
}
