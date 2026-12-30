<?php

declare(strict_types=1);

namespace App\Bills;

use App\Access\RoleBook;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\LocalMoney\LocalPayment;
use App\Online\OnlineReport;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\VatSettings;
use App\Teeth\AgreedPrices;
use App\VisitPackages\PatientPackage;

/** Bills in the shape that screens need, for website and app. */
final readonly class BillReport
{
    public function __construct(private RoleBook $roles, private OnlineReport $online) {}

    /** @return array<string, mixed> */
    public function overview(Centre $centre, bool $onlyOpen): array
    {
        $today = Country::of($centre->country)->today();
        $ids = $onlyOpen
            ? OpenBills::first('<> 0', ['number' => 'desc'], 30)->keys()
            : Bill::query()->whereNull('corrects_id')->orderByDesc('number')->limit(30)->pluck('id');
        $first = $today->copy()->subDays(6);
        $perDay = Payment::query()->toBase()->where('day', '>=', $first->toDateString())->selectRaw('day, sum(amount_cents) as n')->groupBy('day')->pluck('n', 'day');
        $perWay = Payment::query()->toBase()->where('day', $today->toDateString())->selectRaw('way, sum(amount_cents) as n')->groupBy('way')->pluck('n', 'way');
        $labels = $values = [];

        for ($i = 0; $i < 7; $i++) {
            $labels[] = $first->copy()->addDays($i)->format('D');
            $values[] = (int) ($perDay[$first->copy()->addDays($i)->toDateString()] ?? 0);
        }

        $sums = OpenBills::query()
            ->selectRaw('coalesce(sum(greatest('.OpenBills::OPEN.', 0)), 0) as open, count(*) filter (where '.OpenBills::OPEN.' > 0) as open_count')->first();

        return [
            'bills' => Bill::query()->whereIn('id', $ids)->with(['payments', 'creditNote'])->orderByDesc('number')->get()->map($this->line(...))->all(),
            'numbers' => [
                'billedToday' => (int) Bill::query()->where('day', $today->toDateString())->sum('total_cents'),
                'receivedToday' => (int) $perWay->sum(),
                'open' => (int) ($sums->open ?? 0),
                'openCount' => (int) ($sums->open_count ?? 0),
                'ways' => array_map(fn (PayWay $w): array => ['name' => $w->label(), 'value' => (int) ($perWay[$w->value] ?? 0)], PayWay::cases()),
                'days' => ['labels' => $labels, 'values' => $values],
            ],
            'waiting' => $this->waiting(),
            'refunds' => $this->online->waiting(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(string $patientId): array
    {
        return array_values(Bill::query()->where('patient_id', $patientId)->whereNull('corrects_id')->with(['payments', 'creditNote'])->orderByDesc('number')->limit(20)->get()->map($this->line(...))->all());
    }

    /** @return array<string, mixed> */
    public function line(Bill $b): array
    {
        return ['id' => $b->id, 'number' => $b->number, 'day' => $b->day, 'patient' => $b->details['patient'], 'patientId' => $b->patient_id, 'total' => $b->total_cents, 'open' => $b->open(), 'state' => $b->state()];
    }

    /** @return array<string, mixed> */
    public function full(Bill $b): array
    {
        $names = StaffMember::query()->whereIn('id', $b->payments->pluck('received_by'))->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $undone = $b->payments->pluck('undoes_id')->filter()->all();
        $local = LocalPayment::query()->whereIn('payment_id', $b->payments->pluck('id')->all())->get()->keyBy('payment_id');
        $corrected = $b->corrects_id === null ? null : Bill::query()->findOrFail($b->corrects_id);

        return [
            ...$this->line($b),
            'payer' => $b->payer->value, 'vat' => $b->vat_cents, 'discount' => $b->discount_cents, 'details' => $b->details,
            'lines' => $b->lines->map(fn (BillLine $l): array => ['id' => $l->id, 'name' => $l->name, 'quantity' => $l->quantity, 'price' => $l->price_cents, 'discount' => $l->discount_cents, 'amount' => $l->amount_cents, 'vatKind' => $l->vat_kind, 'vatRate' => $l->vat_rate / 100, 'vat' => $l->vat_cents])->all(),
            'payments' => $b->payments->map(fn (Payment $p): array => [
                'id' => $p->id, 'number' => $p->number, 'way' => $p->way->value, 'amount' => $p->amount_cents, 'day' => $p->day, 'by' => $p->received_by === null ? 'Payment service' : $names[$p->received_by] ?? '', 'note' => $p->note,
                'undone' => in_array($p->id, $undone, true), 'undoes' => $p->undoes_id !== null,
                // Null: not a local way to pay.
                'local' => ($l = $local->get($p->undoes_id ?? $p->id)) === null ? null : ['title' => $l->title, 'code' => $l->code],
            ])->all(),
            'online' => $this->online->ofBill($b), 'package' => PatientPackage::query()->where('bill_id', $b->corrects_id ?? $b->id)->first()?->id,
            'creditNote' => $b->creditNote === null ? null : ['id' => $b->creditNote->id, 'number' => $b->creditNote->number, 'reason' => $b->creditNote->details['reason'], 'amount' => -$b->creditNote->total_cents, 'whole' => $b->creditNote->total_cents === -$b->total_cents],
            'corrects' => $corrected === null ? null : ['id' => $corrected->id, 'number' => $corrected->number],
        ];
    }

    /**
     * Everything the screen needs to make a bill for a patient.
     *
     * @return array<string, mixed>
     */
    public function form(Patient $patient, Centre $centre, ?string $visitId = null): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $list = PriceList::load();
        $visit = $visitId === null ? null : Visit::query()->where('patient_id', $patient->id)->find($visitId);
        $care = $this->roles->roleKeysIn('care-team');
        $doctors = StaffMember::query()->where('status', '<>', 'stopped')->get()->filter(fn (StaffMember $m): bool => array_intersect($m->roles, $care) !== []);

        return [
            'visit' => $visit === null ? null : ['id' => $visit->id, 'service' => $visit->service_id, 'person' => $visit->staff_member_id, 'done' => (object) CareBook::servicesOf($visit->id), 'agreed' => (object) AgreedPrices::of($visit, $patient, Payer::from($patient->payer))],
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'payer' => $patient->payer, 'medicalAid' => $patient->medical_aid['scheme'] ?? null],
            'doctors' => array_values($doctors->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            // Per service and payer: "" is the price of the centre, the rest is per doctor.
            'services' => Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => [
                'id' => $s->id, 'name' => $s->name,
                'prices' => collect(Payer::cases())->mapWithKeys(fn (Payer $p): array => [$p->value => ['' => $list->on($today, $s->id, $p), ...$doctors->mapWithKeys(fn (StaffMember $m): array => [$m->id => $list->on($today, $s->id, $p, $m->id)])->all()]])->all(),
            ])->all(),
            'freeDiscount' => BillSettings::current()->free_discount / 100,
            'addressAbove' => VatSettings::current()->registered ? $country->fullInvoiceAbove : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function waiting(): array
    {
        $requests = DiscountRequest::query()->where('state', 'waiting')->oldest()->limit(50)->get();
        $people = Patient::query()->whereIn('id', $requests->pluck('patient_id'))->get()->keyBy('id');
        $staff = StaffMember::query()->whereIn('id', $requests->pluck('asked_by'))->get()->keyBy('id');

        return array_values($requests->map(fn (DiscountRequest $r): array => [
            'id' => $r->id, 'patient' => $people->get($r->patient_id)?->name(), 'asker' => $staff->get($r->asked_by)?->name,
            'discount' => $r->draft['discount'], 'reason' => $r->draft['reason'], 'total' => $r->draft['expected'],
        ])->all());
    }
}
