<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimRules;
use App\Claims\ClaimService;
use App\Claims\CodeBook;
use App\Country\Country;
use App\Diary\Visit;
use App\Identity\Phone;
use App\Notes\Note;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Claims in every state. The codes are invented: no list of codes stands in this program, and none of these exists. */
final readonly class DemoClaims
{
    private const string CODES = "Code;Description;Valid_ICD10_ClinicalUse;Valid_ICD10_Primary;Gender\nQX1;Demo: cough;N;N;U\nQX1.0;Demo: cough, dry;Y;Y;U\nQX1.1;Demo: cough, with fever;Y;Y;U\nQX2.0;Demo: high blood pressure;Y;Y;U\nQX2.1;Demo: high blood pressure, in pregnancy;Y;Y;F\nQX3.0;Demo: sugar illness;Y;Y\nQX3.1;Demo: sugar illness, seen in the eyes;Y;N\nQX4.0;Demo: headache;Y;Y\nQX5.0;Demo: ear pain, left;Y;Y\nQX5.1;Demo: ear pain, right;Y;Y\nSX1.0;Demo: broken wrist;Y;Y\nWX1.0;Demo: fall from a ladder;Y;N\n";

    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private BillMaker $bills, private ClaimDesk $desk, private ClaimNumbers $numbers, private ClaimRules $rules, private CodeBook $codes) {}

    /** @param  string  $phone  Of a person who works with claims. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ClaimDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $clerk = $this->team->invite(Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Nomsa Zulu', ['billing-and-claims'], $owner);
        $clerk->update(['status' => 'active']);
        $this->codes->use($this->codes->load(self::CODES, 'Invented codes', 'Made up for this demo. None of these codes exists', $owner)->id, $owner);
        $this->numbers->save(['centre' => '1234567', 'people' => [$owner->id => ['practice' => '7654321', 'registration' => 'MP 0000001']]]);

        foreach (['Doctor visit' => 'DEMO1', 'Long doctor visit' => 'DEMO2', 'Follow-up visit' => 'DEMO3', 'Injection' => 'DEMO4', 'Blood sugar test' => 'DEMO5', 'Wound dressing' => 'DEMO6'] as $name => $code) {
            $service = Service::query()->where('name', $name)->first();
            $service === null || ClaimService::create(['service_id' => $service->id, 'code' => $code, 'referral' => $name === 'Long doctor visit']);
        }

        /** @var array<string, Patient> $made */
        $made = [];

        foreach ([['Thulani', 'Mabaso', '1969-02-11', 'male', 'Demo Scheme Blue'], ['Priya', 'Naidoo', '1983-07-23', 'female', 'Demo Scheme Green'], ['Annelise', 'Venter', '1957-12-05', 'female', 'Demo Scheme Red'], ['Bheki', 'Cele', '1990-04-30', 'male', 'Demo Scheme Gold'], ['Grace', 'Molefe', '2001-10-08', 'female', 'Demo Scheme White'], ['Willem', 'Fourie', '1974-01-19', 'male', 'Demo Scheme Blue']] as $i => [$first, $last, $born, $sex, $scheme]) {
            $made[$first] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, '+2772555090'.$i, 'medical_aid', ['scheme' => $scheme, 'plan' => '', 'member' => (string) (52_000_100 + $i), 'dependant' => '0'.($i % 2)]), [], 40, $owner);
            $i === 4 || $this->desk->member($made[$first], "{$last} ".$first[0]);
            $i === 4 || $this->desk->agree($made[$first], true, $i % 2 === 0 ? 'paper' : 'here', $centre, $owner);
        }

        $answer = fn (string $who, string $active, string $left, ?int $cents) => $this->desk->asked($made[$who], ['way' => 'phone', 'active' => $active, 'left' => $left, 'cents' => $cents, 'reference' => 'BC '.random_int(1000, 9999), 'words' => '', 'key' => (string) str()->uuid()], $centre, $owner);
        $answer('Thulani', 'yes', 'enough', 240_000);
        $answer('Priya', 'yes', 'part', 30_000);
        $answer('Annelise', 'yes', 'enough', null);
        $answer('Willem', 'no', 'unknown', null);
        $claim = fn (string $who, string $service, int $daysAgo = 0): Claim => $this->claim($made[$who], $service, $daysAgo, $centre, $country, $owner);
        $codes = fn (Claim $c, string ...$some) => $this->desk->confirm($c->id, array_values(array_map(fn (string $x): array => ['code' => $x, 'words' => $this->codes->look([$x])[$x]['words'] ?? ''], $some)), $owner);
        $all = fn (Claim $c) => $this->desk->ready($c->id, array_keys(array_filter($this->rules->problems, fn (array $p): bool => ! $p['stop'])), $centre, $owner);

        // Two wait for the code. One of them has a note of today.
        $claim('Thulani', 'Doctor visit');
        Note::create(['patient_id' => $made['Thulani']->id, 'written_by' => $owner->id, 'body' => ['reason' => 'Cough', 'think' => 'Dry cough for a week, no fever'], 'closed' => false, 'about_day' => $country->today()->toDateString(), 'key' => (string) str()->uuid()]);
        $claim('Bheki', 'Follow-up visit', 104);
        // To repair, each for another reason.
        $codes($claim('Grace', 'Doctor visit', 3), 'QX5.0');
        $codes($claim('Willem', 'Wound dressing', 9), 'SX1.0');
        // Nothing stops it, somebody only has to look.
        $codes($claim('Priya', 'Doctor visit', 1), 'QX2.0');
        // Finished, and one that was sent.
        $codes($ready = $claim('Annelise', 'Doctor visit', 2), 'QX3.0');
        $all($ready);
        $codes($sent = $claim('Annelise', 'Blood sugar test', 12), 'QX3.0');
        $all($sent);
        $this->desk->given($sent->id, 'site', $country->today()->subDays(11)->toDateString(), 'WEB 4411', $centre, $owner);

        // The weeks before.
        foreach ([4, 6, 5, 7, 6, 8, 7] as $week => $many) {
            foreach (range(1, $many) as $i) {
                $day = now()->subWeeks(7 - $week)->startOfWeek()->addDays($i % 5)->addHours(9);
                $old = $this->claim($made['Annelise'], 'Follow-up visit', 0, $centre, $country, $owner, false);
                $old->forceFill(['state' => 'closed', 'closed' => 'self', 'created_at' => $day, 'first_ready_at' => $i % 4 === 0 ? null : $day, 'updated_at' => $day])->saveQuietly(['timestamps' => false]);
            }
        }
    }

    /** With a visit on that day. A bill is always of today, so the claim gets the older day by hand. */
    private function claim(Patient $patient, string $service, int $daysAgo, Centre $centre, Country $country, StaffMember $owner, bool $seen = true): Claim
    {
        $what = Service::query()->where('name', $service)->firstOrFail();
        $day = $country->today()->subDays($daysAgo);
        $start = $day->copy()->addHours(19)->utc();
        $visit = ! $seen ? null : Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'service_id' => $what->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(5), 'state' => 'done', 'key' => (string) str()->uuid(), 'booked_by' => $owner->id]);
        $cents = PriceList::load()->on($country->today()->toDateString(), $what->id, Payer::MedicalAid) ?? 0;
        $bill = $this->bills->make(new BillDraft($patient->id, Payer::MedicalAid->value, $owner->id, [['service' => $what->id, 'quantity' => 1]], '', '', '', $cents, (string) str()->uuid(), $visit?->id), $centre, $owner);

        return Claim::query()->where('bill_id', $bill instanceof Bill ? $bill->id : '')->sole();
    }
}
