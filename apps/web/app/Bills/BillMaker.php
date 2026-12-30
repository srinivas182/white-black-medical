<?php

declare(strict_types=1);

namespace App\Bills;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\AfterCare\AfterCareDesk;
use App\AfterCare\CareFirst;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\ClaimDesk;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\VatSettings;
use App\Refusal;
use App\Teeth\AgreedPrices;
use App\Tenancy\CentreContext;
use App\VisitPackages\PatientPackage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Makes bills and credit notes of the current centre. */
final readonly class BillMaker
{
    public function __construct(private ActivityLog $log, private CentreContext $context, private ClaimDesk $claims, private CareFirst $first, private AfterCareDesk $after) {}

    /** Makes the bill, or asks for a yes when the discount is above the limit. */
    public function make(BillDraft $draft, Centre $centre, StaffMember $by): Bill|DiscountRequest
    {
        $this->oneAtATime();
        $known = Bill::query()->where('key', $draft->key)->first() ?? DiscountRequest::query()->where('key', $draft->key)->first();

        if ($known !== null) {
            return $known;
        }

        $sum = $this->work($draft, $centre);

        if ($sum['discount'] * 10_000 > $sum['before'] * BillSettings::current()->free_discount && ! $by->may(Ability::ApproveDiscounts)) {
            $request = DiscountRequest::create(['patient_id' => $draft->patient, 'draft' => $draft->toArray(), 'key' => $draft->key, 'asked_by' => $by->id]);
            $this->log->centre($by, 'discount.asked', ['amount' => Money::text($sum['discount'], $sum['sign']), 'person' => $sum['patient']->name()], patientId: $draft->patient);

            return $request;
        }

        return $this->issue($draft, $sum, $centre, $by, null);
    }

    public function decide(string $id, bool $yes, Centre $centre, StaffMember $by): ?Bill
    {
        $this->oneAtATime();
        $request = DiscountRequest::query()->findOrFail($id);

        if ($request->state !== 'waiting') {
            throw new Refusal('Somebody has answered this already.');
        }

        $draft = BillDraft::from($request->draft);
        $asker = StaffMember::query()->findOrFail($request->asked_by);
        $bill = $yes ? $this->issue($draft, $this->work($draft, $centre), $centre, $asker, $by) : null;
        $request->update(['state' => $yes ? 'yes' : 'no', 'decided_by' => $by->id]);
        $this->log->centre($by, $yes ? 'discount.approved' : 'discount.refused', ['asker' => $asker->name, 'person' => Patient::query()->findOrFail($request->patient_id)->name()], patientId: $request->patient_id);

        return $bill;
    }

    /** Takes a whole bill back. The bill itself stays as it was. */
    public function credit(Bill $bill, string $reason, Centre $centre, StaffMember $by): Bill
    {
        $this->oneAtATime();

        if ($bill->corrects_id !== null || $bill->creditNote()->exists()) {
            throw new Refusal('This bill is cancelled already.');
        }

        if (PatientPackage::query()->where('bill_id', $bill->id)->exists()) {
            throw new Refusal('This bill is for visits paid ahead. Open the package and give the rest back there.');
        }

        $note = DB::transaction(function () use ($bill, $reason, $centre, $by): Bill {
            $note = Bill::create([
                ...$bill->only(['patient_id', 'staff_member_id', 'payer']),
                'number' => $this->nextNumber(), 'corrects_id' => $bill->id, 'day' => Country::of($centre->country)->today()->toDateString(),
                'total_cents' => -$bill->total_cents, 'vat_cents' => -$bill->vat_cents, 'discount_cents' => -$bill->discount_cents,
                'details' => [...$bill->details, 'reason' => $reason, 'corrects' => $bill->number], 'key' => (string) str()->uuid(), 'made_by' => $by->id,
            ]);

            foreach ($bill->lines as $l) {
                BillLine::create([
                    ...$l->only(['service_id', 'name', 'price_cents', 'vat_kind', 'vat_rate']),
                    'bill_id' => $note->id, 'quantity' => -$l->quantity, 'discount_cents' => -$l->discount_cents, 'amount_cents' => -$l->amount_cents, 'vat_cents' => -$l->vat_cents,
                ]);
            }

            $this->claims->billGone($bill, $by);

            return $note;
        });
        $this->log->centre($by, 'bill.cancelled', ['number' => (string) $bill->number, 'note' => (string) $note->number, 'person' => (string) $bill->details['patient']], patientId: $bill->patient_id);

        return $note;
    }

    /** Money that the centre does not ask for any more. A credit note over a part, spread over the lines, with the VAT in it. */
    public function letGo(Bill $bill, int $cents, string $reason, Centre $centre, StaffMember $by): Bill
    {
        $this->oneAtATime();
        $bill->corrects_id === null && ! $bill->creditNote()->exists() || throw new Refusal('This bill is corrected already. Only one credit note fits to a bill.');
        ! PatientPackage::query()->where('bill_id', $bill->id)->exists() || throw new Refusal('This bill is for visits paid ahead. Open the package and give the rest back there.');
        $lines = $bill->lines()->get()->values();
        $parts = Sum::spread($cents, array_values($lines->map(fn (BillLine $l): int => $l->amount_cents)->all()));
        $vat = array_values($lines->map(fn (BillLine $l, int $i): int => $parts[$i] === $l->amount_cents ? $l->vat_cents : Money::vatInside($parts[$i], $l->vat_rate))->all());

        return DB::transaction(function () use ($bill, $cents, $lines, $parts, $vat, $reason, $centre, $by): Bill {
            $note = Bill::create([
                ...$bill->only(['patient_id', 'staff_member_id', 'payer']), 'number' => $this->nextNumber(), 'corrects_id' => $bill->id, 'day' => Country::of($centre->country)->today()->toDateString(),
                'total_cents' => -$cents, 'vat_cents' => -array_sum($vat), 'discount_cents' => $cents, 'details' => [...$bill->details, 'reason' => $reason, 'corrects' => $bill->number], 'key' => (string) str()->uuid(), 'made_by' => $by->id,
            ]);

            foreach ($lines as $i => $l) {
                // Nothing was taken out of the bill: no service less, only money.
                $parts[$i] === 0 || BillLine::create([...$l->only(['service_id', 'name', 'price_cents', 'vat_kind', 'vat_rate']), 'bill_id' => $note->id, 'quantity' => 0, 'discount_cents' => $parts[$i], 'amount_cents' => -$parts[$i], 'vat_cents' => -$vat[$i]]);
            }

            return $note;
        });
    }

    /** Takes the visits off a package bill that were not used. The used ones stay on it. */
    public function creditRest(Bill $bill, int $quantity, string $reason, Centre $centre, StaffMember $by): Bill
    {
        $this->oneAtATime();

        if ($bill->corrects_id !== null || $bill->creditNote()->exists()) {
            throw new Refusal('This bill is corrected already.');
        }

        $line = $bill->lines()->sole();

        if ($quantity < 1 || $quantity > $line->quantity) {
            throw new InvalidArgumentException('More than there was.');
        }

        $amount = $line->price_cents * $quantity;
        // The last cent of the VAT goes the same way as on the bill.
        $vat = $quantity === $line->quantity ? $line->vat_cents : Money::vatInside($amount, $line->vat_rate);

        return DB::transaction(function () use ($bill, $line, $quantity, $amount, $vat, $reason, $centre, $by): Bill {
            $note = Bill::create([
                ...$bill->only(['patient_id', 'staff_member_id', 'payer']), 'number' => $this->nextNumber(), 'corrects_id' => $bill->id, 'day' => Country::of($centre->country)->today()->toDateString(),
                'total_cents' => -$amount, 'vat_cents' => -$vat, 'discount_cents' => 0, 'details' => [...$bill->details, 'reason' => $reason, 'corrects' => $bill->number], 'key' => (string) str()->uuid(), 'made_by' => $by->id,
            ]);
            BillLine::create([...$line->only(['service_id', 'name', 'price_cents', 'vat_kind', 'vat_rate']), 'bill_id' => $note->id, 'quantity' => -$quantity, 'discount_cents' => 0, 'amount_cents' => -$amount, 'vat_cents' => -$vat]);

            return $note;
        });
    }

    /** @return array{patient: Patient, doctor: ?StaffMember, lines: list<array<string, mixed>>, before: int, discount: int, total: int, vat: int, day: string, sign: string, vatNumber: ?string} */
    private function work(BillDraft $draft, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $day = $country->today()->toDateString();
        $payer = Payer::from($draft->payer);
        $patient = Patient::query()->findOrFail($draft->patient);

        if ($patient->unchecked) {
            throw new Refusal('First check who this is: open the file of the patient. A bill stays with its file for ever.');
        }

        // Whoever bought something online has decided this alone, and has paid already.
        $draft->madeBy === null && $this->first->stop($patient->id);
        $draft->after === null || $this->after->mayBill($draft->after, $patient->id);
        $doctor = $draft->doctor === null ? null : StaffMember::query()->findOrFail($draft->doctor);
        $prices = PriceList::load();
        $vat = VatSettings::current();
        $services = Service::query()->whereIn('id', array_column($draft->lines, 'service'))->where('offered', true)->get()->keyBy('id');
        $visit = $draft->visit === null ? null : Visit::query()->where('patient_id', $patient->id)->find($draft->visit);
        $agreed = AgreedPrices::of($visit, $patient, $payer);
        $lines = $draft->stay ?? [];

        foreach ($draft->lines as ['service' => $id, 'quantity' => $quantity]) {
            $service = $services->get($id) ?? throw new Refusal('A service on this bill is no longer offered. Start again.');

            foreach (AgreedPrices::parts($quantity, $agreed[$id] ?? []) as $part) {
                $price = $part['price'] ?? $prices->on($day, $id, $payer, $doctor?->id) ?? throw new Refusal("{$service->name} has no {$payer->label()} yet. The owner sets it under Prices.");
                $lines[] = ['service_id' => $id, 'name' => $service->name, 'quantity' => $part['quantity'], 'price_cents' => $price, 'vat_kind' => $service->vat_kind, 'vat_rate' => $vat->rateFor($service, $country->vatRateOn($day))];
            }
        }

        $amounts = array_map(fn (array $l): int => $l['price_cents'] * $l['quantity'], $lines);
        $before = array_sum($amounts);

        try {
            $discount = Sum::discount($draft->discount, $before);
        } catch (InvalidArgumentException $e) {
            throw new Refusal($e->getMessage());
        }

        // A stay can cost more than a visit.
        if ($before > ($draft->stay === null ? 100_000_000 : 1_000_000_000)) {
            throw new Refusal('This bill is too high. Make two bills.');
        }

        if ($discount > 0 && $draft->reason === '') {
            throw new Refusal('Type the reason for the discount.');
        }

        foreach (Sum::spread($discount, $amounts) as $i => $part) {
            $amount = $amounts[$i] - $part;
            $lines[$i] += ['discount_cents' => $part, 'amount_cents' => $amount, 'vat_cents' => Money::vatInside($amount, $lines[$i]['vat_rate'])];
        }

        $total = $before - $discount;

        if ($total !== $draft->expected) {
            throw new Refusal('A price has changed, and the total is now '.Money::text($total, $country->sign).'. Start the bill again.');
        }

        if ($vat->registered && BillSettings::current()->address === null) {
            throw new Refusal('A bill with VAT needs the address of the centre. The owner adds it under Bills, Settings.');
        }

        if ($vat->registered && $total > $country->fullInvoiceAbove && $draft->billTo === '') {
            throw new Refusal('A bill above '.Money::text($country->fullInvoiceAbove, $country->sign).' needs the address of the patient.');
        }

        return ['patient' => $patient, 'doctor' => $doctor, 'lines' => $lines, 'before' => $before, 'discount' => $discount, 'total' => $total, 'vat' => array_sum(array_column($lines, 'vat_cents')), 'day' => $day, 'sign' => $country->sign, 'vatNumber' => $vat->registered ? $vat->number : null];
    }

    /** @param  array{patient: Patient, doctor: ?StaffMember, lines: list<array<string, mixed>>, before: int, discount: int, total: int, vat: int, day: string, sign: string, vatNumber: ?string}  $sum */
    private function issue(BillDraft $draft, array $sum, Centre $centre, StaffMember $by, ?StaffMember $approver): Bill
    {
        $settings = BillSettings::current();
        $aid = $draft->payer === Payer::MedicalAid->value ? $sum['patient']->medical_aid : null;
        $bill = DB::transaction(function () use ($draft, $sum, $centre, $by, $approver, $settings, $aid): Bill {
            $bill = Bill::create([
                'number' => $this->nextNumber(), 'patient_id' => $draft->patient, 'staff_member_id' => $draft->doctor, 'payer' => $draft->payer, 'day' => $sum['day'],
                'total_cents' => $sum['total'], 'vat_cents' => $sum['vat'], 'discount_cents' => $sum['discount'], 'key' => $draft->key, 'made_by' => $by->id, 'approved_by' => $approver?->id,
                // As it was on this day. A later change of a name or address does not change an old bill.
                'details' => [
                    'centre' => $centre->name, 'address' => $settings->address, 'vatNumber' => $sum['vatNumber'], 'bank' => $settings->bank_details,
                    'patient' => $sum['patient']->name(), 'file' => $sum['patient']->file_number, 'billTo' => $draft->billTo, 'medicalAid' => $aid,
                    'doctor' => $sum['doctor']?->name, 'discountReason' => $draft->reason, 'madeBy' => $draft->madeBy ?? $by->name, 'approvedBy' => $approver?->name,
                ],
            ]);

            foreach ($sum['lines'] as $line) {
                BillLine::create(['bill_id' => $bill->id, ...$line]);
            }

            // The visit has to be of this patient. A second bill for the same visit does not replace the first.
            $draft->visit === null || Visit::query()->where(['id' => $draft->visit, 'patient_id' => $draft->patient])->whereNull('bill_id')->update(['bill_id' => $bill->id]);
            $draft->after === null || $this->after->billed($this->after->mayBill($draft->after, $draft->patient), $bill, $by);
            $this->claims->fromBill($bill, $centre);

            return $bill;
        });
        $this->log->centre($draft->madeBy === null ? $by : null, 'bill.made', ['number' => (string) $bill->number, 'amount' => Money::text($bill->total_cents, $sum['sign']), 'person' => $sum['patient']->name()], $draft->madeBy ?? '', $draft->patient);

        return $bill;
    }

    private function nextNumber(): int
    {
        return (int) Bill::query()->max('number') + 1;
    }

    /** Bill numbers have no gaps and no doubles, also when two desks work at the same time. */
    private function oneAtATime(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['bills:'.$this->context->requireCentreId()]);
    }
}
