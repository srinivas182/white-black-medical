<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $bill_id
 * @property string $service_id
 * @property string $name
 * @property int $quantity
 * @property int $price_cents
 * @property int $discount_cents
 * @property int $amount_cents
 * @property string $vat_kind
 * @property int $vat_rate
 * @property int $vat_cents
 */
final class BillLine extends Model
{
    use BelongsToCentre;

    public $timestamps = false;

    protected $fillable = ['bill_id', 'service_id', 'name', 'quantity', 'price_cents', 'discount_cents', 'amount_cents', 'vat_kind', 'vat_rate', 'vat_cents'];

    protected function casts(): array
    {
        return ['name' => LockedByCentre::class, 'quantity' => 'integer', 'price_cents' => 'integer', 'discount_cents' => 'integer', 'amount_cents' => 'integer', 'vat_rate' => 'integer', 'vat_cents' => 'integer'];
    }
}
