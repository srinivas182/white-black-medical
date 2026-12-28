<?php

declare(strict_types=1);

namespace App\Matching;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * A bill in a payment plan.
 *
 * @property int $id
 * @property string $plan_id
 * @property string $bill_id
 * @property int $cents
 */
final class PayPlanBill extends Model
{
    use BelongsToCentre;

    public $timestamps = false;

    protected $table = 'pay_plan_bills';

    protected $fillable = ['plan_id', 'bill_id', 'cents'];

    protected function casts(): array
    {
        return ['cents' => 'integer'];
    }
}
