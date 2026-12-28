<?php

declare(strict_types=1);

namespace App\Wards;

use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A deposit that reached the hospital, went back, or became the payment of a bill. We only write it down: it lies in the drawer or the account of the hospital.
 *
 * @property string $id
 * @property string $admission_id
 * @property int $number
 * @property PayWay $way
 * @property int $amount_cents
 * @property ?string $payment_id
 * @property ?string $drawer_id
 * @property ?string $note
 * @property string $day
 * @property string $made_by
 * @property Carbon $created_at
 */
final class StayMoney extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['admission_id', 'number', 'way', 'amount_cents', 'payment_id', 'drawer_id', 'note', 'day', 'made_by', 'key'];

    protected $table = 'stay_money';

    protected $attributes = ['payment_id' => null, 'drawer_id' => null, 'note' => null];

    /** The payment that a deposit became was undone: the money is a deposit again. */
    public static function backFrom(Payment $payment, Payment $undone, StaffMember $by): void
    {
        $line = self::query()->where('payment_id', $payment->id)->first();
        $line === null || self::create(['admission_id' => $line->admission_id, 'number' => self::next(), 'way' => $payment->way, 'amount_cents' => $payment->amount_cents, 'payment_id' => $undone->id, 'drawer_id' => $undone->drawer_id, 'day' => $undone->day, 'made_by' => $by->id, 'key' => (string) str()->uuid()]);
    }

    /** Only while payments of this centre follow each other. See Drawers::oneAtATime(). */
    public static function next(): int
    {
        return (int) self::query()->max('number') + 1;
    }

    protected function casts(): array
    {
        return ['way' => PayWay::class, 'amount_cents' => 'integer', 'number' => 'integer', 'note' => LockedByCentre::class, 'day' => 'string'];
    }
}
