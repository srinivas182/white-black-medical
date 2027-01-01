<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillLine;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\Drawer;
use App\Bills\DrawerCount;
use App\Bills\DrawerMove;
use App\Bills\Drawers;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\SafeMove;
use App\Booking\BookingPlanner;
use App\Booking\CareLink;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Demo\DemoAccess;
use App\Demo\DemoAfterCare;
use App\Demo\DemoAfterHome;
use App\Demo\DemoAhead;
use App\Demo\DemoAmbulances;
use App\Demo\DemoAnswers;
use App\Demo\DemoBedBoard;
use App\Demo\DemoBench;
use App\Demo\DemoBetter;
use App\Demo\DemoBillCheck;
use App\Demo\DemoCases;
use App\Demo\DemoChecks;
use App\Demo\DemoClaims;
use App\Demo\DemoCloseCare;
use App\Demo\DemoCodes;
use App\Demo\DemoComing;
use App\Demo\DemoCount;
use App\Demo\DemoDesk;
use App\Demo\DemoEmergencyBoard;
use App\Demo\DemoEmployers;
use App\Demo\DemoExchange;
use App\Demo\DemoFailures;
use App\Demo\DemoFamilyNews;
use App\Demo\DemoFinance;
use App\Demo\DemoFirstDays;
use App\Demo\DemoFirstHour;
use App\Demo\DemoFollow;
use App\Demo\DemoGoingHome;
use App\Demo\DemoHospitalApp;
use App\Demo\DemoHospitalDay;
use App\Demo\DemoHospitalReport;
use App\Demo\DemoImaging;
use App\Demo\DemoInbox;
use App\Demo\DemoInspections;
use App\Demo\DemoJobs;
use App\Demo\DemoLab;
use App\Demo\DemoLabQuality;
use App\Demo\DemoLabTrial;
use App\Demo\DemoLessons;
use App\Demo\DemoLetters;
use App\Demo\DemoLibrary;
use App\Demo\DemoLink;
use App\Demo\DemoLocalLab;
use App\Demo\DemoLocalMoney;
use App\Demo\DemoLocalRules;
use App\Demo\DemoMachines;
use App\Demo\DemoMatching;
use App\Demo\DemoMedicineRound;
use App\Demo\DemoMoney;
use App\Demo\DemoMoneyDay;
use App\Demo\DemoMonitors;
use App\Demo\DemoNotes;
use App\Demo\DemoOperations;
use App\Demo\DemoOutside;
use App\Demo\DemoOwnStart;
use App\Demo\DemoPeopleCare;
use App\Demo\DemoProgrammes;
use App\Demo\DemoProof;
use App\Demo\DemoQuality;
use App\Demo\DemoReading;
use App\Demo\DemoRepeats;
use App\Demo\DemoReports;
use App\Demo\DemoSays;
use App\Demo\DemoScripts;
use App\Demo\DemoShelf;
use App\Demo\DemoSigning;
use App\Demo\DemoSleep;
use App\Demo\DemoSpecialists;
use App\Demo\DemoStart;
use App\Demo\DemoStayClaims;
use App\Demo\DemoStayFinal;
use App\Demo\DemoStayMedicines;
use App\Demo\DemoSteps;
use App\Demo\DemoTalks;
use App\Demo\DemoTestWords;
use App\Demo\DemoTheatre;
use App\Demo\DemoTheatreStock;
use App\Demo\DemoTrial;
use App\Demo\DemoTrips;
use App\Demo\DemoWardLead;
use App\Demo\DemoWardNurse;
use App\Demo\DemoWardPaper;
use App\Demo\DemoWardPilot;
use App\Demo\DemoWardPlan;
use App\Demo\DemoWardRound;
use App\Demo\DemoWards;
use App\Demo\DemoWardScans;
use App\Demo\DemoWardStock;
use App\Demo\DemoWork;
use App\Diary\Room;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Person;
use App\Identity\Phone;
use App\Look\Looks;
use App\Packages\Invoice;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Patients\SouthAfricanId;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Queue\QueueBook;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** A centre with made-up people and prices, for demos and browser tests. */
#[Signature('demo:centre {phone : Phone of the owner} {name=Sunrise Medical Centre} {--empty : Without services} {--online : With the test service for online payment} {--look : With an own logo and colour} {--letters= : With an own laboratory and results in plain words, and this phone for a patient} {--lab-trial= : An own laboratory beside an old system for two weeks, and this phone for the quality lead, or empty} {--claims= : With claims for medical aids, and an invented list of codes. The phone of a person who works with claims, or empty} {--money= : With claims, own parts of patients and a question about a bill, and this phone for a patient} {--trips= : With emergency trips, and this phone for a paramedic, or empty} {--beds= : A hospital with wards, and this phone for the bed manager, or empty} {--coming= : With --beds: people who come soon, and this phone for a patient who prepares, or empty} {--access= : With --beds: a rule who opens patients of which ward, and this phone for a nurse of Ward A, or empty} {--cleans= : With --beds: what beds have, a held bed and two weeks of cleaning, and this phone for somebody who cleans, or empty} {--cases= : With --beds and --coming: days of the medical aids, questions for more, and costs. Phone of the patient, or empty} {--paper : With --beds: a time without network, half typed in, and two practices} {--failures : Plans for a failure, practices, and calls to the support. Only together with --beds. With --quality one task is given} {--hospital-app : My hospital in one place, and made-up weeks behind it. Only together with --coming and --day} {--money-day : Money today: what waits, the first bills, and days that agree. Only together with --stay-bill} {--local-money : A made-up way to pay with payments of two weeks, and a made-up change of the tax} {--library : With the library for centres} {--lessons : With lessons, a starter set and how others set it} {--own-free : Began by its owner alone, with free days now} {--local-lab : With common names of tests, a second laboratory, and a file with results. Needs --tests and --outside} {--country-rules : A made-up paper of the country, numbers at the council, and the first practice} {--first-days : Theatre in its first days, and the emergency department before them. Only together with --theatre and --first-hour} {--ward-plan : Ward by ward, with days, champions and questions. Only together with --beds} {--ward-pilot : Two wards beside an old system that never existed. Only together with --beds} {--round= : With --beds: rounds, sets of orders and calls. Phone of a ward doctor} {--nurse= : With --beds and --round: tasks by the hour, measurements and a made-up warning score. Phone of a ward nurse} {--day= : With --beds, --round and --nurse: a menu, wishes and questions of patients. Phone of a patient who is in hospital now} {--medicines= : With --beds and --round: made-up medicines, questions and lists. Phone of a hospital pharmacist} {--scans : With --beds and --coming: scans, own labels, scanners and their tests} {--ambulances= : With two ambulance services, and this phone for a control room, or empty} {--ambulance-crew= : With --ambulances: the phone of a driver} {--first-hour= : With an emergency department, and this phone for a nurse there, or empty} {--first-hour-doctor= : With --first-hour: the phone of a doctor} {--operations= : Somebody comes for an operation. Phone of a surgeon there, or empty. Only together with --coming} {--theatre : Operations of today, with yes, mark, checks and notes. Only together with --operations} {--theatre-stock= : Implants, times and goods of a vendor. Phone of the theatre manager, and of somebody of a demo vendor if there is one. Or empty. Only together with --theatre} {--monitors : Made-up monitors with numbers. Only together with --theatre} {--hospital-report : More than a year of stays, for the report about beds, waits and infections. Only together with --beds} {--stay-bill= : Bills of stays: to write, a draft, and one that is closed. Phone of the patient who reads it, or empty. Only together with --beds and --coming} {--bill-check : Bills of an old system beside ours, and a price that waits for a second person. Only together with --stay-bill} {--lead= : Levels of care, risks by bed and who is missing. Phone of a ward manager, or empty. Only together with --nurse} {--stay-claims : Claims of whole stays, one with an answer. Only together with --claims, --theatre-stock and --stay-bill} {--says= : What families say. Phone of a patient who wrote one of them, or empty} {--jobs= : Jobs for porters, trays, and who can go home. Phone of a porter, or empty. Only together with --day} {--leaving= : Phone of the discharge coordinator. Only together with --jobs} {--close : Chart by the hour, wishes, and somebody who has died. Only together with --nurse} {--home : Pages for going home. Only together with --day} {--after-home= : With --after: phone of the patient who is at home again, when somebody else is still in hospital} {--after : Some days after going home. Only together with --home. The patient of --day has gone home then} {--sleep : Anaesthesia and recovery. Only together with --theatre} {--count : Count, samples and plan of the theatre. Only together with --theatre} {--emergency-board : With colours and bays, only together with --first-hour} {--after-care= : With --first-hour: the money after it, and this phone for a person who works with bills, or empty} {--giving : With --medicines: the medicine round, with hours around now} {--cupboards= : With --beds and --shelf: cupboards of the wards and two weeks of taking things out. Phone of a second nurse, or empty} {--news= : With --beds: who of the family may be told, two weeks of news and times for visits, and this phone for a son, or empty} {--card= : Together with trips, an emergency card for a patient with this phone} {--proof : Together with claims, answers and money, papers and letters for medical aids} {--matching : Together with claims, link, answers and money, payments of medical aids with a bank file, and payment plans} {--trial : Together with claims, link and answers, three made-up medical aids compared with another system} {--better : Together with claims, link and answers, the first tries and own checks} {--codes : Together with claims, help with codes and two months of it} {--link : Together with claims, the link to the medical aids with the test switch} {--employers= : With employers, groups and papers about work. The phone of a person at an employer, or empty} {--lab-quality= : With an own laboratory, and two months of its quality. The phone of the quality lead, or empty} {--exchange : Together with --letters, other systems that read here} {--answers : Together with claims and the link, 20 claims to send and answers of the last weeks} {--follow= : With things to do for patients, tests from the note and a result that cannot wait, and this phone for a patient} {--imaging= : With machines for X-ray and scans, and this phone for a radiographer} {--reading= : With machines, and a list of pictures that wait for a report. The phone of a radiologist} {--history : With bills of the last two months} {--late : An invoice of HQ is late and the add-ons are closed} {--scripts : With prescriptions and the test services for signature and medicine check} {--helped : With drafts by the computer, a clinical associate and a note that waits for a doctor} {--steps : With own steps for a visit, and people on the way} {--talks : With questions between doctors} {--reports : With many patients and visits of the last 14 months} {--specialists : A dentist, an optometrist and a therapist with patients} {--treated= : Phone of a patient who sees the plan, glasses and exercises} {--work= : With days off, trainings and calls. Phone of a call-centre agent, can be empty} {--people= : Counsellor, births and home visits. The phone of a health worker, or empty} {--tests= : With tests and samples on the way. The phone of a person who takes samples} {--desk= : A full morning for the desk without internet. The phone of a second person at reception} {--finance= : With costs, a bank file and shares. The phone of a doctor who sees the own share} {--programmes : With patients on care programmes} {--family= : With programmes, and a mother with this phone number who sees the one of her baby} {--quality= : With rounds, tasks, lessons and infections. Phone of a quality lead} {--checks : Together with quality, walks with photos, policies and risks} {--results= : With an own laboratory and results. The phone of a technologist, or empty} {--inbox : Together with --follow, sets of tests, a doctor who is away and a full list of results} {--ready-words : Together with --letters, ready words about tests, some signed by a made-up doctor} {--machines : Together with an own laboratory, three made-up machines that send by themselves} {--sign= : The same laboratory, with results that wait for a pathologist. The phone of the pathologist, or empty} {--start : With the setup guide, bringing in a list and practice, and new centres for HQ} {--shelf : With an own shelf and dispensary} {--repeats= : With patients who ask for the next prescription, and parcels of a made-up pharmacy. The phone of a patient, or empty} {--outside= : Together with tests, visits at homes, bags on the way and results of another laboratory. The phone of a patient who is visited, or empty} {--inspectors : With an inspector here today, and visits of before} {--ahead : A solo doctor with online hours and visits paid ahead} {--call= : An online visit that begins now, for a patient with this phone number}')]
#[Description('Open a made-up centre on a test system')]
final class MakeDemoCentre extends Command
{
    public function handle(OpenCentre $opener, CentreContext $context, Team $team, PriceBook $prices, PatientBook $patients, BillMaker $bills, CashDesk $desk, Drawers $drawers): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($opener, $context, $team, $prices, $patients, $bills, $desk, $drawers): void {
            // Two demo centres at the same moment on an empty system would both make the first HQ person.
            DB::select("select pg_advisory_xact_lock(hashtext('demo:centre'))");
            $hq = HqMember::query()->first() ?? HqMember::create(['account_id' => Account::forPhone(Phone::from(Country::here()->test ? Phone::demo('9999') : '0800000000'))->id, 'name' => 'Lindiwe Maseko', 'role' => 'hq-super-admin']);
            $centre = $opener->open((string) $this->argument('name'), 'centre', Phone::from((string) $this->argument('phone')), 'Dr Naledi Mokoena', $hq);
            $context->run($centre->id, fn () => $this->fill($centre, $team, $prices, $patients, $bills, $desk, $drawers));
            $this->option('late') && $this->late($centre);

            if ($this->option('start')) {
                app(DemoStart::class)->fill($centre);
                app(DemoStart::class)->board();
            }
        });
        $this->components->info('The centre is ready. Sign in with the phone number of the owner.');

        return self::SUCCESS;
    }

    private function fill(Centre $centre, Team $team, PriceBook $prices, PatientBook $patients, BillMaker $bills, CashDesk $desk, Drawers $drawers): void
    {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);

        foreach ([['Dr Pieter van Wyk', 'doctor-and-solo-gp'], ['Thandi Radebe', 'nurse'], ['Busisiwe Nkosi', 'receptionist']] as [$name, $role]) {
            $team->invite(Phone::madeUp(), $name, [$role], $owner);
        }

        if ($this->option('empty')) {
            return;
        }

        if ($this->option('look')) {
            app(Looks::class)->save($centre, null, null, '#0b7450', $owner);
            app(Looks::class)->saveLogo($centre, (string) file_get_contents(resource_path('demo/sunrise.png')), $owner);
        }

        $this->option('online') && CentreConnection::create(['kind' => 'online', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $prices->addStarter($owner);
        $amounts = ['Doctor visit' => [520, 560], 'Long doctor visit' => [890, 940], 'Follow-up visit' => [310, 330], 'Video visit' => [420, 450], 'Blood pressure check' => [90, 110], 'Blood sugar test' => [120, 135], 'Wound dressing' => [260, 285], 'Injection' => [150, 165]];

        foreach (Service::query()->get()->keyBy('name')->toBase()->only(array_keys($amounts)) as $name => $service) {
            $prices->set($service, Payer::Cash, $amounts[$name][0] * 100, $today, null, $country, $owner);
            $prices->set($service, Payer::MedicalAid, $amounts[$name][1] * 100, $today, null, $country, $owner);
        }

        foreach (StaffMember::query()->get()->filter(fn (StaffMember $m): bool => ! in_array('receptionist', $m->roles, true)) as $m) {
            // Every day, so a demo works on Sunday too.
            for ($d = 1; $d <= 7; $d++) {
                WorkHours::create(['staff_member_id' => $m->id, 'weekday' => $d, 'starts' => '08:00', 'ends' => '13:00']);
                WorkHours::create(['staff_member_id' => $m->id, 'weekday' => $d, 'starts' => '14:00', 'ends' => '17:00']);
            }
        }

        $drawers->start(50_000, $country, $owner);
        $this->oldDrawers($country, $owner);
        Room::create(['name' => 'Room 1']);
        Room::create(['name' => 'Room 2']);
        $this->onlineBooking($centre, $owner);
        $people = [['Sipho', 'Khumalo', '1975-03-30', 'male', 'Discovery Health', 6], ['Lerato', 'Khumalo', '1978-08-14', 'female', 'Discovery Health', 6], ['Johan', 'Botha', '1961-11-02', 'male', null, 4], ['Ayesha', 'Patel', '1990-01-25', 'female', 'Bonitas', 3], ['Nomsa', 'Dlamini', '1984-06-09', 'female', null, 1], ['Kagiso', 'Molefe', '2001-12-17', 'male', null, 0]];

        foreach ($people as $i => [$first, $last, $born, $sex, $scheme, $daysAgo]) {
            $aid = $scheme === null ? null : ['scheme' => $scheme, 'plan' => '', 'member' => (string) (40_000_000 + $i), 'dependant' => '00'];
            $patient = $patients->register(new PatientDetails($first, $last, $born, $sex, Country::here()->id['kind'] ?? 'none', $this->madeUpId($born, $sex, $i), Phone::demo('010'.$i), $aid === null ? 'cash' : 'medical_aid', $aid), [], 38 + $i * 4, $owner);
            $patient->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

            $this->visits($patient, $i, $country, $owner);

            $this->vitals($patient, $i, $country);

            // Bills cannot be moved to another day, so all of them are of today.
            if ($i < 4) {
                $payer = $aid === null ? Payer::Cash : Payer::MedicalAid;
                $bill = $bills->make(new BillDraft($patient->id, $payer->value, $owner->id, [['service' => Service::query()->where('name', 'Doctor visit')->sole()->id, 'quantity' => 1]], '', '', '', $amounts['Doctor visit'][$aid === null ? 0 : 1] * 100, (string) str()->uuid()), $centre, $owner);
                $pays = [[PayWay::Cash, 20_000], [PayWay::MedicalAid, 56_000], [PayWay::Card, 52_000], null][$i];

                if ($pays !== null && $bill instanceof Bill) {
                    $desk->receive($bill, $pays[0], $pays[1], (string) str()->uuid(), $country, $owner);
                }
            }
        }

        $this->option('history') && $this->history($country, $owner);
        // The visits paid ahead need a free diary, so they put visits of today away. For the stories of the testers the online visit comes after that.
        $late = is_string($this->option('family'));
        is_string($this->option('call')) && ! $late && $this->onlineVisit($centre, $patients, $team, $owner, $this->option('call'));
        $this->option('ahead') && app(DemoAhead::class)->fill($centre, $owner, $country);
        is_string($this->option('call')) && $late && $this->onlineVisit($centre, $patients, $team, $owner, $this->option('call'));
        $this->option('helped') && app(DemoNotes::class)->fill($centre, $team, $owner, $country);
        $this->option('steps') && app(DemoSteps::class)->fill($owner, $centre, $country);
        $this->option('talks') && app(DemoTalks::class)->fill($owner, $centre);
        $this->option('scripts') && app(DemoScripts::class)->fill($centre, $owner, $country);
        $this->option('reports') && app(DemoReports::class)->fill($centre, $owner, $country);
        ($this->option('programmes') || is_string($this->option('family'))) && app(DemoProgrammes::class)->fill($centre, $owner, $country, (string) $this->option('family'));
        ($this->option('specialists') || is_string($this->option('treated'))) && app(DemoSpecialists::class)->fill($centre, $owner, $country, (string) $this->option('treated'));
        is_string($this->option('people')) && app(DemoPeopleCare::class)->fill($centre, $owner, $country, $this->option('people'));
        is_string($this->option('work')) && app(DemoWork::class)->fill($centre, $owner, $country, $this->option('work'));
        is_string($this->option('quality')) && app(DemoQuality::class)->fill($centre, $owner, $this->option('quality'));
        is_string($this->option('quality')) && $this->option('checks') && app(DemoChecks::class)->fill($centre, $owner);
        (is_string($this->option('lab-trial')) || is_string($this->option('lab-quality')) || is_string($this->option('results')) || is_string($this->option('sign')) || is_string($this->option('letters')) || is_string($this->option('follow'))) && app(DemoBench::class)->fill($centre, $owner, $country, (string) $this->option('results'));
        $this->option('machines') && app(DemoMachines::class)->fill($centre, $owner);
        is_string($this->option('sign')) && app(DemoSigning::class)->fill($centre, $owner, $this->option('sign'));
        (is_string($this->option('letters')) || is_string($this->option('follow'))) && app(DemoLetters::class)->fill($centre, $owner, (string) ($this->option('follow') ?? $this->option('letters')));
        is_string($this->option('lab-quality')) && app(DemoLabQuality::class)->fill($centre, $owner, $country, (string) $this->option('lab-quality'));
        is_string($this->option('letters')) && $this->option('ready-words') && app(DemoTestWords::class)->fill($centre, $owner);
        is_string($this->option('letters')) && $this->option('exchange') && app(DemoExchange::class)->fill($centre, $owner, $country);
        is_string($this->option('employers')) && app(DemoEmployers::class)->fill($centre, $owner, $country, (string) $this->option('employers'));
        (is_string($this->option('imaging')) || is_string($this->option('follow')) || is_string($this->option('reading'))) && app(DemoImaging::class)->fill($centre, $owner, (string) $this->option('imaging'));
        is_string($this->option('follow')) && app(DemoFollow::class)->fill($centre, $owner, $country);
        is_string($this->option('follow')) && $this->option('inbox') && app(DemoInbox::class)->fill($centre, $owner, $country);
        is_string($this->option('lab-trial')) && app(DemoLabTrial::class)->fill($centre, $owner, $country, (string) $this->option('lab-trial'));
        (is_string($this->option('claims')) || is_string($this->option('money'))) && app(DemoClaims::class)->fill($centre, $owner, $country, (string) $this->option('claims'));
        is_string($this->option('money')) && app(DemoMoney::class)->fill($centre, $owner, $country, $this->option('money'));
        is_string($this->option('reading')) && app(DemoReading::class)->fill($centre, $owner, $this->option('reading'));
        is_string($this->option('claims')) && $this->option('link') && app(DemoLink::class)->fill($centre, $owner, $country);
        is_string($this->option('claims')) && $this->option('answers') && app(DemoAnswers::class)->fill($centre, $owner, $country);
        is_string($this->option('claims')) && $this->option('link') && $this->option('answers') && $this->option('trial') && app(DemoTrial::class)->fill($centre, $owner, $country);
        is_string($this->option('claims')) && $this->option('answers') && $this->option('better') && app(DemoBetter::class)->fill($centre, $owner);
        is_string($this->option('claims')) && $this->option('codes') && app(DemoCodes::class)->fill($centre, $owner, $country);
        is_string($this->option('claims')) && $this->option('answers') && is_string($this->option('money')) && $this->option('proof') && app(DemoProof::class)->fill($centre, $owner, $country);
        is_string($this->option('claims')) && $this->option('link') && $this->option('answers') && is_string($this->option('money')) && $this->option('matching') && app(DemoMatching::class)->fill($centre, $owner, $country);
        is_string($this->option('trips')) && app(DemoTrips::class)->fill($centre, $owner, $this->option('trips'), (string) $this->option('card'));
        is_string($this->option('tests')) && app(DemoLab::class)->fill($centre, $owner, $country, $this->option('tests'));
        is_string($this->option('tests')) && is_string($this->option('outside')) && app(DemoOutside::class)->fill($centre, $owner, $country, $this->option('outside'));
        is_string($this->option('desk')) && app(DemoDesk::class)->fill($centre, $owner, $country, $this->option('desk'));
        is_string($this->option('finance')) && app(DemoFinance::class)->fill($centre, $owner, $country, $this->option('finance'));
        $this->option('shelf') && app(DemoShelf::class)->fill($centre, $owner, $country);
        // After the shelf: that one connects a test service first.
        is_string($this->option('repeats')) && app(DemoRepeats::class)->fill($centre, $owner, $country, $this->option('repeats'));
        is_string($this->option('beds')) && app(DemoWards::class)->fill($centre, $owner, $country, $this->option('beds'));
        is_string($this->option('beds')) && is_string($this->option('coming')) && app(DemoComing::class)->fill($centre, $owner, $country, $this->option('coming'));
        is_string($this->option('coming')) && is_string($this->option('operations')) && app(DemoOperations::class)->fill($centre, $owner, $country, $this->option('operations'), (string) $this->option('coming'));
        is_string($this->option('coming')) && is_string($this->option('operations')) && $this->option('theatre') && app(DemoTheatre::class)->fill($centre, $country);
        is_string($this->option('beds')) && is_string($this->option('cleans')) && app(DemoBedBoard::class)->fill($centre, $owner, $country, $this->option('cleans'));
        is_string($this->option('beds')) && is_string($this->option('round')) && app(DemoWardRound::class)->fill($centre, $owner, $country, $this->option('round'));
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && app(DemoWardNurse::class)->fill($centre, $owner, $country, $this->option('nurse'));
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && is_string($this->option('day')) && app(DemoHospitalDay::class)->fill($centre, $owner, $country, $this->option('day'));
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('medicines')) && app(DemoStayMedicines::class)->fill($centre, $owner, $country, $this->option('medicines'), $this->option('giving') === true);
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && is_string($this->option('day')) && $this->option('home') === true && app(DemoGoingHome::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && is_string($this->option('day')) && $this->option('home') === true && $this->option('after') === true && app(DemoAfterHome::class)->fill($centre, $owner, $country, (string) $this->option('after-home'));
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && $this->option('close') === true && app(DemoCloseCare::class)->fill($centre, $owner);
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && is_string($this->option('day')) && is_string($this->option('jobs')) && app(DemoJobs::class)->fill($centre, $owner, $this->option('jobs'), (string) $this->option('leaving'));
        is_string($this->option('beds')) && $this->option('paper') === true && app(DemoWardPaper::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && is_string($this->option('coming')) && is_string($this->option('cases')) && app(DemoCases::class)->fill($centre, $owner, $country, $this->option('cases'));
        is_string($this->option('beds')) && is_string($this->option('coming')) && is_string($this->option('stay-bill')) && app(DemoStayFinal::class)->fill($centre, $owner, $country, $this->option('stay-bill'));
        is_string($this->option('beds')) && is_string($this->option('coming')) && is_string($this->option('stay-bill')) && $this->option('bill-check') === true && app(DemoBillCheck::class)->fill($centre, $owner, $country);
        // It needs the shelf, the people in the beds, and the prices.
        is_string($this->option('beds')) && $this->option('shelf') === true && is_string($this->option('cupboards')) && app(DemoWardStock::class)->fill($centre, $owner, $country, $this->option('cupboards'));
        is_string($this->option('coming')) && is_string($this->option('operations')) && $this->option('theatre') && is_string($this->option('theatre-stock')) && app(DemoTheatreStock::class)->fill($centre, $owner, $country, $this->option('theatre-stock'));
        is_string($this->option('coming')) && is_string($this->option('operations')) && $this->option('theatre') && $this->option('monitors') && app(DemoMonitors::class)->fill($centre, $country);
        is_string($this->option('coming')) && is_string($this->option('operations')) && $this->option('theatre') && $this->option('count') && app(DemoCount::class)->fill($centre, $country);
        is_string($this->option('coming')) && is_string($this->option('operations')) && $this->option('theatre') && $this->option('sleep') && app(DemoSleep::class)->fill($centre, $country);
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('nurse')) && is_string($this->option('lead')) && app(DemoWardLead::class)->fill($centre, $owner, $country, $this->option('lead'));
        is_string($this->option('says')) && app(DemoSays::class)->fill($centre, $owner, $this->option('says'));
        is_string($this->option('beds')) && $this->option('hospital-report') && app(DemoHospitalReport::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && is_string($this->option('coming')) && $this->option('scans') === true && app(DemoWardScans::class)->fill($centre, $owner, $country);
        is_string($this->option('ambulances')) && app(DemoAmbulances::class)->fill($centre, $owner, $this->option('ambulances'), (string) $this->option('ambulance-crew'));
        is_string($this->option('first-hour')) && app(DemoFirstHour::class)->fill($centre, $owner, $this->option('first-hour'), (string) $this->option('first-hour-doctor'));
        is_string($this->option('first-hour')) && $this->option('emergency-board') && app(DemoEmergencyBoard::class)->fill($centre);
        is_string($this->option('first-hour')) && is_string($this->option('after-care')) && app(DemoAfterCare::class)->fill($centre, $owner, $this->option('after-care'));
        is_string($this->option('beds')) && is_string($this->option('round')) && is_string($this->option('medicines')) && $this->option('giving') === true && app(DemoMedicineRound::class)->fill($centre, $owner);
        is_string($this->option('beds')) && is_string($this->option('news')) && app(DemoFamilyNews::class)->fill($centre, $owner, $country, $this->option('news'));
        is_string($this->option('beds')) && is_string($this->option('access')) && app(DemoAccess::class)->fill($centre, $owner, $country, $this->option('access'));
        // After every other operation: these are over.
        is_string($this->option('beds')) && is_string($this->option('coming')) && is_string($this->option('stay-bill')) && is_string($this->option('claims')) && is_string($this->option('operations')) && $this->option('theatre') && is_string($this->option('theatre-stock')) && $this->option('stay-claims') && app(DemoStayClaims::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && $this->option('failures') === true && app(DemoFailures::class)->fill($centre, $owner);
        is_string($this->option('coming')) && is_string($this->option('day')) && $this->option('hospital-app') === true && app(DemoHospitalApp::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && $this->option('ward-pilot') === true && app(DemoWardPilot::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && $this->option('ward-plan') === true && app(DemoWardPlan::class)->fill($centre, $owner, $country);
        is_string($this->option('beds')) && is_string($this->option('coming')) && is_string($this->option('stay-bill')) && $this->option('money-day') === true && app(DemoMoneyDay::class)->fill($centre, $owner, $country);
        is_string($this->option('operations')) && $this->option('theatre') && is_string($this->option('first-hour')) && $this->option('first-days') === true && app(DemoFirstDays::class)->fill($centre, $owner, $country);
        is_string($this->option('tests')) && is_string($this->option('outside')) && $this->option('local-lab') === true && app(DemoLocalLab::class)->fill($centre, $owner, $country);
        $this->option('library') === true && app(DemoLibrary::class)->fill($centre, $owner, $country);
        $this->option('lessons') === true && app(DemoLessons::class)->fill($centre, $owner, $country);
        $this->option('own-free') === true && app(DemoOwnStart::class)->free($centre, $owner, $country);
        $this->option('local-money') === true && app(DemoLocalMoney::class)->fill($centre, $owner, $country);
        $this->option('country-rules') === true && app(DemoLocalRules::class)->fill($centre, $owner, $country);
        $this->option('inspectors') && app(DemoInspections::class)->fill($centre, $owner, $country);
    }

    /** An online visit that begins now, for an account with this phone number, and the test service for calls. With a doctor of its own, so no other visit is in the way. */
    private function onlineVisit(Centre $centre, PatientBook $patients, Team $team, StaffMember $owner, string $phone): void
    {
        CentreConnection::create(['kind' => 'call', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        $team->invite(Phone::madeUp(), 'Dr Amina Khan', ['doctor-and-solo-gp'], $owner);
        $patient = $patients->register(new PatientDetails('Zanele', 'Dube', '1991-04-17', 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner);
        $people = Account::forPhone(Phone::from($phone))->people();
        $person = $people->get()->first(fn (Person $p): bool => $p->first_name === 'Zanele') ?? $people->create(['first_name' => 'Zanele', 'last_name' => 'Dube', 'birth_date' => '1991-04-17', 'relation' => 'self']);
        $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $patient->id, 'checked_at' => now(), 'sees_all' => true]);
        Visit::create(['patient_id' => $patient->id, 'staff_member_id' => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Dr Amina Khan')->id, 'service_id' => Service::query()->where('kind', 'video')->oldest()->orderBy('id')->firstOrFail()->id, 'starts_at' => now()->startOfMinute(), 'ends_at' => now()->startOfMinute()->addMinutes(20), 'state' => 'booked', 'key' => (string) str()->uuid(), 'booked_by' => $owner->id, 'link_id' => $link->id]);
    }

    /** A small package with two add-ons, and an invoice of last month that nobody paid. */
    private function late(Centre $centre): void
    {
        $today = Country::of($centre->country)->today();
        $month = $today->copy()->startOfMonth()->subMonths(2)->toDateString();
        $centre->update(['package' => 'solo-gp']);

        foreach (['online', 'queue'] as $module) {
            DB::table('centre_addons')->insert(['id' => (string) str()->uuid7(), 'for_centre_id' => $centre->id, 'module' => $module, 'from_day' => $month, 'bought_by' => 'Dr Naledi Mokoena', 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::select("select pg_advisory_xact_lock(hashtext('hq-invoices'))");
        $invoice = Invoice::create([
            'number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $centre->id, 'month' => $month, 'day' => $month, 'due_day' => $today->copy()->subDays(20)->toDateString(), 'total_cents' => 69_700, 'vat_cents' => 9_091,
            'details' => ['from' => ['name' => 'Demo company', 'address' => 'Pretoria', 'vat' => null, 'bank' => 'Demo bank'], 'to' => ['name' => $centre->name, 'address' => null, 'vat' => null], 'lines' => [['title' => 'Solo GP', 'units' => 1, 'unit' => 'doctor', 'price' => 49_900, 'amount' => 49_900], ['title' => 'Online payment', 'units' => 1, 'unit' => 'centre', 'price' => 9_900, 'amount' => 9_900], ['title' => 'Check-in and queue', 'units' => 1, 'unit' => 'centre', 'price' => 9_900, 'amount' => 9_900]], 'vatRate' => 1500],
        ]);
        DB::table('hq_invoice_warnings')->insert(['invoice_id' => $invoice->id, 'for_centre_id' => $centre->id, 'warned_on' => $today->copy()->subDays(15)->toDateString(), 'closes_on' => $today->copy()->subDay()->toDateString(), 'told' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Bills and payments of the last two months, always the same ones. Written straight to the tables: nobody can make a bill in the past. */
    private function history(Country $country, StaffMember $owner): void
    {
        $patients = Patient::query()->orderBy('file_number')->get();
        $services = Service::query()->whereIn('name', ['Doctor visit', 'Follow-up visit', 'Injection', 'Wound dressing', 'Blood sugar test'])->orderBy('name')->get()->all();
        $prices = ['Doctor visit' => 52_000, 'Follow-up visit' => 31_000, 'Injection' => 15_000, 'Wound dressing' => 26_000, 'Blood sugar test' => 12_000];
        $doctors = StaffMember::query()->oldest()->oldest('id')->get()->filter(fn (StaffMember $m): bool => in_array('doctor-and-solo-gp', $m->roles, true))->values();
        [$bill, $receipt] = [(int) Bill::query()->max('number'), (int) Payment::query()->max('number')];

        for ($ago = 130; $ago > 0; $ago -= $ago > 64 ? 11 : 1) {
            $day = $country->today()->subDays($ago)->toDateString();

            for ($i = 0; $i < 3 + ($ago * 7) % 4; $i++) {
                $seed = $ago * 13 + $i * 5;
                $service = $services[$seed % count($services)];
                $patient = $patients[$seed % count($patients)];
                $doctor = $doctors[$seed % 3 === 0 ? 1 : 0] ?? $owner;
                $cents = $prices[$service->name];
                $made = Bill::create([
                    'number' => ++$bill, 'patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'payer' => $patient->payer, 'day' => $day, 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0,
                    'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $doctor->name, 'medicalAid' => $patient->medical_aid, 'discountReason' => '', 'madeBy' => $owner->name],
                    'key' => (string) str()->uuid(), 'made_by' => $owner->id,
                ]);
                BillLine::create(['bill_id' => $made->id, 'service_id' => $service->id, 'name' => $service->name, 'quantity' => 1, 'price_cents' => $cents, 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => $service->vat_kind, 'vat_rate' => 0, 'vat_cents' => 0]);

                // One in nine is still open.
                if ($seed % 9 !== 4) {
                    $way = $patient->payer === 'medical_aid' ? PayWay::MedicalAid : [PayWay::Cash, PayWay::Card, PayWay::Card, PayWay::BankTransfer][$seed % 4];
                    Payment::create(['bill_id' => $made->id, 'number' => ++$receipt, 'way' => $way, 'amount_cents' => $cents, 'day' => $day, 'key' => (string) str()->uuid(), 'received_by' => $owner->id]);
                }
            }
        }

        $desk = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true));

        foreach ([[4, 'bank', -250_000, 'DEP 40817', $desk], [1, 'bank', -120_000, 'DEP 40822', $desk]] as [$ago, $kind, $cents, $note, $who]) {
            SafeMove::create(['kind' => $kind, 'amount_cents' => $cents, 'note' => $note, 'day' => $country->today()->subDays($ago)->toDateString(), 'key' => (string) str()->uuid(), 'moved_by' => $who->id]);
        }
    }

    private function onlineBooking(Centre $centre, StaffMember $owner): void
    {
        app(BookingPlanner::class)->save([
            'open' => true, 'phone' => '011 555 0100', 'town' => 'Soweto', 'lead_hours' => 2, 'days_ahead' => 30, 'change_hours' => 4,
            'people' => array_values(StaffMember::query()->get()->filter(fn (StaffMember $m): bool => in_array('doctor-and-solo-gp', $m->roles, true))->pluck('id')->all()),
            'services' => array_values(Service::query()->whereIn('name', ['Doctor visit', 'Follow-up visit', 'Injection', 'Video visit'])->pluck('id')->all()),
        ], $centre, $owner);
    }

    /** Shifts of the last days, one of them still waiting for a yes. Written straight to the table, because nobody can count in the past. */
    private function oldDrawers(Country $country, StaffMember $owner): void
    {
        $desk = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true));

        foreach ([[1, 164_000, -2_000, 'waiting', 'Gave change for a '.Money::text(2_000).' note twice.'], [2, 191_050, 0, 'agreed', null], [3, 142_500, 1_000, 'agreed', 'Patient did not want the change.'], [4, 178_000, 0, 'agreed', null], [5, 120_000, 0, 'agreed', null], [6, 97_500, 0, 'agreed', null]] as [$ago, $counted, $off, $state, $reason]) {
            $day = $country->today()->subDays($ago);
            $done = $state === 'agreed';
            $drawer = Drawer::create([
                'staff_member_id' => $ago % 3 === 2 ? $owner->id : $desk->id, 'state' => $state, 'float_cents' => 50_000, 'opened_at' => $day->copy()->setTime(7, 45)->utc(), 'closed_day' => $day->toDateString(),
                'counted_cents' => $counted, 'expected_cents' => $done ? $counted - $off : null, 'reason' => $reason, 'decided_by' => $done && $off !== 0 ? $owner->id : null, 'decided_at' => $done ? $day->copy()->setTime(17, 10)->utc() : null,
            ]);
            // No payments stand behind these, so a move says where the cash came from. Else the sums do not add up.
            DrawerMove::create(['drawer_id' => $drawer->id, 'amount_cents' => $counted - $off - 50_000, 'reason' => 'Cash from before the system started', 'key' => (string) str()->uuid(), 'moved_by' => $desk->id]);
            $left = $counted;
            $pieces = [];

            foreach ($country->cash as $cents) {
                $pieces[$cents] = intdiv($left, $cents);
                $left -= $pieces[$cents] * $cents;
            }

            DrawerCount::create(['drawer_id' => $drawer->id, 'pieces' => array_filter($pieces), 'total_cents' => $counted, 'expected_cents' => $counted - $off, 'key' => (string) str()->uuid(), 'counted_by' => $drawer->staff_member_id]);
        }
    }

    /** Past visits of today and some of tomorrow. Written straight to the table: the diary itself never books the past. */
    private function visits(Patient $patient, int $i, Country $country, StaffMember $owner): void
    {
        $service = Service::query()->where('name', 'Doctor visit')->sole();
        $today = $country->today();
        $second = StaffMember::query()->oldest()->oldest('id')->get()->first(fn (StaffMember $m): bool => $m->roles === ['doctor-and-solo-gp']) ?? $owner;

        foreach ([[$today, ['done', 'done', 'inside', 'arrived', 'booked', 'booked'][$i]], [$today->copy()->addDay(), 'booked']] as [$day, $state]) {
            $starts = $day->copy()->setTime(9 + intdiv($i, 2), $i % 2 * 30);
            $arrived = $starts->copy()->subMinutes(5);
            $visit = Visit::create([
                'patient_id' => $patient->id, 'staff_member_id' => $i % 3 === 2 ? $second->id : $owner->id, 'service_id' => $service->id, 'starts_at' => $starts->copy()->utc(), 'ends_at' => $starts->copy()->addMinutes(15)->utc(), 'state' => $state,
                'arrived_at' => in_array($state, ['done', 'inside', 'arrived'], true) ? $arrived->utc() : null, 'inside_at' => in_array($state, ['done', 'inside'], true) ? $arrived->copy()->addMinutes(8 + $i * 3)->utc() : null, 'done_at' => $state === 'done' ? $starts->copy()->addMinutes(18)->utc() : null,
                'key' => (string) str()->uuid(), 'booked_by' => $owner->id,
            ]);

            if (in_array($state, ['arrived', 'inside'], true) && app(QueueBook::class)->isOpen()) {
                $place = app(QueueBook::class)->give($visit, $country, false, false);
                $state === 'inside' && $place->update(['called_at' => $visit->inside_at, 'room_id' => Room::query()->where('name', 'Room 1')->value('id')]);
            }
        }
    }

    /** Made-up values of the last months for two patients. */
    private function vitals(Patient $patient, int $i, Country $country): void
    {
        $nurse = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('nurse', $m->roles, true));
        $sets = [
            [[150, 158, 96, 84, 92.4, 7.9], [118, 152, 94, 80, 91.1, 7.4], [90, 149, 92, 82, 90.2, 7.1], [55, 146, 90, 78, 89.0, 6.8], [28, 141, 88, 76, 88.1, 6.6], [6, 138, 86, 74, 87.6, 6.4]],
            [[60, 122, 78, 70, 68.0, 5.2], [6, 119, 76, 72, 67.4, 5.4]],
        ][$i] ?? [];

        foreach ($sets as [$ago, $upper, $lower, $pulse, $weight, $sugar]) {
            VitalSigns::create([
                'patient_id' => $patient->id, 'taken_by' => $nurse->id, 'taken_at' => $country->today()->subDays($ago)->setTime(9, 12)->utc(), 'key' => (string) str()->uuid(),
                'values' => ['systolic' => $upper, 'diastolic' => $lower, 'pulse' => $pulse, 'breaths' => 16, 'temperature' => 36.6, 'oxygen' => 98, 'sugar' => $sugar, 'weight' => $weight, 'awake' => 'alert'],
            ]);
        }
    }

    private function madeUpId(string $born, string $sex, int $i): ?string
    {
        if ((Country::here()->id['kind'] ?? '') !== 'za') {
            return Country::here()->id === null ? null : 'T'.str_pad((string) $i, 8, '0', STR_PAD_LEFT);
        }

        $start = substr(str_replace('-', '', $born), 2).($sex === 'female' ? '000' : '500').$i.'08';

        for ($check = 0; $check < 9 && ! SouthAfricanId::isValid($start.$check); $check++);

        return $start.$check;
    }
}
