<?php

declare(strict_types=1);

namespace App\Bills;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Money that came in, or went back when the amount is below zero. Never changed.
 *
 * @property string $id
 * @property string $bill_id
 * @property int $number
 * @property PayWay $way
 * @property int $amount_cents
 * @property ?string $undoes_id
 * @property ?string $note
 * @property string $day
 * @property ?string $received_by Empty: written by the payment service
 * @property ?string $drawer_id In whose drawer the money went. Cash always has one.
 * @property Carbon $created_at
 */
final class Payment extends Model
{
    use BelongsToCentre, HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = ['bill_id', 'number', 'way', 'amount_cents', 'undoes_id', 'note', 'day', 'key', 'received_by', 'drawer_id'];

    protected $attributes = ['undoes_id' => null, 'note' => null, 'drawer_id' => null];

    protected function casts(): array
    {
        return ['way' => PayWay::class, 'amount_cents' => 'integer', 'note' => LockedByCentre::class, 'day' => 'string'];
    }
}
