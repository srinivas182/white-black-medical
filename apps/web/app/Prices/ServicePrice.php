<?php

declare(strict_types=1);

namespace App\Prices;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * A price from a day on. An older line stays, so it is always clear what a visit cost on a day.
 *
 * @property string $service_id
 * @property ?string $staff_member_id
 * @property Payer $payer
 * @property ?int $amount_cents
 * @property string $starts_on
 */
final class ServicePrice extends Model
{
    use BelongsToCentre;

    protected $fillable = ['service_id', 'staff_member_id', 'payer', 'amount_cents', 'starts_on'];

    protected function casts(): array
    {
        return ['payer' => Payer::class, 'amount_cents' => 'integer', 'starts_on' => 'string'];
    }
}
