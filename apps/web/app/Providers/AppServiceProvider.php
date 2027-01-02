<?php

declare(strict_types=1);

namespace App\Providers;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\AfterCare\AfterCareRules;
use App\AfterHome\AfterRules;
use App\Ambulances\AmbulanceRules;
use App\Backup\Postgres;
use App\BeforeOperation\BeforeRules;
use App\BillCheck\CheckRules;
use App\Buying\OrderRules;
use App\Calls\RoomRules;
use App\Care\Measures;
use App\Care\WarningLevels;
use App\CellSetup\SetupRules;
use App\Checks\ChecksRules;
use App\Claims\ClaimRules;
use App\Claims\CodeBook;
use App\Claims\CodeWords;
use App\ClaimStart\ClaimStartRules;
use App\ClaimTrial\TrialRules;
use App\Collecting\CollectRules;
use App\Connections\Catalogue;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\FreeDays;
use App\Country\TaxRates;
use App\CountryCell\CellRules;
use App\Database\ZonedPostgres;
use App\Delivery\DeliveryRules;
use App\Desk\DeskRules;
use App\Employers\EmployerRules;
use App\Exchange\ExchangeRules;
use App\Exchange\FhirShapes;
use App\Exchange\Measuring;
use App\Failures\FailRules;
use App\FamilySays\SayRules;
use App\Finance\FinanceRules;
use App\Finance\Shares;
use App\FirstHour\HourRules;
use App\FirstWeeks\TrainingRules;
use App\FollowUps\FollowRules;
use App\GoingHome\HomeRules;
use App\HomeCare\HomeCare;
use App\HospitalApp\AppRules;
use App\HospitalCare\CareRules;
use App\HospitalJobs\JobLimits;
use App\HospitalReports\HospitalLimits;
use App\Hosting\HostingRules;
use App\Hosting\JobTimes;
use App\HourChart\CloseRules;
use App\Identity\AppToken;
use App\Identity\CodeSender;
use App\Identity\MessageCodeSender;
use App\Imaging\ImageRules;
use App\Inbox\InboxRules;
use App\Inspections\InspectionRules;
use App\Lab\LabRules;
use App\LabMachines\LinkRules;
use App\LabQuality\LabQualityRules;
use App\LabTrial\LabTrialRules;
use App\Launch\LaunchRules;
use App\Library\LessonRules;
use App\LocalMoney\LocalMoney;
use App\LocalRules\LocalRules;
use App\Look\Looks;
use App\Machines\MachineRules;
use App\Matching\MatchRules;
use App\Messages\Messenger;
use App\Messages\PrivateWords;
use App\Messages\Templates;
use App\MoneyDay\MoneyDayRules;
use App\Monitors\MonitorRules;
use App\NoteHelp\HelpRules;
use App\Notes\NoteRules;
use App\OwnPart\OwnPartRules;
use App\OwnStart\TryingGate;
use App\Packages\Modules;
use App\Packages\VendorPlan;
use App\Plain\PlainRules;
use App\Privacy\AccountEvents;
use App\Privacy\ConsentBook;
use App\Programmes\ProgrammeRules;
use App\Proof\ProofRules;
use App\Protection\ProtectionRules;
use App\Push\PushRules;
use App\Quality\QualityRules;
use App\Repeats\RepeatRules;
use App\Reports\ReportRules;
use App\ResultWatch\ResultWatchRules;
use App\Safety\SafetyRules;
use App\SafetyReview\ReviewRules;
use App\SafetyReview\ThreatBook;
use App\SecondSite\SiteGate;
use App\SecondSite\SiteRules;
use App\Security\AppKeyVault;
use App\Security\CentreKeys;
use App\Security\KeyVault;
use App\Sharing\ShareRules;
use App\Shelf\ShelfRules;
use App\Shop\StoreRules;
use App\Sleep\SleepRules;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistRules;
use App\Staff\PeopleWorkRules;
use App\Start\PracticeGate;
use App\Start\StartRules;
use App\StartDays\StartDaysRules;
use App\StayFinal\FinalLimits;
use App\Support\Films;
use App\Support\HelpReport;
use App\Talks\TalkRules;
use App\Teaching\TeachRules;
use App\Tenancy\CentreContext;
use App\TestWords\TestWordDesk;
use App\TestWords\TestWordRules;
use App\Theatre\TheatreRules;
use App\TheatreCount\CountRules;
use App\TheatreStock\TheatreStockRules;
use App\Trips\TripRules;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use App\WardLead\LeadLimits;
use App\WardPilot\PilotRules;
use App\WardPlan\WardPlanRules;
use App\Wards\WardGate;
use App\Wards\WardRules;
use App\Watch\WatchRules;
use App\Ways\WayRules;
use App\Words\AddedLanguages;
use App\Words\Languages;
use App\Words\WordRules;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use RuntimeException;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // This helper of the page library writes every opened page into files, with the patients on it. By itself it runs on each test system. Here nobody can switch it on.
        config(['inertia.devtools.enabled' => false]);

        Connection::resolverFor('pgsql', fn (...$with): ZonedPostgres => new ZonedPostgres(...$with));
        // Scoped, not singleton: a long-running worker starts each request without a centre.
        $this->app->scoped(CentreContext::class);
        $this->app->scoped(CentreKeys::class);
        $this->app->scoped(Modules::class);
        $this->app->scoped(Looks::class);
        $this->app->scoped(Updates::class);
        $this->app->scoped(WardGate::class);
        $this->app->scoped(Languages::class);
        $this->app->scoped(Shares::class);
        $this->app->singleton(DeskRules::class, fn (): DeskRules => new DeskRules(base_path('../../packages/domain/desk.json')));
        $this->app->singleton(FinanceRules::class, fn (): FinanceRules => new FinanceRules(base_path('../../packages/domain/finance.json')));
        $this->app->singleton(UpdateRules::class, fn (): UpdateRules => new UpdateRules(base_path('../../packages/domain/updates.json')));
        $this->app->singleton(RoleBook::class, fn (): RoleBook => new RoleBook(base_path('../../packages/domain')));
        $this->app->singleton(ConsentBook::class, fn (Application $app): ConsentBook => new ConsentBook(base_path('../../packages/domain/consents.json'), $app->make(AccountEvents::class)));
        $this->app->bind(CodeSender::class, MessageCodeSender::class);
        $this->app->singleton(Templates::class, fn (): Templates => new Templates(base_path('../../packages/domain/messages.json')));
        $this->app->singleton(TestWordRules::class, fn (): TestWordRules => new TestWordRules(base_path('../../packages/domain/test-words.json')));
        $this->app->scoped(WordRules::class, fn (): WordRules => new WordRules(base_path('../../packages/domain/words'), fn (): array => app(TestWordDesk::class)->words(), fn (): array => Country::here()->languages, AddedLanguages::all(...)));
        $this->app->scoped(FreeDays::class);
        $this->app->scoped(TaxRates::class);
        $this->app->singleton(PrivateWords::class, fn (): PrivateWords => new PrivateWords(base_path('../../packages/domain/private-words.json')));
        $this->app->singleton(Measures::class, fn (): Measures => new Measures(base_path('../../packages/domain/vitals.json')));
        $this->app->scoped(WarningLevels::class, fn (Application $app): WarningLevels => new WarningLevels(base_path('../../packages/domain/warning-levels.json'), $app->make(ActivityLog::class)));
        // Once for each page. It was read and taken apart about 30 times for each menu (test with ten cells, sprint 30).
        $this->app->scoped(Catalogue::class, fn (Application $app): Catalogue => new Catalogue(base_path('../../packages/domain/connections.json'), config()->boolean('platform.demo') && ! $app->isProduction()));
        $this->app->singleton(RoomRules::class);
        $this->app->scoped(HelpRules::class, fn (): HelpRules => new HelpRules(base_path('../../packages/domain')));
        $this->app->scoped(LessonRules::class, fn (): LessonRules => new LessonRules(base_path('../../packages/domain/lessons.json')));
        $this->app->scoped(NoteRules::class, fn (): NoteRules => new NoteRules(base_path('../../packages/domain/note.json')));
        $this->app->scoped(ShareRules::class, fn (): ShareRules => new ShareRules(base_path('../../packages/domain/share.json')));
        $this->app->scoped(HelpReport::class, fn (): HelpReport => new HelpReport(base_path('../../packages/domain/help.json')));
        $this->app->bind(Postgres::class, fn (): Postgres => new Postgres(config()->string('platform.backup.programs')));
        $this->app->scoped(SafetyRules::class, fn (): SafetyRules => new SafetyRules(base_path('../../packages/domain/safety.json'), config()->string('platform.country')));
        $this->app->singleton(TrainingRules::class, fn (): TrainingRules => new TrainingRules(base_path('../../packages/domain/training.json')));
        $this->app->singleton(LabTrialRules::class, fn (): LabTrialRules => new LabTrialRules(base_path('../../packages/domain/lab-trial.json')));
        $this->app->singleton(LabQualityRules::class, fn (): LabQualityRules => new LabQualityRules(base_path('../../packages/domain/lab-quality.json')));
        $this->app->singleton(MatchRules::class, fn (): MatchRules => new MatchRules(base_path('../../packages/domain/matching.json')));
        $this->app->singleton(ChecksRules::class, fn (): ChecksRules => new ChecksRules(base_path('../../packages/domain/checks.json')));
        $this->app->singleton(RepeatRules::class, fn (): RepeatRules => new RepeatRules(base_path('../../packages/domain/repeat.json')));
        $this->app->singleton(CollectRules::class, fn (): CollectRules => new CollectRules(base_path('../../packages/domain/collect.json')));
        $this->app->singleton(InspectionRules::class, fn (): InspectionRules => new InspectionRules(base_path('../../packages/domain/inspect.json')));
        $this->app->singleton(ReviewRules::class, fn (): ReviewRules => new ReviewRules(base_path('../../packages/domain/safety-review.json')));
        $this->app->singleton(ThreatBook::class, fn (): ThreatBook => new ThreatBook(base_path('../../docs/safety/threats.md')));
        $this->app->singleton(ProofRules::class, fn (): ProofRules => new ProofRules(base_path('../../packages/domain/proof.json')));
        $this->app->singleton(CodeWords::class, fn (): CodeWords => new CodeWords(base_path('../../packages/domain/code-hints.json')));
        $this->app->singleton(EmployerRules::class, fn (): EmployerRules => new EmployerRules(base_path('../../packages/domain/employers.json'), app(ExchangeRules::class)));
        $this->app->singleton(LinkRules::class, fn (): LinkRules => new LinkRules(base_path('../../packages/domain/lab-machines.json')));
        $this->app->singleton(ExchangeRules::class, fn (): ExchangeRules => new ExchangeRules(base_path('../../packages/domain/exchange.json')));
        $this->app->singleton(Measuring::class, fn (): Measuring => new Measuring(base_path('../../packages/domain/vitals.json')));
        // Marks of our own begin with our own address.
        $this->app->bind(FhirShapes::class, fn (): FhirShapes => new FhirShapes(rtrim(config()->string('app.url'), '/').'/fhir'));
        $this->app->singleton(ClaimRules::class, fn (): ClaimRules => new ClaimRules(base_path('../../packages/domain/claims.json')));
        $this->app->scoped(CodeBook::class);
        $this->app->scoped(Films::class, fn (): Films => new Films(base_path('../../packages/domain/films.json'), app(Updates::class)));
        $this->app->singleton(TrialRules::class, fn (): TrialRules => new TrialRules(base_path('../../packages/domain/claim-trial.json')));
        $this->app->singleton(WardRules::class, fn (): WardRules => new WardRules(base_path('../../packages/domain/wards.json')));
        $this->app->singleton(TeachRules::class, fn (): TeachRules => new TeachRules(base_path('../../packages/domain/teach.json')));
        $this->app->singleton(ClaimStartRules::class, fn (): ClaimStartRules => new ClaimStartRules(base_path('../../packages/domain/claim-start.json')));
        $this->app->singleton(CellRules::class, fn (): CellRules => new CellRules(base_path('../../packages/domain/country-cell.json')));
        $this->app->singleton(SetupRules::class, fn (): SetupRules => new SetupRules(base_path('../../packages/domain/cell-setup.json')));
        $this->app->singleton(ResultWatchRules::class, fn (): ResultWatchRules => new ResultWatchRules(base_path('../../packages/domain/result-watch.json')));
        $this->app->singleton(HostingRules::class, fn (): HostingRules => new HostingRules(base_path('../../packages/domain/hosting.json')));
        $this->app->singleton(InboxRules::class, fn (): InboxRules => new InboxRules(base_path('../../packages/domain/inbox.json')));
        $this->app->singleton(FollowRules::class, fn (): FollowRules => new FollowRules(base_path('../../packages/domain/follow.json')));
        $this->app->singleton(PlainRules::class, fn (): PlainRules => new PlainRules(base_path('../../packages/domain/plain.json')));
        $this->app->singleton(AmbulanceRules::class, fn (): AmbulanceRules => new AmbulanceRules(base_path('../../packages/domain/ambulances.json')));
        $this->app->singleton(AfterCareRules::class, fn (): AfterCareRules => new AfterCareRules(base_path('../../packages/domain/after-care.json')));
        $this->app->singleton(HourRules::class, fn (): HourRules => new HourRules(base_path('../../packages/domain/first-hour.json')));
        $this->app->singleton(TripRules::class, fn (): TripRules => new TripRules(base_path('../../packages/domain/trips.json')));
        $this->app->singleton(OwnPartRules::class, fn (): OwnPartRules => new OwnPartRules(base_path('../../packages/domain/patient-money.json')));
        $this->app->singleton(ImageRules::class, fn (): ImageRules => new ImageRules(base_path('../../packages/domain/imaging.json')));
        $this->app->scoped(CountryKit::class, fn ($app): CountryKit => new CountryKit(base_path('../../packages/domain/country-kit.json'), $app->make(Updates::class), $app->make(UpdateRules::class), $app->make(ActivityLog::class)));
        $this->app->singleton(TheatreStockRules::class, fn (): TheatreStockRules => new TheatreStockRules(base_path('../../packages/domain/theatre-stock.json')));
        $this->app->singleton(MonitorRules::class, fn (): MonitorRules => new MonitorRules(base_path('../../packages/domain/monitors.json')));
        $this->app->singleton(CountRules::class, fn (): CountRules => new CountRules(base_path('../../packages/domain/theatre-count.json')));
        $this->app->singleton(TheatreRules::class, fn (): TheatreRules => new TheatreRules(base_path('../../packages/domain/theatre.json')));
        $this->app->singleton(SleepRules::class, fn (): SleepRules => new SleepRules(base_path('../../packages/domain/sleep.json')));
        $this->app->singleton(HospitalLimits::class, fn (): HospitalLimits => new HospitalLimits(base_path('../../packages/domain/hospital-reports.json')));
        $this->app->singleton(AppRules::class, fn (): AppRules => new AppRules(base_path('../../packages/domain/hospital-app.json')));
        $this->app->singleton(WardPlanRules::class, fn (): WardPlanRules => new WardPlanRules(base_path('../../packages/domain/ward-plan.json')));
        $this->app->singleton(MoneyDayRules::class, fn (): MoneyDayRules => new MoneyDayRules(base_path('../../packages/domain/money-day.json')));
        $this->app->singleton(CareRules::class, fn (): CareRules => new CareRules(base_path('../../packages/domain/hospital-care.json')));
        $this->app->singleton(StartDaysRules::class, fn (): StartDaysRules => new StartDaysRules(base_path('../../packages/domain/start-days.json')));
        $this->app->singleton(LocalMoney::class, fn (): LocalMoney => new LocalMoney(base_path('../../packages/domain/local-money.json')));
        $this->app->singleton(LocalRules::class, fn (): LocalRules => new LocalRules(base_path('../../packages/domain/local-rules.json')));
        $this->app->singleton(PilotRules::class, fn (): PilotRules => new PilotRules(base_path('../../packages/domain/ward-pilot.json')));
        $this->app->singleton(FailRules::class, fn (): FailRules => new FailRules(base_path('../../packages/domain/failures.json')));
        $this->app->singleton(CheckRules::class, fn (): CheckRules => new CheckRules(base_path('../../packages/domain/bill-check.json')));
        $this->app->singleton(FinalLimits::class, fn (): FinalLimits => new FinalLimits(base_path('../../packages/domain/stay-final.json')));
        $this->app->singleton(SayRules::class, fn (): SayRules => new SayRules(base_path('../../packages/domain/family-says.json')));
        $this->app->singleton(JobLimits::class, fn (): JobLimits => new JobLimits(base_path('../../packages/domain/hospital-jobs.json')));
        $this->app->singleton(LeadLimits::class, fn (): LeadLimits => new LeadLimits(base_path('../../packages/domain/ward-lead.json')));
        $this->app->singleton(CloseRules::class, fn (): CloseRules => new CloseRules(base_path('../../packages/domain/close-care.json')));
        $this->app->singleton(AfterRules::class, fn (): AfterRules => new AfterRules(base_path('../../packages/domain/after-home.json')));
        $this->app->singleton(HomeRules::class, fn (): HomeRules => new HomeRules(base_path('../../packages/domain/going-home.json')));
        $this->app->singleton(BeforeRules::class, fn (): BeforeRules => new BeforeRules(base_path('../../packages/domain/before-operation.json')));
        $this->app->singleton(SiteRules::class, fn (): SiteRules => new SiteRules(base_path('../../packages/domain/second-site.json')));
        $this->app->singleton(WatchRules::class, fn (): WatchRules => new WatchRules(base_path('../../packages/domain/watch.json')));
        $this->app->singleton(VendorPlan::class, fn (): VendorPlan => new VendorPlan(base_path('../../packages/domain/vendor-plan.json')));
        $this->app->singleton(LaunchRules::class, fn (): LaunchRules => new LaunchRules(base_path('../../packages/domain/launch.json')));
        $this->app->singleton(ProtectionRules::class, fn (): ProtectionRules => new ProtectionRules(base_path('../../packages/domain/protection.json')));
        $this->app->singleton(TalkRules::class, fn (): TalkRules => new TalkRules(base_path('../../packages/domain/talk.json')));
        $this->app->singleton(PushRules::class, fn (): PushRules => new PushRules(base_path('../../packages/domain/push.json')));
        $this->app->singleton(QualityRules::class, fn (): QualityRules => new QualityRules(base_path('../../packages/domain/quality.json')));
        $this->app->singleton(LabRules::class, fn (): LabRules => new LabRules(base_path('../../packages/domain/lab.json')));
        $this->app->singleton(MachineRules::class, fn (): MachineRules => new MachineRules(base_path('../../packages/domain/machines.json')));
        $this->app->singleton(ProgrammeRules::class, fn (): ProgrammeRules => new ProgrammeRules(base_path('../../packages/domain/programmes.json')));
        $this->app->scoped(HomeCare::class, fn (Application $app): HomeCare => new HomeCare(base_path('../../packages/domain/home-care.json'), $app->make(Messenger::class), $app->make(AccountEvents::class), $app->make(Updates::class)));
        $this->app->singleton(StartRules::class, fn (): StartRules => new StartRules(base_path('../../packages/domain/start.json')));
        $this->app->scoped(PracticeGate::class);
        $this->app->scoped(TryingGate::class);
        $this->app->singleton(PeopleWorkRules::class, fn (): PeopleWorkRules => new PeopleWorkRules(base_path('../../packages/domain/people-work.json')));
        $this->app->singleton(PeopleCareRules::class, fn (): PeopleCareRules => new PeopleCareRules(base_path('../../packages/domain/people-care.json')));
        $this->app->singleton(SpecialistRules::class, fn (): SpecialistRules => new SpecialistRules(base_path('../../packages/domain/specialists.json')));
        $this->app->singleton(ReportRules::class, fn (): ReportRules => new ReportRules(base_path('../../packages/domain/reports.json')));
        $this->app->singleton(ShelfRules::class, fn (): ShelfRules => new ShelfRules(base_path('../../packages/domain/shelf.json')));
        $this->app->singleton(WayRules::class, fn (): WayRules => new WayRules(base_path('../../packages/domain/way.json')));
        $this->app->singleton(DeliveryRules::class, fn (): DeliveryRules => new DeliveryRules(base_path('../../packages/domain/delivery.json')));
        $this->app->singleton(OrderRules::class, fn (): OrderRules => new OrderRules(base_path('../../packages/domain/order.json')));
        $this->app->scoped(StoreRules::class, fn (): StoreRules => new StoreRules(base_path('../../packages/domain/store.json'), config()->string('platform.country')));
        $this->app->bind(KeyVault::class, function (Application $app): KeyVault {
            // Real centres need their keys locked outside this server. AWS KMS is connected with hosting.
            if ($app->isProduction()) {
                throw new RuntimeException('Connect a key service before production.');
            }

            return $app->make(AppKeyVault::class);
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        // Behind a load balancer. Without this every visitor has one and the same address, and limits hit everybody at once.
        TrustProxies::at(config()->array('platform.trusted_proxies'));
        // The workers of a site that waits take nothing out of the queue.
        Event::listen(Looping::class, fn (): ?bool => app(SiteGate::class)->open() ? null : false);
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $e) => app(JobTimes::class)->ran($e->task, $e->runtime, $e->task->exitCode !== 0));
        Sanctum::usePersonalAccessTokenModel(AppToken::class);
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('desk', fn (Request $request): Limit => Limit::perMinute(600)->by('desk:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('bank-file', fn (Request $request): Limit => Limit::perHour(40)->by('bank-file:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('own-visits', fn (Request $request): Limit => Limit::perHour(30)->by('visits:'.$request->user()?->getAuthIdentifier()));
        // The page asks every three seconds, and one account can have two pages open.
        RateLimiter::for('room', fn (Request $request): Limit => Limit::perMinute(120)->by('room:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('call-notes', fn (Request $request): Limit => Limit::perMinute(200)->by('call:'.($request->user()?->getAuthIdentifier() ?? ($request->hasSession() ? $request->session()->getId() : $request->ip()))));
        RateLimiter::for('shop-photos', fn (Request $request): Limit => Limit::perHour(300)->by('shop-photos:'.$request->user()?->getAuthIdentifier()));
        // A pharmacy without an account: by address, and each code has its own limit too, see PharmacyDoor.
        RateLimiter::for('pharmacy', fn (Request $request): Limit => Limit::perMinute(app()->isProduction() ? 30 : 1000)->by('pharmacy:'.$request->ip()));
        RateLimiter::for('home', fn (Request $request): Limit => Limit::perHour(20)->by('home:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('treatment', fn (Request $request): Limit => Limit::perMinute(90)->by('treatment:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('share', fn (Request $request): Limit => Limit::perHour(30)->by('share:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('help', fn (Request $request): Limit => Limit::perHour(40)->by('help:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('note-help', fn (Request $request): Limit => Limit::perHour(60)->by('note-help:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('papers', fn (Request $request): Limit => Limit::perHour(40)->by('papers:'.$request->user()?->getAuthIdentifier()));
        // A code has 8 numbers and lives 15 minutes: nobody gets enough tries to guess one.
        RateLimiter::for('connect', fn (Request $request): Limit => Limit::perHour(10)->by('connect:'.$request->user()?->getAuthIdentifier()));
        // A hospital has one address for many people. The code itself cannot be guessed.
        // A key is random and long, so guessing is hopeless. This only keeps the noise down.
        RateLimiter::for('exchange-key', fn (Request $request): Limit => Limit::perMinute(30)->by('exchange-key:'.$request->ip()));
        // After a night without internet a whole queue comes at once.
        // One monitor sends once a minute. What waited comes in one go.
        RateLimiter::for('monitor', fn (Request $request): Limit => Limit::perMinute(120)->by('monitor:'.hash('sha256', (string) $request->bearerToken()).$request->ip()));
        RateLimiter::for('lab-machine', fn (Request $request): Limit => Limit::perMinute(600)->by('lab-machine:'.hash('sha256', (string) $request->bearerToken()).$request->ip()));
        RateLimiter::for('exchange', fn (Request $request): Limit => Limit::perMinute(600)->by('exchange:'.hash('sha256', (string) $request->bearerToken()).$request->ip()));
        RateLimiter::for('over', fn (Request $request): Limit => Limit::perMinute(120)->by('over:'.$request->ip()));
        // Each new question costs HQ a little.
        RateLimiter::for('ask-help', fn (Request $request): Limit => Limit::perHour(app()->isProduction() ? 15 : 1000)->by('ask-help:'.$request->ip()));
        RateLimiter::for('join', fn (Request $request): Limit => Limit::perHour(app()->isProduction() ? 10 : 1000)->by('join:'.$request->ip()));
        // All browser tests come from one address, so test systems need more room.
        RateLimiter::for('sign-in', fn (Request $request): Limit => Limit::perMinute(app()->isProduction() ? 60 : 1000)->by((string) $request->ip()));
    }
}
