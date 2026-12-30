<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\PayWay;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Finance\Months;
use App\Identity\Account;
use App\Identity\Phone;
use App\Matching\RemitDesk;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\StayFinal\FinalDesk;
use App\StayFinal\Found;
use App\StayFinal\StayFinal;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\AdmissionDesk;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\CaseDesk;
use App\Wards\DepositDesk;
use App\Wards\Stay;
use App\Wards\StayCost;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Support\Facades\DB;

/** Bills of stays: one to write, one draft with a hole, one that is closed. After DemoStayPrices. Every price and every person is made up. */
final readonly class DemoStayFinal
{
    public function __construct(private Updates $updates, private FinalDesk $desk, private Found $found, private Team $team, private PatientBook $patients, private AdmissionDesk $admissions, private DepositDesk $deposits) {}

    /** @param  string  $phone  Of the patient who reads the bill. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([CaseDesk::UPDATE, FinalDesk::UPDATE, OwnMoney::UPDATE, RemitDesk::UPDATE, Months::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $clerk = $this->team->invite(Phone::madeUp(), 'Bella Mokoena', ['billing-and-claims'], $owner);
        $clerk->update(['status' => 'active']);
        $case = StaffMember::query()->get()->firstWhere('name', 'Carl Case') ?? $owner;
        $key = fn (): string => (string) str()->uuid();

        // Before this page there were bills by hand.
        foreach (Stay::query()->where('state', 'gone')->orderByDesc('ended_at')->orderByDesc('id')->limit(5)->get() as $s) {
            $this->desk->none($s->id, 'Made-up example: the bill was made by hand', $key(), $clerk);
        }

        $list = StayList::query()->whereNull('scheme')->where('state', 'agreed')->orderBy('starts_on')->firstOrFail();
        $items = StayItem::query()->pluck('id', 'name');
        $write = function (Stay $s, array $more, ?string $words) use ($list, $centre, $country, $case, $key): void {
            /** @var list<array{item: string, count: int, why: string}> $lines */
            $lines = $more;

            foreach ($this->found->of($s, $centre, $country)['counts'] as $id => $n) {
                $lines[] = ['item' => $id, 'count' => $n, 'why' => ''];
            }

            $this->desk->write($s->id, ['list' => $list->id, 'lines' => $lines, 'left' => [], 'words' => $words, 'key' => $key()], $centre, $case);
        };

        $done = $this->stay('Nomvula', 'Khumalo', '1986-05-17', 'female', [['Ward A', 100, 52], ['Ward B', 52, 28]], $phone, $owner);
        $plan = StayPlan::create(['patient_id' => $done->patient_id, 'day' => $country->today()->subDays(4)->toDateString(), 'nights' => 3, 'why' => 'Made-up reason.', 'state' => 'here', 'stay_id' => $done->id, 'made_by' => $owner->id, 'ended_by' => $owner->id, 'ended_at' => $done->in_at, 'key' => $key()]);
        StayCost::create(['plan_id' => $plan->id, 'total_cents' => 1_100_000, 'least_cents' => 900_000, 'most_cents' => 1_100_000, 'made_by' => $owner->id]);
        $admission = $this->admissions->open(null, $done->id);
        $this->deposits->receive($admission->id, PayWay::Card, 500_000, $key(), $country, $owner);
        $write($done, [['item' => (string) $items['Material for an operation'], 'count' => 1, 'why' => 'Made-up example: written on the paper of the theatre']], 'Made-up example: the material is for the small operation on the second day.');
        $this->desk->close($done->id, StayFinal::query()->where('stay_id', $done->id)->whereNull('off_at')->sole()->id, '', $centre, $clerk);
        $this->desk->deposit($done->id, $key(), $centre, $clerk);

        if ($phone !== '') {
            $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Khumalo', 'birth_date' => '1986-05-17']);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $done->patient_id, 'checked_at' => now(), 'sees_all' => true]);
        }

        // The hospital has no price for a night with the mothers.
        $write($this->stay('Palesa', 'Radebe', '1995-11-08', 'female', [['Mothers', 74, 50], ['Ward A', 50, 25]], '', $owner), [], null);
        $open = $this->stay('Johan', 'Botha', '1961-02-03', 'male', [['Ward A', 78, 30], ['Ward B', 30, 1]], '', $owner);
        $this->other($open, $country, $owner);
    }

    /** @param  list<array{string, int, int}>  $beds  Ward, and from and until so many hours ago */
    private function stay(string $first, string $last, string $born, string $sex, array $beds, string $phone, StaffMember $owner): Stay
    {
        $patient = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, $phone === '' ? null : (string) Phone::from($phone), 'cash', null), [], 40, $owner);
        [$in, $out] = [now()->subHours($beds[0][1]), now()->subHours($beds[count($beds) - 1][2])];
        $stay = Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $patient->id, 'state' => 'gone', 'way' => 'home', 'why' => 'Made-up reason. Nobody real is behind it.', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_by' => $owner->id, 'in_at' => $in, 'ready_by' => $owner->id, 'ready_at' => $out, 'ended_by' => $owner->id, 'ended_at' => $out, 'key' => (string) str()->uuid()]);

        foreach ($beds as [$ward, $from, $until]) {
            $bed = Bed::query()->firstOrCreate(['ward_id' => Ward::query()->where('name', $ward)->sole()->id, 'name' => "Side {$last}"]);
            BedTime::create(['stay_id' => $stay->id, 'patient_id' => $patient->id, 'bed_id' => $bed->id, 'from_at' => now()->subHours($from), 'until_at' => now()->subHours($until), 'given_by' => $owner->id, 'freed_by' => $owner->id]);
        }

        return $stay;
    }

    /** A bill of the desk from the same days, so somebody has to look if something stands twice. */
    private function other(Stay $stay, Country $country, StaffMember $owner): void
    {
        $patient = Patient::query()->findOrFail($stay->patient_id);
        $service = Service::query()->where('name', 'Doctor visit')->sole();
        $bill = Bill::create(['number' => max(1000, (int) Bill::query()->max('number')) + 1, 'patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'payer' => 'cash', 'day' => $country->today()->subDays(2)->toDateString(), 'total_cents' => 45_000, 'vat_cents' => 0, 'discount_cents' => 0, 'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $owner->name, 'medicalAid' => null, 'discountReason' => '', 'madeBy' => $owner->name], 'key' => (string) str()->uuid(), 'made_by' => $owner->id]);
        BillLine::create(['bill_id' => $bill->id, 'service_id' => $service->id, 'name' => $service->name, 'quantity' => 1, 'price_cents' => 45_000, 'discount_cents' => 0, 'amount_cents' => 45_000, 'vat_kind' => 'exempt', 'vat_rate' => 0, 'vat_cents' => 0]);
    }
}
