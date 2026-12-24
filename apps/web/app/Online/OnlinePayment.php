<?php

declare(strict_types=1);

namespace App\Online;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One try to pay a bill online.
 *
 * @property string $id
 * @property string $bill_id
 * @property string $service
 * @property int $amount_cents
 * @property string $currency
 * @property string $state open, paid, failed or ended
 * @property ?string $page
 * @property ?string $payment_id
 * @property Carbon $created_at
 */
final class OnlinePayment extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['bill_id', 'service', 'amount_cents', 'currency', 'state', 'page', 'payment_id'];

    protected $attributes = ['state' => 'open', 'page' => null, 'payment_id' => null];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'page' => LockedByCentre::class];
    }
}
