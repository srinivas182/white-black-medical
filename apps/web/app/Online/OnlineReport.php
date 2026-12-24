<?php

declare(strict_types=1);

namespace App\Online;

use App\Bills\Bill;
use App\Centres\StaffMember;
use App\Patients\Patient;

/** What the bill screens show about online payment, for website and app. */
final readonly class OnlineReport
{
    public function __construct(private PayLinks $links, private Refunds $refunds) {}

    /** @return array{possible: bool, waits: bool, back: array<string, array{id: string, left: int}>, refunds: list<array<string, mixed>>} */
    public function ofBill(Bill $bill): array
    {
        $tries = OnlinePayment::query()->where('bill_id', $bill->id)->get();

        return [
            'possible' => $this->links->possible($bill),
            'waits' => $tries->contains(fn (OnlinePayment $o): bool => $o->state === 'open'),
            // By the number of the line on the bill, for the button Give back.
            'back' => $tries->where('state', 'paid')->mapWithKeys(fn (OnlinePayment $o): array => [(string) $o->payment_id => ['id' => $o->id, 'left' => $this->refunds->left($o)]])->all(),
            'refunds' => array_values(Refund::query()->where('bill_id', $bill->id)->latest()->get()->map(fn (Refund $r): array => ['id' => $r->id, 'amount' => $r->amount_cents, 'reason' => $r->reason, 'state' => $r->state, 'note' => $r->note])->all()),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(): array
    {
        $refunds = Refund::query()->where('state', 'waiting')->oldest()->limit(50)->get();
        $bills = Bill::query()->whereIn('id', $refunds->pluck('bill_id'))->get()->keyBy('id');
        $people = Patient::query()->whereIn('id', $bills->pluck('patient_id'))->get()->keyBy('id');
        $staff = StaffMember::query()->whereIn('id', $refunds->pluck('asked_by'))->get()->keyBy('id');

        return array_values($refunds->map(fn (Refund $r): array => [
            'id' => $r->id, 'amount' => $r->amount_cents, 'reason' => $r->reason, 'asker' => $staff->get($r->asked_by)?->name,
            'bill' => $r->bill_id, 'number' => $bills->get($r->bill_id)?->number, 'patient' => $people->get($bills->get($r->bill_id)?->patient_id)?->name(),
        ])->all());
    }
}
