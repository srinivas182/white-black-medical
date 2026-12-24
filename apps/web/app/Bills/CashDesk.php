<?php

declare(strict_types=1);

namespace App\Bills;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Writes down money that the centre received or gave back. It never moves money itself. */
final readonly class CashDesk
{
    public function __construct(private ActivityLog $log, private CentreContext $context) {}

    public function receive(Bill $bill, PayWay $way, int $cents, string $key, Country $country, StaffMember $by): Payment
    {
        $this->oneAtATime();
        $known = Payment::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $open = $bill->refresh()->open();

        if ($bill->corrects_id !== null || $open <= 0) {
            throw new Refusal('Nothing is open on this bill.');
        }

        if ($cents < 1 || $cents > $open) {
            throw new Refusal('Type an amount up to '.Money::text($open, $country->sign).'. That is what is still open.');
        }

        return $this->write($bill, $way, $cents, null, null, $key, $country, $by);
    }

    /** A typing mistake, or money given back. The first line stays. */
    public function undo(Payment $payment, string $reason, Country $country, StaffMember $by): Payment
    {
        $this->oneAtATime();

        if ($payment->undoes_id !== null || Payment::query()->where('undoes_id', $payment->id)->exists()) {
            throw new Refusal('This payment is undone already.');
        }

        return $this->write(Bill::query()->findOrFail($payment->bill_id), $payment->way, -$payment->amount_cents, $payment->id, $reason, (string) str()->uuid(), $country, $by);
    }

    private function write(Bill $bill, PayWay $way, int $cents, ?string $undoes, ?string $note, string $key, Country $country, StaffMember $by): Payment
    {
        $payment = Payment::create([
            'bill_id' => $bill->id, 'number' => (int) Payment::query()->max('number') + 1, 'way' => $way, 'amount_cents' => $cents,
            'undoes_id' => $undoes, 'note' => $note, 'day' => $country->today()->toDateString(), 'key' => $key, 'received_by' => $by->id,
        ]);
        $this->log->centre($by, $undoes === null ? 'payment.received' : 'payment.undone', ['amount' => Money::text(abs($cents), $country->sign), 'way' => mb_strtolower($way->label()), 'number' => (string) $bill->number], patientId: $bill->patient_id);

        return $payment;
    }

    private function oneAtATime(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['payments:'.$this->context->requireCentreId()]);
    }
}
