<?php

declare(strict_types=1);

namespace App\Buying;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One product in the basket of one person.
 *
 * @property string $id
 * @property string $staff_member_id
 * @property string $product_id
 * @property int $amount
 * @property int $price_cents When it was put in
 */
final class BasketLine extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['staff_member_id', 'product_id', 'amount', 'price_cents'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'price_cents' => 'integer'];
    }
}
