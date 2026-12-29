<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\PayWay;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Admission;
use App\Wards\AdmissionDesk;
use App\Wards\DepositDesk;
use App\Wards\PlanDesk;
use App\Wards\Stay;
use App\Wards\StayAnswer;
use App\Wards\StayForm;
use App\Wards\StayPaper;
use App\Wards\StayPlan;
use App\Wards\StayThing;
use App\Wards\ValuableDesk;
use App\Wards\Ward;
use Illuminate\Support\Facades\DB;

/** People who come for a stay in the next days. After DemoWards. Everything is made up, and no lawyer has read the papers. */
final readonly class DemoComing
{
    public function __construct(private Updates $updates, private PlanDesk $desk, private PatientBook $patients, private AdmissionDesk $taking, private DepositDesk $deposits, private ValuableDesk $things, private DemoStayPrices $prices) {}

    /** @param  string  $phone  Phone of a patient who can prepare. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => PlanDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $this->desk->paper(null, 'Rules of our house', "Made-up example, no lawyer has read it.\n\nVisitors may come from 14:00 to 19:00. Please do not smoke in the house and in the garden. Leave jewellery and large amounts of money at home.", 'You can still come. We talk about it with you.', $owner);
        $this->desk->paper(null, 'Who may know that you are here', "Made-up example, no lawyer has read it.\n\nWhen somebody calls and asks for you, may we say that you are here? We never say why.", 'We tell nobody. Then your family has to hear it from you.', $owner);
        array_map(fn (string $w) => $this->desk->thing($w, $owner), ['Your ID', 'Your medical aid card', 'All your medicines, in their boxes', 'Night clothes and slippers', 'A charger for your phone', 'Something to read']);
        $wards = Ward::query()->get()->pluck('id', 'name');
        $today = $country->today();
        // Names are encrypted, so they are compared here.
        $doctor = StaffMember::query()->where('status', 'active')->get()->first(fn (StaffMember $m): bool => $m->name === 'Dr Themba Zulu')?->id;
        $plan = function (Patient $p, int $in, string $time, ?int $nights, string $ward) use ($today, $wards, $doctor, $owner, $centre): StayPlan {
            return $this->desk->plan($p->id, ['day' => $today->copy()->addDays($in)->toDateString(), 'time' => $time, 'nights' => $nights, 'ward' => $wards[$ward] ?? null, 'doctor' => $doctor, 'why' => 'Made-up reason. Nobody real is behind it.'], (string) str()->uuid(), $centre, $owner)['plan'];
        };
        $new = fn (string $first, string $last, string $born, string $sex, ?string $phone = null): Patient => $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, $phone, 'cash', null, $phone === null ? null : 'yes'), [], 40, $owner);
        $papers = array_values(StayPaper::query()->where('active', true)->orderBy('place')->get()->all());

        foreach ([['Hendrik', 'Smit', '1951-03-09', 'male', 0, '07:30', 2, 'Ward B', true, [true, true]], ['Zinhle', 'Buthelezi', '1990-10-22', 'female', 1, '08:00', 0, 'Ward B', true, [true, false]], ['Farouk', 'Davids', '1966-12-01', 'male', 2, '07:00', 3, 'Ward A', true, [true]], ['Miriam', 'Goldberg', '1944-06-17', 'female', 5, '10:00', null, 'Ward A', false, []]] as [$first, $last, $born, $sex, $in, $time, $nights, $ward, $form, $answers]) {
            $p = $plan($new($first, $last, $born, $sex), $in, $time, $nights, $ward);
            $form && StayForm::create(['plan_id' => $p->id, 'health' => ['medicines' => 'Made-up tablet A, 1 in the morning', 'allergies' => '', 'more' => ''], 'about' => ['callName' => 'Somebody Invented', 'callPhone' => '010 000 0000', 'callWho' => 'Neighbour', 'food' => 'No pork', 'help' => ''], 'filled_at' => now()->subHours(20)]);

            foreach ($answers as $i => $yes) {
                StayAnswer::create(['plan_id' => $p->id, 'paper_id' => $papers[$i]->id, 'answer' => $yes, 'by' => "{$first} {$last}"]);
            }

            $nights === null || $this->desk->cost($p->id, 2_450_000, 180_000, 320_000, 'Medicine that you take home.', $owner);
        }

        $this->admissions($centre, $country);
        $this->prices->fill($centre, $country);

        if ($phone === '') {
            return;
        }

        $account = Account::forPhone(Phone::from($phone));
        $person = $account->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);
        $file = $new('Nomvula', 'Sibiya', '1983-02-25', 'female', (string) Phone::from($phone));
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $file->id, 'checked_at' => now(), 'sees_all' => true]);
        $mine = $plan($file, 3, '07:30', 2, 'Ward B');
        $this->prices->count($mine, 250_000, 410_000, 'Medicine that you take home, and doctors who send their own bill.', $owner);
        $first = StayThing::query()->where('active', true)->orderBy('place')->value('id');
        StayForm::create(['plan_id' => $mine->id, 'packed' => [$first]]);
        $of = $this->taking->open($mine->id, null);
        $this->taking->permission($of->id, ['state' => 'yes', 'number' => 'TEST-4711', 'until' => null, 'days' => 2, 'who' => 'Made-up person on the phone', 'words' => null], (string) str()->uuid(), $owner);
        $this->deposits->ask($of->id, 250_000, 'Made-up example. For what your medical aid does not pay.', $country, $owner);
    }

    /** People who are here: most with a band, one whom nobody knows, and one who left something behind. */
    private function admissions(Centre $centre, Country $country): void
    {
        $row = Update::query()->firstOrNew(['key' => AdmissionDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $team = StaffMember::query()->where('status', 'active')->get()->keyBy('name');
        [$desk, $nurse] = [$team['Zodwa Mthembu'] ?? null, $team['Sister Grace Moloi'] ?? null];

        if ($desk === null || $nurse === null) {
            return;
        }

        $key = fn (): string => (string) str()->uuid();
        $known = fn (Admission $of) => $this->taking->band($of->id, ['unknown' => false, 'name' => true, 'born' => $this->taking->patient($of)->birth_date, 'document' => 'id', 'told' => 'patient', 'words' => null, 'why' => null], $key(), $nurse);
        $here = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->get()->all();

        foreach ($here as $i => $stay) {
            $of = $this->taking->open(null, $stay->id);

            if ($i === 0) {
                continue;
            }

            if ($i === 1) {
                $this->taking->band($of->id, ['unknown' => true, 'name' => false, 'born' => null, 'document' => null, 'told' => 'nobody', 'words' => 'Made-up: tall, blue shirt, found at the bus stop', 'why' => null], $key(), $nurse);

                continue;
            }

            $known($of);
            $i === 2 && $this->things->take($of->id, ['Ring, yellow metal', 'Phone, black, crack in the corner'], 'Safe of Ward A, bag 14', $nurse->id, $desk);
            $i === 3 && $this->taking->permission($of->id, ['state' => 'yes', 'number' => 'TEST-1200', 'until' => null, 'days' => 1, 'who' => 'Made-up letter', 'words' => null], $key(), $desk);
            $i === 4 && $this->deposits->ask($of->id, 400_000, 'Made-up example.', $country, $desk);
        }

        $gone = Stay::query()->where('state', 'gone')->orderByDesc('ended_at')->orderByDesc('id')->first();
        $card = StaffMember::query()->where('status', 'active')->orderBy('created_at')->orderBy('id')->firstOrFail();
        $gone === null || $this->deposits->receive($this->taking->open(null, $gone->id)->id, PayWay::Card, 150_000, $key(), $country, $card);
    }
}
