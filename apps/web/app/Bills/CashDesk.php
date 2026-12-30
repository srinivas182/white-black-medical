<?php

declare(strict_types=1);

namespace App\Bills;

use App\Activity\ActivityLog;
use App\AfterCare\CareFirst;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Finance\BankMatch;
use App\Online\Refunds;
use App\Prices\Money;
use App\Refusal;
use App\Wards\StayMoney;

/** Writes down money that the centre received or gave back. It never moves money itself. */
final readonly class CashDesk
{
    public function __construct(private ActivityLog $log, private Drawers $drawers, private CareFirst $first) {}

    public function receive(Bill $bill, PayWay $way, int $cents, string $key, Country $country, StaffMember $by): Payment
    {
        $this->drawers->oneAtATime();
        $known = Payment::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $this->first->stop($bill->patient_id);
        $open = $bill->refresh()->open();

        if ($bill->corrects_id !== null || $open <= 0) {
            throw new Refusal('Nothing is open on this bill.');
        }

        if ($cents < 1 || $cents > $open) {
            throw new Refusal('Type an amount up to '.Money::text($open, $country->sign).'. That is what is still open.');
        }

        return $this->write($bill, $way, $cents, null, null, $key, $this->drawers->forMoney($way, $by), $country, $by);
    }

    /**
     * Money that the payment service has taken. It is there already, so it is written down in any case:
     * also when the bill was paid or cancelled in the meantime. Then the bill says what to give back.
     */
    public function online(Bill $bill, int $cents, string $key, Country $country): Payment
    {
        $this->drawers->oneAtATime();

        return Payment::query()->where('key', $key)->first() ?? $this->write($bill, PayWay::Online, $cents, null, null, $key, null, $country, null);
    }

    /** Money that the payment service has given back. */
    public function onlineBack(Bill $bill, int $cents, string $reason, string $key, Country $country): Payment
    {
        $this->drawers->oneAtATime();

        return Payment::query()->where('key', $key)->first() ?? $this->write($bill, PayWay::Online, -$cents, null, $reason, $key, null, $country, null);
    }

    /** Money that the centre gave back by hand, for a bill that is less than what was paid. Never more than that. */
    public function handBack(Bill $bill, PayWay $way, int $cents, string $reason, string $key, Country $country, StaffMember $by): Payment
    {
        $this->drawers->oneAtATime();
        $known = Payment::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        // What is on its way back online counts already. Else the same money goes back twice.
        $coming = Refunds::coming($bill->id);
        $owed = -$bill->refresh()->open() - $coming;

        if ($owed <= 0 || $way === PayWay::Online || $way === PayWay::MedicalAid) {
            throw new Refusal($owed <= 0 ? ($coming > 0 ? 'The money of this bill is on its way back online already.' : 'There is nothing to give back on this bill.') : 'Choose cash, card or bank transfer.');
        }

        if ($cents < 1 || $cents > $owed) {
            throw new Refusal('Type an amount up to '.Money::text($owed, $country->sign).'.');
        }

        return $this->write($bill, $way, -$cents, null, $reason, $key, $this->drawers->forMoney($way, $by), $country, $by);
    }

    /** A medical aid took money back out of a later payment. The bank shows it, so it is written down. Never more than it ever paid for this bill. */
    public function aidTookBack(Bill $bill, int $cents, string $reason, Country $country, StaffMember $by): Payment
    {
        $this->drawers->oneAtATime();
        $paid = (int) $bill->payments()->where('way', PayWay::MedicalAid)->sum('amount_cents');
        $cents > 0 && $cents <= $paid || throw new Refusal('The medical aid takes back '.Money::text($cents, $country->sign).', but it paid only '.Money::text(max(0, $paid), $country->sign)." for bill {$bill->number}.");

        return $this->write($bill, PayWay::MedicalAid, -$cents, null, $reason, (string) str()->uuid(), null, $country, $by);
    }

    /** A typing mistake, or money given back. The first line stays. */
    public function undo(Payment $payment, string $reason, Country $country, StaffMember $by): Payment
    {
        $this->drawers->oneAtATime();

        if ($payment->way === PayWay::Online) {
            throw new Refusal('An online payment is given back through the payment service.');
        }

        if ($payment->undoes_id !== null || Payment::query()->where('undoes_id', $payment->id)->exists()) {
            throw new Refusal('This payment is undone already.');
        }

        // Else the same money would go back twice.
        if ($payment->amount_cents > 0 && Payment::query()->where('bill_id', $payment->bill_id)->where('amount_cents', '<', 0)->whereNull('undoes_id')->where('way', '<>', PayWay::Online)->whereNotIn('id', Payment::query()->where('bill_id', $payment->bill_id)->whereNotNull('undoes_id')->select('undoes_id'))->exists()) {
            throw new Refusal('Money was given back for this bill already. Undo that line first.');
        }

        if (BankMatch::query()->where(['kind' => 'payment', 'target_id' => $payment->id])->whereNull('undone_at')->exists()) {
            throw new Refusal('The bank shows this money, so it was there. Does it go back? Take the bill back first, then write down what you give. Was the match wrong? Undo it at the bank first.');
        }

        // Another way of the same bill can have given it back in the meantime.
        if ($payment->amount_cents > 0 && $payment->amount_cents > self::held($payment->bill_id) - Refunds::coming($payment->bill_id)) {
            throw new Refusal('This money went back already.');
        }

        $undone = $this->write(Bill::query()->findOrFail($payment->bill_id), $payment->way, -$payment->amount_cents, $payment->id, $reason, (string) str()->uuid(), $this->drawers->forUndoing($payment, $by), $country, $by);
        // It came from a deposit, so it is a deposit again. No money moves.
        StayMoney::backFrom($payment, $undone, $by);

        return $undone;
    }

    /** What the centre holds for this bill now, over all ways. Nobody can give back more. */
    public static function held(string $billId): int
    {
        return (int) Payment::query()->where('bill_id', $billId)->sum('amount_cents');
    }

    /** Which money of this bill goes back this way without another word. A medical aid and a payment service have no drawer: that goes by transfer. */
    public static function sameWay(Bill $bill, PayWay $way): int
    {
        $ways = $way === PayWay::BankTransfer ? [PayWay::BankTransfer, PayWay::MedicalAid, PayWay::Online] : [$way];

        return max(0, (int) $bill->payments()->whereIn('way', $ways)->sum('amount_cents'));
    }

    private function write(Bill $bill, PayWay $way, int $cents, ?string $undoes, ?string $note, string $key, ?string $drawer, Country $country, ?StaffMember $by): Payment
    {
        $payment = Payment::create([
            'bill_id' => $bill->id, 'number' => (int) Payment::query()->max('number') + 1, 'way' => $way, 'amount_cents' => $cents,
            'undoes_id' => $undoes, 'note' => $note, 'day' => $country->today()->toDateString(), 'key' => $key, 'received_by' => $by?->id, 'drawer_id' => $drawer,
        ]);
        $this->log->centre($by, match (true) {
            $way === PayWay::Online => $cents > 0 ? 'payment.online' : 'payment.online_back',
            $undoes === null => $cents > 0 ? 'payment.received' : 'payment.handed_back',
            default => 'payment.undone',
        }, ['amount' => Money::text(abs($cents), $country->sign), 'way' => mb_strtolower($way->label()), 'number' => (string) $bill->number], 'Payment service', $bill->patient_id);

        return $payment;
    }
}
