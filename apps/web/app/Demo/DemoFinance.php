<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\CashDesk;
use App\Bills\Drawers;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Safe;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Files\Table;
use App\Finance\BankDesk;
use App\Finance\CentreCost;
use App\Finance\Costs;
use App\Finance\DoctorStatement;
use App\Finance\MoneyCheck;
use App\Finance\Months;
use App\Finance\ShareDesk;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Made-up money of five months: bills, costs, a bank file, and shares of two doctors. The month before last can be closed. */
final readonly class DemoFinance
{
    public function __construct(private Updates $updates, private Team $team, private Costs $costs, private BankDesk $bank, private ShareDesk $shares, private Months $months, private Drawers $drawers, private CashDesk $desk, private Safe $safe) {}

    /** @param  string  $phone  Of the second doctor, who can sign in and see the own share. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => Months::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();

        $doctor = $this->team->invite(($phone === '' ? Phone::madeUp() : Phone::from($phone)), 'Dr Anele Mokoena', ['doctor-and-solo-gp'], $owner);
        $doctor->update(['status' => 'active']);
        $first = $country->today()->startOfMonth()->subMonthsNoOverflow(4);
        $month = fn (int $ago): string => $country->today()->startOfMonth()->subMonthsNoOverflow($ago)->toDateString();
        $this->money($first, $country->today(), [$owner, $doctor]);

        $this->shares->agree($doctor, $first->toDateString(), ['basis' => 'paid', 'points' => 6_000, 'fixed' => 0, 'services' => [Service::query()->where('name', 'Injection')->sole()->id => ['cents' => 5_000]], 'words' => 'As in our contract.'], $owner);
        $this->shares->agree($owner, $first->toDateString(), ['basis' => 'billed', 'points' => 7_000, 'fixed' => -450_000, 'services' => [], 'words' => ''], $owner);
        $this->costsOf($first, $country, $owner);
        $this->bankFile($first, $country, $owner);

        foreach ([4, 3, 2] as $ago) {
            foreach ([$doctor, $owner] as $who) {
                $this->shares->send($who, $month($ago), $centre, $owner);
            }
        }

        // The two oldest months are finished. For the third the second doctor has not answered yet.
        foreach (DoctorStatement::newest()->get() as $s) {
            if ($s->month === $month(2) && $s->staff_member_id === $doctor->id) {
                continue;
            }

            $s->update(['state' => 'agreed', 'answered_at' => now()]);
            $s->month < $month(2) && $s->update(['paid_on' => Months::end($s->month)]);
        }

        $this->months->close($month(4), $centre, $owner);
        $this->months->close($month(3), $centre, $owner);
        $check = Update::query()->firstOrNew(['key' => MoneyCheck::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $check->state === 'done' || $check->fill(['state' => 'running', 'first' => [...$check->first, $centre->id]])->save();
        $this->updates->forget();
        $this->cash($country, $owner);
    }

    /** @param  list<StaffMember>  $doctors */
    private function money(Carbon $first, Carbon $today, array $doctors): void
    {
        $people = Patient::query()->orderBy('file_number')->get()->values();
        $services = Service::query()->whereIn('name', ['Doctor visit', 'Follow-up visit', 'Injection', 'Wound dressing'])->orderBy('name')->get()->values();
        $prices = ['Doctor visit' => 52_000, 'Follow-up visit' => 31_000, 'Injection' => 15_000, 'Wound dressing' => 26_000];
        [$number, $receipt, $n] = [(int) Bill::query()->max('number') + 900, (int) Payment::query()->max('number'), 0];

        for ($day = $first->copy(); $day->lessThan($today); $day->addDay()) {
            for ($i = 0; $i < ($day->isWeekend() ? 2 : 9); $i++) {
                $n++;
                $patient = $people[$n * 7 % $people->count()];
                $service = $services[[0, 0, 1, 2, 0, 3, 1][$n % 7]];
                $cents = $prices[$service->name];
                $doctor = $doctors[$n % 2];
                $scheme = $patient->medical_aid['scheme'] ?? null;
                $bill = Bill::create([
                    'number' => ++$number, 'patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'payer' => $patient->payer, 'day' => $day->toDateString(), 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'key' => (string) str()->uuid(), 'made_by' => $doctors[0]->id,
                    'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $doctor->name, 'medicalAid' => $patient->medical_aid, 'discountReason' => '', 'madeBy' => $doctors[0]->name],
                ]);
                BillLine::create(['bill_id' => $bill->id, 'service_id' => $service->id, 'name' => $service->name, 'quantity' => 1, 'price_cents' => $cents, 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => $service->vat_kind, 'vat_rate' => 0, 'vat_cents' => 0]);
                // One in sixteen is not paid.
                $n % 16 === 0 || Payment::create(['bill_id' => $bill->id, 'number' => ++$receipt, 'way' => $scheme !== null ? 'medical_aid' : ($n % 5 === 0 ? 'bank_transfer' : 'card'), 'amount_cents' => $cents, 'day' => $day->toDateString(), 'key' => (string) str()->uuid(), 'received_by' => $doctors[0]->id]);
            }
        }
    }

    private function costsOf(Carbon $first, Country $country, StaffMember $owner): void
    {
        $today = $country->today();
        $add = fn (string $kind, string $name, string $from, int $cents, Carbon $day, bool $repeats = false) => $this->costs->add(['kind' => $kind, 'name' => $name, 'from' => $from, 'words' => '', 'cents' => $cents, 'vat' => 0, 'day' => $day->toDateString(), 'due' => $day->copy()->addDays(7)->toDateString(), 'repeats' => $repeats, 'key' => (string) str()->uuid()], null, $country, $owner);
        $add('rent', 'Rent of the rooms', 'Main Road Properties', 890_000, $first->copy(), true);
        $add('office', 'Internet and phone', 'Kopano Fibre', 119_900, $first->copy(), true);
        $this->costs->bringRepeats($country);

        for ($month = $first->copy(); $month->lessThan($today); $month->addMonthNoOverflow()) {
            foreach ([['wages', 'Wages', '', 1_250_000, 24], ['laboratory', 'Blood tests', 'Vaal Laboratory', 286_000 + $month->month * 1_350, 19], ['stock', 'Gloves and dressings', 'Demo Medical Supplies', 114_300 + $month->month * 710, 11]] as [$kind, $name, $from, $cents, $on]) {
                $day = $month->copy()->setDay($on);
                $day->lessThan($today) && $add($kind, $name, $from, $cents, $day);
            }
        }

        // Somebody else wrote this one, so it waits.
        $desk = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true));
        CentreCost::create(['kind' => 'machines', 'about' => ['name' => 'Repair of the printer', 'from' => 'Quick Print Repairs', 'words' => 'It did not take the paper any more.'], 'cents' => 89_500, 'day' => $today->toDateString(), 'due_on' => $today->copy()->addDays(14)->toDateString(), 'made_by' => $desk->id, 'key' => (string) str()->uuid()]);
    }

    /** Twelve days with cash. On one of them R20 is missing, and after it every day is exact. One deposit is not seen yet. */
    private function cash(Country $country, StaffMember $owner): void
    {
        $desk = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true));
        $patient = Patient::query()->orderBy('file_number')->firstOrFail();
        $visit = Service::query()->where('name', 'Doctor visit')->sole();
        $now = Carbon::now();
        $before = Carbon::getTestNow();

        try {
            for ($ago = 12; $ago >= 1; $ago--) {
                Carbon::setTestNow($now->copy()->subDays($ago));
                $drawer = $this->drawers->start(50_000, $country, $desk);

                foreach ([52_000, 31_000] as $cents) {
                    $bill = Bill::create(['number' => (int) Bill::query()->max('number') + 1, 'patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'payer' => 'cash', 'day' => $country->today()->toDateString(), 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'key' => (string) str()->uuid(), 'made_by' => $desk->id,
                        'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $owner->name, 'medicalAid' => null, 'discountReason' => '', 'madeBy' => $desk->name]]);
                    BillLine::create(['bill_id' => $bill->id, 'service_id' => $visit->id, 'name' => $visit->name, 'quantity' => 1, 'price_cents' => $cents, 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => $visit->vat_kind, 'vat_rate' => 0, 'vat_cents' => 0]);
                    $this->desk->receive($bill, PayWay::Cash, $cents, (string) str()->uuid(), $country, $desk);
                }

                $this->drawers->count($drawer, [100 => $ago === 8 ? 1_310 : 1_330], (string) str()->uuid(), $country, $desk);

                if ($ago === 8) {
                    $this->drawers->explain($drawer, 'Gave '.Money::text(2_000).' too much change', $country, $desk);
                    $drawer->refresh()->state === 'waiting' && $this->drawers->answer($drawer, true, null, $country, $owner);
                }

                $ago === 5 && $this->safe->deposit(500_000, 'DEP 118', (string) str()->uuid(), $country, $desk);
            }
        } finally {
            Carbon::setTestNow($before);
        }
    }

    /** What a bank would write: card money as one sum a day later, transfers with a name, and costs going out. */
    private function bankFile(Carbon $first, Country $country, StaffMember $owner): void
    {
        $until = $country->today()->subDay()->toDateString();
        $lines = [];
        $add = function (string $day, string $words, int $cents) use (&$lines, $until): void {
            $day > $until || $lines[] = [$day, $words, Table::money($cents)];
        };
        $next = fn (string $day, int $n): string => Carbon::parse($day)->addDays($n)->toDateString();
        $names = Bill::query()->get()->mapWithKeys(fn (Bill $b): array => [$b->id => mb_strtoupper((string) ($b->details[$b->payer->value === 'medical_aid' ? 'medicalAid' : 'patient']['scheme'] ?? $b->details['patient']))]);

        foreach (Payment::query()->where('day', '>=', $first->toDateString())->where('way', 'card')->toBase()->selectRaw('day, sum(amount_cents) as cents')->groupBy('day')->orderBy('day')->get() as $i => $p) {
            // Every ninth time the bank keeps a fee.
            $add($next((string) $p->day, 1), 'CARD SETTLEMENT 0045', $i % 9 === 4 ? (int) round($p->cents * 0.975) : (int) $p->cents);
        }

        foreach (Payment::query()->where('day', '>=', $first->toDateString())->where('way', 'bank_transfer')->orderBy('number')->get() as $p) {
            $add($next($p->day, 2), "EFT {$names[$p->bill_id]}", $p->amount_cents);
        }

        // A medical aid pays all bills of a day as one sum.
        foreach (Payment::query()->where('day', '>=', $first->toDateString())->where('way', 'medical_aid')->orderBy('number')->get()->groupBy(fn (Payment $p): string => "{$p->day}|{$names[$p->bill_id]}") as $of => $some) {
            [$day, $scheme] = explode('|', (string) $of);
            $add($next($day, 2), "{$scheme} REMITTANCE", (int) $some->sum('amount_cents'));
        }

        foreach (CentreCost::query()->whereNotNull('approved_by')->get() as $c) {
            $add($next($c->day, 3), mb_strtoupper($c->about['from'] === '' ? $c->about['name'] : $c->about['from']), -$c->cents);
        }

        for ($month = $first->copy(); $month->toDateString() <= $until; $month->addMonthNoOverflow()) {
            $add($month->copy()->setDay(2)->toDateString(), 'MONTHLY ACCOUNT FEE', -18_500);
        }

        $rows = [['Account Number', '62000004417'], ['Date', 'Description', 'Amount'], ...$lines];
        $this->bank->read(implode("\n", array_map(fn (array $r): string => implode(',', array_map(Table::cell(...), $r)), $rows)), false, $country, $owner);
        $this->bank->matchSure($country, $owner);
    }
}
