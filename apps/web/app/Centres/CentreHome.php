<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityReport;
use App\AfterCare\AfterCarePages;
use App\AfterCare\CareFirst;
use App\AfterHome\AfterDesk;
use App\AfterHome\AfterPages;
use App\Ambulances\AmbulanceDesk;
use App\Ambulances\AmbulancePages;
use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\BeforePages;
use App\Bills\BillSettings;
use App\Births\BirthBook;
use App\Births\BirthReport;
use App\Calls\OnlineReport;
use App\Claims\ClaimDesk;
use App\Claims\ClaimReport;
use App\Collecting\CollectReport;
use App\Collecting\PickupDesk;
use App\Counsel\CounselBook;
use App\Counsel\CounselReport;
use App\Country\Country;
use App\Diary\Visit;
use App\Employers\EmployerDesk;
use App\Employers\EmployerReport;
use App\Eyes\EyeBook;
use App\Eyes\EyeReport;
use App\FamilySays\SayDesk;
use App\FamilySays\SayPages;
use App\Finance\FinanceReport;
use App\Finance\Months;
use App\Finance\ShareDesk;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalPages;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowReport;
use App\GoingHome\HomeDesk;
use App\GoingHome\HomePages;
use App\HospitalJobs\JobDesk;
use App\HospitalJobs\JobPages;
use App\Imaging\ImageBook;
use App\Imaging\ImageReport;
use App\Imaging\ReadReport;
use App\Inbox\ResultInbox;
use App\Inspections\InspectionReport;
use App\Lab\BenchReport;
use App\Lab\LabBench;
use App\Lab\LabBook;
use App\Lab\LabReport;
use App\LabQuality\FixDesk;
use App\LabQuality\LabQualityReport;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\LabTrialReport;
use App\Library\Lessons;
use App\Look\Looks;
use App\Machines\MachineBook;
use App\Machines\MachineReport;
use App\MedicineRound\GivingPages;
use App\NoteHelp\SecondSignature;
use App\Notes\NoteDraft;
use App\OwnStart\OwnStart;
use App\OwnStart\TryingGate;
use App\Patients\Patient;
use App\PhoneDesk\PhoneBook;
use App\PhoneDesk\PhoneReport;
use App\Plain\PlainDesk;
use App\Plain\PlainReport;
use App\Prices\ServicePrice;
use App\Programmes\ProgrammeBook;
use App\Programmes\ProgrammeReport;
use App\Quality\QualityReport;
use App\Quality\TaskDesk;
use App\Repeats\AskDesk;
use App\Repeats\RepeatReport;
use App\Rounds\RoundBook;
use App\Rounds\RoundReport;
use App\Safety\SafetyReport;
use App\Scripts\ScriptReport;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfReport;
use App\Staff\LeaveDesk;
use App\Staff\WorkReport;
use App\Start\PracticeGate;
use App\Start\StartGuide;
use App\StayFinal\FinalDesk;
use App\StayFinal\FinalPages;
use App\StayMedicines\MedicinePages;
use App\Support\SupportLook;
use App\Support\SupportLooks;
use App\Talks\TalkDesk;
use App\Talks\TalkReport;
use App\Teeth\ToothBook;
use App\Teeth\ToothReport;
use App\Theatre\TheatreDesk;
use App\Theatre\TheatrePages;
use App\Therapy\TherapyBook;
use App\Therapy\TherapyReport;
use App\Trips\TripBook;
use App\Trips\TripReport;
use App\Updates\UpdateReport;
use App\Updates\Updates;
use App\VisitPackages\PackageDesk;
use App\VisitPackages\PatientPackage;
use App\Wards\RoundDesk;
use App\Wards\RoundPages;
use App\Wards\ShiftDesk;
use App\Wards\ShiftPages;
use App\Wards\WardBook;
use App\Wards\WardReport;
use App\WardStock\CupboardPages;

/** The numbers of My day, for website and app. */
final readonly class CentreHome
{
    public function __construct(private RoleBook $roles, private ActivityReport $report, private Looks $looks, private SafetyReport $safety, private OnlineReport $online, private ScriptReport $scripts, private Updates $updates, private UpdateReport $news, private PackageDesk $packages, private MenuNumbers $menu) {}

    /** @return array<string, mixed> Who and where, and the numbers for the menu, see waiting() */
    public function frame(Centre $centre, StaffMember $me, bool $app = false): array
    {
        $look = $this->looks->of($centre);

        return [
            'look' => $look->front(),
            'centre' => ['name' => $look->name(), 'package' => $this->roles->packageTitle($centre->package)],
            'support' => ($look = SupportLooks::current($centre->id)) === null || ($look->state === 'asked' && ! $me->may(Ability::LetHqIn)) ? null : ['id' => $look->id, 'who' => $look->hq_name, 'state' => $look->state, 'areas' => array_values(array_intersect_key(SupportLook::AREAS, array_flip($look->areas))), 'until' => $look->ends_at?->copy()->setTimezone(Country::zone())->format('j M, H:i'), 'mayStop' => $me->may(Ability::LetHqIn)],
            'me' => ['id' => $me->id, 'name' => $me->name, 'roles' => array_map($this->roles->title(...), $me->roles)],
            'can' => ['library' => app(Lessons::class)->opens($centre, $me), 'localPapers' => $me->may(Ability::WriteLocalPapers), 'councils' => $me->may(Ability::KeepRegister), 'firstDays' => $me->may(Ability::SeeStart), 'round' => $me->may(Ability::SeeRound), 'wardPaper' => $me->may(Ability::UseWardPaper), 'failures' => $me->may(Ability::SeeFailures), 'patientApp' => $me->may(Ability::SeePatientApp), 'pilot' => $me->may(Ability::ComparePilot) || $me->may(Ability::RunPilot), 'wardLead' => $me->may(Ability::LeadWards) || $me->may(Ability::GradeCare), 'wardShift' => $me->may(Ability::NurseWards), 'patientDay' => $me->may(Ability::CareForDay), 'meals' => $me->may(Ability::SeeMeals), 'stayMedicines' => $me->may(Ability::SeeStayMedicines), 'cupboards' => $me->may(Ability::SeeCupboards), 'wardScan' => $me->may(Ability::ScanOnWards), 'medicineRound' => $me->may(Ability::SeeMedicineRound), 'scanSetup' => $me->may(Ability::SetUpScans), 'samples' => $me->may(Ability::SeeSamples), 'team' => $me->may(Ability::ManageTeam), 'activity' => $me->may(Ability::SeeActivity), 'bringIn' => $me->may(Ability::BringInPatients), 'patients' => $me->may(Ability::SeePatients), 'register' => $me->may(Ability::RegisterPatients), 'bills' => $me->may(Ability::SeeBills), 'makeBills' => $me->may(Ability::MakeBills), 'diary' => $me->may(Ability::SeeDiary), 'book' => $me->may(Ability::BookVisits), 'queue' => $me->may(Ability::SeeQueue), 'online' => $me->may(Ability::SeeOnline), 'scripts' => $me->may(Ability::SeeScripts), 'prescribe' => $me->may(Ability::Prescribe), 'care' => $me->may(Ability::GiveCare), 'notes' => $me->may(Ability::ReadNotes), 'income' => $me->may(Ability::SeeIncome), 'messages' => $me->may(Ability::SeeMessages), 'connect' => $me->may(Ability::ManageConnections), 'package' => $me->may(Ability::AskForPackage), 'machines' => $me->may(Ability::SeeMachines), 'store' => $me->may(Ability::SeeStore), 'reports' => $me->may(Ability::SeeReports), 'shares' => $me->may(Ability::SeeShares)],
            // New functions that this centre has now.
            'new' => $this->updates->of($centre),
            // HQ has not checked this doctor yet: only the set-up is open.
            'trying' => $centre->status === TryingGate::STATUS,
            // The free days end some day, and only the owner says what then.
            'freeUntil' => $me->isOwner() && $centre->practice_of === null ? OwnStart::query()->whereKey($centre->id)->whereNotNull('opened_at')->whereNull('answer')->value('free_until') : null,
            // Somebody practises. Everything is made up.
            'practising' => app(PracticeGate::class)->isHere(),
            ...$this->menu->of($centre, $me, $app, fn (): array => $this->waiting($centre, $me, $app)),
        ];
    }

    /** @return array<string, mixed> What waits for this person, for the menu. Null: not here, or not for this person */
    private function waiting(Centre $centre, StaffMember $me, bool $app): array
    {
        return [
            // Patients who want the rest of a package back. Null: no packages here.
            'owed' => $me->may(Ability::SeeBills) && $this->packages->known($centre) ? PatientPackage::query()->whereNotNull('asked_back_at')->whereNull('ended_at')->count() : null,
            // Notices, new incidents and looks that wait for this person.
            'safety' => $this->safety->waiting($me) + (app(InspectionReport::class)->short($me, $centre)['waiting'] ?? 0),
            // Questions of pharmacies.
            'asks' => $me->may(Ability::Prescribe) ? $this->scripts->waiting() : 0,
            // Questions of colleagues, and advice that came back. Null: not here.
            'talks' => $me->may(Ability::ReadNotes) && $this->updates->has(TalkDesk::UPDATE, $centre) ? app(TalkReport::class)->waiting($me) : null,
            // What waits on the shelf of the centre. Null: not here.
            'shelf' => $me->may(Ability::SeeShelf) && $this->updates->has(ShelfBook::UPDATE, $centre) ? app(ShelfReport::class)->waiting($centre, $me) : null,
            // Machines that need somebody. Null: not here.
            'machines' => $me->may(Ability::SeeMachines) && $this->updates->has(MachineBook::UPDATE, $centre) ? app(MachineReport::class)->waiting($centre, $me) : null,
            // Patients of a care programme who are late. Null: not here.
            'overdue' => $me->may(Ability::GiveCare) && $this->updates->has(ProgrammeBook::UPDATE, $centre) ? app(ProgrammeReport::class)->waiting($centre) : null,
            // People who wait for a bed, and beds that wait for a cleaner. Null: not here.
            'beds' => $me->may(Ability::SeeBeds) && app(WardBook::class)->on($centre) ? app(WardReport::class)->waiting($me, $centre) : null,
            // Calls from the wards that wait for this doctor. Null: not here.
            'wardCalls' => $me->may(Ability::RoundWards) && app(RoundDesk::class)->on($centre) ? app(RoundPages::class)->waiting($centre, $me) : null,
            'roundWaits' => app(GivingPages::class)->waiting($centre, $me),
            // Tasks of the ward that are late, for the people whom somebody looks after. Null: not here.
            'cupboardsWait' => app(CupboardPages::class)->waiting($centre, $me),
            'medicinesWait' => app(MedicinePages::class)->waiting($centre, $me),
            'wardLate' => $me->may(Ability::NurseWards) && app(ShiftDesk::class)->on($centre) ? app(ShiftPages::class)->waiting($centre, $me) : null,
            // Work of the specialists that waits for this person. Null: not here.
            'special' => [
                'teeth' => $me->may(Ability::TreatTeeth) && $this->updates->has(ToothBook::UPDATE, $centre) ? app(ToothReport::class)->waiting($centre) : null,
                'eyes' => $me->may(Ability::TestEyes) && $this->updates->has(EyeBook::UPDATE, $centre) ? app(EyeReport::class)->waiting($centre) : null,
                'counsel' => $me->may(Ability::Counsel) && $this->updates->has(CounselBook::UPDATE, $centre) ? app(CounselReport::class)->waiting($centre, $me) : null,
                'births' => $me->may(Ability::CareForBirths) && $this->updates->has(BirthBook::UPDATE, $centre) ? app(BirthReport::class)->waiting() : null,
                'rounds' => $me->may(Ability::GoRound) && $this->updates->has(RoundBook::UPDATE, $centre) ? app(RoundReport::class)->waiting($centre, $me) : null,
                'trips' => $me->may(Ability::RideAlong) && $this->updates->has(TripBook::UPDATE, $centre) ? app(TripReport::class)->waiting($me) : null,
                'therapy' => $me->may(Ability::GiveTherapy) && $this->updates->has(TherapyBook::UPDATE, $centre) ? app(TherapyReport::class)->waiting() : null,
            ],
            // Days off that wait for an answer. Null: does not look after people, or not here.
            'leaveAsks' => $me->may(Ability::LookAfterPeople) && $this->updates->has(LeaveDesk::UPDATE, $centre) ? app(WorkReport::class)->waiting() : null,
            // People who wait for a call back today. Null: not here.
            'callsWait' => $me->may(Ability::SeeCalls) && $this->updates->has(PhoneBook::UPDATE, $centre) ? app(PhoneReport::class)->waiting($centre, $me) : null,
            // Samples that need somebody. Null: not here.
            // The care app has no page for it yet, so there everything counts where it did before.
            'inbox' => $inbox = ! $app && ResultInbox::mayOpen($me) && app(ResultInbox::class)->on($centre) ? app(ResultInbox::class)->waiting($centre, $me) : null,
            // The same list in the care app, under a name that older apps do not know. Everything else counts there as before.
            ...($app && ResultInbox::mayOpen($me) && app(ResultInbox::class)->on($centre) ? ['results' => app(ResultInbox::class)->waiting($centre, $me)] : []),
            'lab' => $lab = $this->lab($centre, $me, $inbox !== null),
            // For whoever plans visits and sees no test, such as reception.
            'collect' => $lab === null && $me->may(Ability::PlanPickups) && app(PickupDesk::class)->on($centre) ? app(CollectReport::class)->waiting($centre, $me) : null,
            // Patients who ask for the next prescription. Null: not here.
            'repeats' => $me->may(Ability::SeeScripts) && app(AskDesk::class)->on($centre) ? app(RepeatReport::class)->waiting() : null,
            // People who wait for a doctor, and urgent pictures without a time. Null: not here.
            'imaging' => ($me->may(Ability::SeeImages) || $me->may(Ability::SetUpImages)) && $this->updates->has(ImageBook::UPDATE, $centre) && ($me->may(Ability::SetUpImages) || app(ImageReport::class)->isUsed()) ? ($me->may(Ability::SeeImages) ? app(ImageReport::class)->waiting() + app(ReadReport::class)->waiting($centre, $me) : 0) : null,
            // Things to do for patients. Null: not here.
            'follow' => $me->may(Ability::FollowUp) && app(FollowDesk::class)->on($centre) ? app(FollowReport::class)->waiting($centre, $me, $inbox === null) : null,
            // Codes that wait for this person, and claims to finish. Null: not here.
            'claims' => ($me->may(Ability::WorkClaims) || $me->may(Ability::ConfirmCodes) || $me->may(Ability::CheckBenefits)) && app(ClaimDesk::class)->on($centre) ? app(ClaimReport::class)->waiting($me) : null,
            // Work in the own laboratory. Null: not here.
            // Late, waiting for a look, or over its day in the own laboratory. Null: not here.
            'labQuality' => $me->may(Ability::KeepLab) && $this->updates->has(FixDesk::UPDATE, $centre) && app(BenchReport::class)->isUsed() ? app(LabQualityReport::class)->waiting($centre) : null,
            // Two systems side by side in the laboratory. Only where one began, or for whoever can begin it.
            'labTrial' => ($me->may(Ability::KeepLab) || $me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults)) && app(LabTrialDesk::class)->on($centre) && app(BenchReport::class)->isUsed() && ($me->may(Ability::KeepLab) || app(LabTrialReport::class)->trial() !== null) ? app(LabTrialReport::class)->waiting() : null,
            // Papers to sign and months to invoice for employers. Null: not here.
            // Requests to an ambulance service that nobody has answered. Null: not here.
            'ambulances' => $me->may(Ability::AskAmbulances) && app(AmbulanceDesk::class)->on($centre) ? app(AmbulancePages::class)->waiting() : null,
            // Patients in the emergency department now. Null: not here.
            // Emergencies whose money waits for somebody at the desk. Null: not here.
            'afterCare' => $me->may(Ability::MakeBills) && app(CareFirst::class)->on($centre) ? app(AfterCarePages::class)->waiting() : null,
            'operations' => $me->may(Ability::PrepareOperations) && app(BeforeDesk::class)->on($centre) ? app(BeforePages::class)->waiting($centre) : null,
            // Stays that are over and have no bill. Null: not here.
            'stayBills' => $me->may(Ability::WriteStayBills) && app(FinalDesk::class)->on($centre) ? app(FinalPages::class)->waiting() : null,
            // What families said and nobody has read. Null: not here.
            'says' => $me->may(Ability::HearFamilies) && app(SayDesk::class)->on($centre) ? app(SayPages::class)->waiting() : null,
            // Jobs that nobody has taken, and people who may go but cannot. Null: not here.
            'jobs' => $me->may(Ability::SeeJobs) && app(JobDesk::class)->on($centre) ? app(JobPages::class)->waiting() : null,
            'leaving' => $me->may(Ability::HelpLeave) && app(JobDesk::class)->on($centre) ? app(JobPages::class)->held() : null,
            // Questions from people who went home. Null: not here.
            'goingHome' => $me->may(Ability::SeeHomePages) && app(HomeDesk::class)->on($centre) ? app(HomePages::class)->waiting() + (app(AfterDesk::class)->on($centre) ? app(AfterPages::class)->waiting() : 0) : null,
            'theatre' => $me->may(Ability::SeeTheatre) && app(TheatreDesk::class)->on($centre) ? app(TheatrePages::class)->waiting($me) : null,
            'firstHour' => $me->may(Ability::RunFirstHour) && app(ArrivalBook::class)->on($centre) ? app(ArrivalPages::class)->waiting() : null,
            'employers' => ($me->may(Ability::KeepEmployers) || (($me->may(Ability::RegisterPatients) || $me->may(Ability::SignFitness) || $me->may(Ability::BillEmployers)) && app(EmployerReport::class)->isUsed())) && app(EmployerDesk::class)->on($centre) ? app(EmployerReport::class)->waiting($centre, $me) : null,
            'bench' => ($me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults)) && $this->updates->has(LabBench::UPDATE, $centre) && app(BenchReport::class)->isUsed() ? app(BenchReport::class)->waiting() : null,
            // Tasks, lessons, infections and reports that wait for this person. Null: not here.
            'quality' => $this->updates->has(TaskDesk::UPDATE, $centre) ? app(QualityReport::class)->waiting($centre, $me) : null,
            // What waits in Finance, and statements that wait for a doctor. Null: not here.
            'finance' => $me->may(Ability::SeeFinance) && $this->updates->has(Months::UPDATE, $centre) ? app(FinanceReport::class)->waiting($me) : null,
            'myShare' => $this->updates->has(Months::UPDATE, $centre) ? app(ShareDesk::class)->waiting($me) : null,
            // Patients in the online waiting room.
            'online' => $me->may(Ability::SeeOnline) ? $this->online->waiting() : 0,
        ];
    }

    /** @return array<string, mixed> */
    public function numbers(StaffMember $me, Centre $centre): array
    {
        $team = StaffMember::query()->get(['id', 'centre_id', 'roles', 'status']);
        $working = $team->where('status', 'active');
        $seesActivity = $me->may(Ability::SeeActivity);

        return [
            'news' => $this->news->forStaff($centre, $me),
            // The way to the first patient. Null: ready, or not for this person.
            'guide' => $me->may(Ability::ManageTeam) && $this->updates->has(StartGuide::UPDATE, $centre) && ! app(StartGuide::class)->isReady($centre) && ! ($guide = app(StartGuide::class)->of($centre))['ready'] ? $guide : null,
            'team' => ['active' => $working->count(), 'invited' => $team->where('status', 'invited')->count()],
            'roles' => $working->flatMap(fn (StaffMember $m): array => $m->roles)->countBy()
                ->map(fn (int $n, string $key): array => ['name' => $this->roles->title($key), 'value' => $n])->sortByDesc('value')->values()->all(),
            'patients' => Patient::query()->count(),
            'visitsToday' => $me->may(Ability::SeeDiary) ? $this->visitsToday() : null,
            'drafts' => $me->may(Ability::WriteNotes) ? $this->drafts($me) : [],
            // Notes that a doctor has to sign, or that a doctor sent back.
            'checks' => $me->may(Ability::WriteNotes) ? app(SecondSignature::class)->waiting($me) : [],
            'hasAddress' => BillSettings::current()->address !== null,
            'hasPrices' => ServicePrice::query()->exists(),
            'week' => $seesActivity ? $this->report->perDay(7) : null,
            'latest' => $seesActivity ? $this->report->latest(5) : [],
        ];
    }

    /** @return list<array{patient: string, name: string, at: string}> Notes that this person began and did not sign */
    private function drafts(StaffMember $me): array
    {
        $drafts = NoteDraft::query()->where('written_by', $me->id)->oldest('updated_at')->limit(20)->get();
        $names = Patient::query()->whereKey($drafts->pluck('patient_id'))->get()->keyBy('id');

        return array_values($drafts->filter(fn (NoteDraft $d): bool => $names->has($d->patient_id))->map(fn (NoteDraft $d): array => ['patient' => $d->patient_id, 'name' => $names[$d->patient_id]->name(), 'at' => $d->updated_at->copy()->setTimezone(Country::zone())->format('j M, H:i')])->all());
    }

    private function visitsToday(): int
    {
        $today = Country::of(config()->string('platform.country'))->today();

        return Visit::query()->whereNotIn('state', ['cancelled', 'missed'])->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())->count();
    }

    /** Tests, and samples from outside. Null: nothing of it is for this person. */
    private function lab(Centre $centre, StaffMember $me, bool $inbox): ?int
    {
        $here = ($me->may(Ability::SeeSamples) || $me->may(Ability::SetUpLab)) && $this->updates->has(LabBook::UPDATE, $centre) ? ($me->may(Ability::SeeSamples) ? app(LabReport::class)->waiting() : 0) + (! $inbox && $me->may(Ability::OrderTests) ? app(BenchReport::class)->unread($me) : 0) + (! $inbox && $me->may(Ability::ShowResults) && app(PlainDesk::class)->on($centre) ? app(PlainReport::class)->waiting($me) : 0) : null;

        return $here === null ? null : $here + app(CollectReport::class)->waiting($centre, $me);
    }
}
