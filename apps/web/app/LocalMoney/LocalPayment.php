<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Bills\Payment;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Beside a payment: which local way it was, and the code of the message. The payment itself is a transfer, as for every version of the program.
 *
 * @property int $id
 * @property string $payment_id
 * @property string $way_id
 * @property string $title
 * @property string $code
 * @property string $code_mark
 * @property Carbon $created_at
 */
final class LocalPayment extends Model
{
    use BelongsToCentre;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['payment_id', 'way_id', 'title', 'code', 'code_mark'];

    /** @return Builder<Payment> These payments, and the lines that undo them. They never stand in the file of the bank. */
    public static function lines(): Builder
    {
        return Payment::query()->join('local_payments', fn ($j) => $j->on('local_payments.payment_id', '=', 'payments.id')->orOn('local_payments.payment_id', '=', 'payments.undoes_id'))->select('payments.id');
    }

    /** @return Builder<Payment> Those of days that somebody has compared with the list of the service */
    public static function compared(): Builder
    {
        return self::lines()->whereExists(fn ($q) => $q->from('way_days')->whereColumn('way_days.way_id', 'local_payments.way_id')->whereColumn('way_days.day', 'payments.day'));
    }

    protected function casts(): array
    {
        return ['code' => LockedByCentre::class, 'created_at' => 'datetime'];
    }
}
