<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimRules;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\OwnPart\OwnMoney;
use App\OwnPart\OwnPart;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** What patients pay themselves. Goes on top of DemoClaims. People, amounts and answers of medical aids are made up, and no money moves. */
final readonly class DemoMoney
{
    public function __construct(private Updates $updates, private PatientBook $patients, private BillMaker $bills, private ClaimDesk $desk, private ClaimRules $rules, private CashDesk $cash, private OwnMoney $money) {}

    /** @param  string  $phone  Of a patient with a child */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => OwnMoney::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        CentreConnection::query()->firstOrCreate(['kind' => 'online'], ['service' => 'test', 'keys' => ['word' => 'yes'], 'active' => true, 'test_ok' => true, 'tested_at' => now()]);
        $phone = (string) ($phone === '' ? Phone::madeUp() : Phone::from($phone));
        $key = fn (): string => (string) str()->uuid();
        $aid = fn (Bill $b, int $cents) => $this->cash->receive($b, PayWay::MedicalAid, $cents, $key(), $country, $owner);

        $nomvula = $this->person('Nomvula', 'Khoza', '1989-06-14', 'female', $phone, '64000101', 'self', $centre, $owner);
        $thabiso = $this->person('Thabiso', 'Khoza', '2019-03-02', 'male', $phone, '64000101', 'child', $centre, $owner);
        $this->desk->asked($nomvula, ['way' => 'phone', 'active' => 'yes', 'left' => 'part', 'cents' => 30_000, 'reference' => 'BC 2044', 'words' => '', 'key' => $key()], $centre, $owner);

        // Of the family: one to pay, one at the medical aid, one that is settled, one where the rest is not decided.
        $own = $this->sent($nomvula, 'Doctor visit', $centre, $country, $owner);
        $aid($own, $own->total_cents - 14_500);
        $this->money->set($own->id, 14_500, 'left', 'You can also pay in two parts. Just ask us.', true, $owner);
        $this->money->ask($own, 'My medical aid said that I have '.Money::text(30_000).' left. Why do I pay this?', 'Nomvula', $key());
        $this->sent($thabiso, 'Follow-up visit', $centre, $country, $owner);
        $aid($paid = $this->sent($thabiso, 'Blood sugar test', $centre, $country, $owner), $paid->open());

        // Others, for the desk.
        foreach ([['Lerato', 'Mokoena', '1994-01-20', 'female', 12_000, 'price', 2], ['Johan', 'Vermeulen', '1961-10-08', 'male', 21_000, 'rule', 11], ['Fatima', 'Jacobs', '1979-08-17', 'female', 18_000, 'left', 38], ['Sizwe', 'Mthembu', '1985-05-29', 'male', 9_000, 'price', 19], ['Carla', 'Pillay', '1998-12-01', 'female', 16_000, 'left', 30]] as $i => [$first, $last, $born, $sex, $cents, $why, $days]) {
            $p = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, Phone::demo('060'.$i), 'medical_aid', ['scheme' => ['Demo Scheme Blue', 'Demo Scheme Red', 'Demo Scheme Gold', 'Demo Scheme White', 'Demo Scheme Red'][$i], 'plan' => '', 'member' => '6500020'.$i, 'dependant' => '00']), [], 40, $owner);
            $this->desk->member($p, "{$last} ".$first[0]);
            $this->desk->agree($p, true, 'paper', $centre, $owner);
            $bill = $this->sent($p, 'Doctor visit', $centre, $country, $owner);
            $aid($bill, $bill->total_cents - $cents);
            $this->money->set($bill->id, $cents, $why, '', true, $owner);
            OwnPart::query()->where('bill_id', $bill->id)->update(['created_at' => now()->subDays($days)]);

            if ($i > 2) {
                $this->cash->receive($bill, PayWay::Card, $cents, $key(), $country, $owner);
            }
        }

        foreach ([['Musa', 'Ndlovu', '1976-02-11', 'male', 11_000], ['Anele', 'Sibiya', '1992-09-03', 'female', 8_500]] as $i => [$first, $last, $born, $sex, $rest]) {
            $p = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, Phone::demo('065'.$i), 'medical_aid', ['scheme' => 'Demo Scheme Blue', 'plan' => '', 'member' => '6500030'.$i, 'dependant' => '00']), [], 40, $owner);
            $this->desk->member($p, "{$last} ".$first[0]);
            $this->desk->agree($p, true, 'paper', $centre, $owner);
            $bill = $this->sent($p, 'Doctor visit', $centre, $country, $owner);
            $aid($bill, $bill->total_cents - $rest);
        }
    }

    private function person(string $first, string $last, string $born, string $sex, string $phone, string $member, string $relation, Centre $centre, StaffMember $owner): Patient
    {
        $file = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, $phone, 'medical_aid', ['scheme' => 'Demo Scheme Gold', 'plan' => '', 'member' => $member, 'dependant' => $relation === 'self' ? '00' : '01'], 'yes'), [], 40, $owner);
        // The birth date is locked in the database, so the computer compares names here.
        $mine = Account::forPhone(Phone::from($phone));
        $person = $mine->people()->get()->first(fn ($p): bool => $p->first_name === $first && $p->last_name === $last) ?? $mine->people()->create(['relation' => $relation, 'birth_date' => $born, 'first_name' => $first, 'last_name' => $last]);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $file->id, 'checked_at' => now(), 'sees_all' => true]);
        $this->desk->member($file, 'Khoza N');
        $this->desk->agree($file, true, 'here', $centre, $owner);

        return $file;
    }

    /** A bill of which the claim is with the medical aid. The code of the illness is invented. */
    private function sent(Patient $patient, string $service, Centre $centre, Country $country, StaffMember $owner): Bill
    {
        $what = Service::query()->where('name', $service)->firstOrFail();
        $cents = PriceList::load()->on($country->today()->toDateString(), $what->id, Payer::MedicalAid) ?? 0;
        $bill = $this->bills->make(new BillDraft($patient->id, Payer::MedicalAid->value, $owner->id, [['service' => $what->id, 'quantity' => 1]], '', '', '', $cents, (string) str()->uuid()), $centre, $owner);
        $claim = Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
        $this->desk->confirm($claim->id, [['code' => 'QX1.0', 'words' => 'Demo: cough, dry']], $owner);
        $this->desk->ready($claim->id, array_keys(array_filter($this->rules->problems, fn (array $p): bool => ! $p['stop'])), $centre, $owner);
        $this->desk->given($claim->id, 'site', $country->today()->toDateString(), 'WEB '.random_int(1000, 9999), $centre, $owner);

        return Bill::query()->with(['payments', 'creditNote'])->findOrFail($claim->bill_id);
    }
}
