<?php

declare(strict_types=1);

use App\Http\Controllers\AdviceController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AmbulanceController;
use App\Http\Controllers\AskController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\CarryController;
use App\Http\Controllers\Centre\ActivityController;
use App\Http\Controllers\Centre\AdmissionController;
use App\Http\Controllers\Centre\AfterCareController;
use App\Http\Controllers\Centre\AfterHomeController;
use App\Http\Controllers\Centre\AmbulancesController;
use App\Http\Controllers\Centre\AnswersController;
use App\Http\Controllers\Centre\BankController;
use App\Http\Controllers\Centre\BedBoardController;
use App\Http\Controllers\Centre\BeginController;
use App\Http\Controllers\Centre\BenchController;
use App\Http\Controllers\Centre\BillCheckController;
use App\Http\Controllers\Centre\BillsController;
use App\Http\Controllers\Centre\BirthsController;
use App\Http\Controllers\Centre\BuyingController;
use App\Http\Controllers\Centre\CareController;
use App\Http\Controllers\Centre\CasesController;
use App\Http\Controllers\Centre\ChecksController;
use App\Http\Controllers\Centre\ClaimsController;
use App\Http\Controllers\Centre\ClaimSideController;
use App\Http\Controllers\Centre\CollectController;
use App\Http\Controllers\Centre\ComingController;
use App\Http\Controllers\Centre\CounselController;
use App\Http\Controllers\Centre\DeathController;
use App\Http\Controllers\Centre\DeskController;
use App\Http\Controllers\Centre\DiaryController;
use App\Http\Controllers\Centre\DrawersController;
use App\Http\Controllers\Centre\EmergencyBoardController;
use App\Http\Controllers\Centre\EmployersController;
use App\Http\Controllers\Centre\ExchangeController;
use App\Http\Controllers\Centre\EyesController;
use App\Http\Controllers\Centre\FailuresController;
use App\Http\Controllers\Centre\FamilyNewsController as CentreFamilyNews;
use App\Http\Controllers\Centre\FamilySaysController;
use App\Http\Controllers\Centre\FinanceController;
use App\Http\Controllers\Centre\FirstHourController;
use App\Http\Controllers\Centre\FirstWeeksController;
use App\Http\Controllers\Centre\FollowController;
use App\Http\Controllers\Centre\HelpController as CentreHelp;
use App\Http\Controllers\Centre\HomeController;
use App\Http\Controllers\Centre\HomePagesController;
use App\Http\Controllers\Centre\HospitalDayController as CentreHospitalDay;
use App\Http\Controllers\Centre\HospitalJobsController;
use App\Http\Controllers\Centre\HospitalReportController;
use App\Http\Controllers\Centre\HourChartController;
use App\Http\Controllers\Centre\HoursController;
use App\Http\Controllers\Centre\ImagingController;
use App\Http\Controllers\Centre\ImportController;
use App\Http\Controllers\Centre\InboxController;
use App\Http\Controllers\Centre\IncomeController;
use App\Http\Controllers\Centre\InspectionsController;
use App\Http\Controllers\Centre\LabController;
use App\Http\Controllers\Centre\LabQualityController;
use App\Http\Controllers\Centre\LabTrialController;
use App\Http\Controllers\Centre\LastDaysController;
use App\Http\Controllers\Centre\LettersController;
use App\Http\Controllers\Centre\LibraryController;
use App\Http\Controllers\Centre\LocalLabController;
use App\Http\Controllers\Centre\LocalMoneyController;
use App\Http\Controllers\Centre\LocalRulesController;
use App\Http\Controllers\Centre\LookController;
use App\Http\Controllers\Centre\MachinesController;
use App\Http\Controllers\Centre\MatchingController;
use App\Http\Controllers\Centre\MedicineRoundController;
use App\Http\Controllers\Centre\MoneyCheckController;
use App\Http\Controllers\Centre\MoneyDayController;
use App\Http\Controllers\Centre\MonitorController;
use App\Http\Controllers\Centre\NoteHelpController;
use App\Http\Controllers\Centre\NotesController;
use App\Http\Controllers\Centre\OnlineBookingController;
use App\Http\Controllers\Centre\OperationsController;
use App\Http\Controllers\Centre\OrdersController as CentreOrders;
use App\Http\Controllers\Centre\OwnChecksController;
use App\Http\Controllers\Centre\OwnPartController;
use App\Http\Controllers\Centre\PackageController;
use App\Http\Controllers\Centre\PassportController as CentrePassport;
use App\Http\Controllers\Centre\PatientAppController;
use App\Http\Controllers\Centre\PatientsController;
use App\Http\Controllers\Centre\PhoneCallsController;
use App\Http\Controllers\Centre\PlansController;
use App\Http\Controllers\Centre\PracticeDoorController;
use App\Http\Controllers\Centre\PricesController;
use App\Http\Controllers\Centre\ProgrammesController;
use App\Http\Controllers\Centre\ProofController;
use App\Http\Controllers\Centre\QualityController;
use App\Http\Controllers\Centre\QueueController;
use App\Http\Controllers\Centre\QuotesController as CentreQuotes;
use App\Http\Controllers\Centre\ReadingController;
use App\Http\Controllers\Centre\RepeatsController;
use App\Http\Controllers\Centre\ReportsController;
use App\Http\Controllers\Centre\RoomController as CentreRooms;
use App\Http\Controllers\Centre\RoundsController;
use App\Http\Controllers\Centre\SafetyController as CentreSafety;
use App\Http\Controllers\Centre\ScriptsController;
use App\Http\Controllers\Centre\SettingsController as CentreSettings;
use App\Http\Controllers\Centre\SharesController;
use App\Http\Controllers\Centre\ShelfController;
use App\Http\Controllers\Centre\SignController;
use App\Http\Controllers\Centre\SleepController;
use App\Http\Controllers\Centre\StartController as CentreStartController;
use App\Http\Controllers\Centre\StartDaysController;
use App\Http\Controllers\Centre\StayBillsController;
use App\Http\Controllers\Centre\StayClaimsController;
use App\Http\Controllers\Centre\StayMedicinesController as CentreStayMedicines;
use App\Http\Controllers\Centre\StayPricesController;
use App\Http\Controllers\Centre\StoreController as CentreStore;
use App\Http\Controllers\Centre\TalkController;
use App\Http\Controllers\Centre\TalksController;
use App\Http\Controllers\Centre\TeachController;
use App\Http\Controllers\Centre\TeamController;
use App\Http\Controllers\Centre\TeethController;
use App\Http\Controllers\Centre\TextsController;
use App\Http\Controllers\Centre\TheatreController;
use App\Http\Controllers\Centre\TheatreCountController;
use App\Http\Controllers\Centre\TheatrePlanController;
use App\Http\Controllers\Centre\TheatreStockController;
use App\Http\Controllers\Centre\TherapyController;
use App\Http\Controllers\Centre\TripsController;
use App\Http\Controllers\Centre\VisitPackagesController;
use App\Http\Controllers\Centre\VoiceController;
use App\Http\Controllers\Centre\WardAccessController;
use App\Http\Controllers\Centre\WardLeadController;
use App\Http\Controllers\Centre\WardPaperController;
use App\Http\Controllers\Centre\WardPilotController;
use App\Http\Controllers\Centre\WardPlanController;
use App\Http\Controllers\Centre\WardRoundController;
use App\Http\Controllers\Centre\WardScanController;
use App\Http\Controllers\Centre\WardsController;
use App\Http\Controllers\Centre\WardShiftController;
use App\Http\Controllers\Centre\WardStockController;
use App\Http\Controllers\Centre\WaysController;
use App\Http\Controllers\Centre\WorkController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DeskPageController;
use App\Http\Controllers\DropController;
use App\Http\Controllers\EmployerController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\Hq\AgentsController;
use App\Http\Controllers\Hq\AppsController;
use App\Http\Controllers\Hq\CellPlanController;
use App\Http\Controllers\Hq\CellsController;
use App\Http\Controllers\Hq\CellSetupController;
use App\Http\Controllers\Hq\CentresController;
use App\Http\Controllers\Hq\ClaimLinksController;
use App\Http\Controllers\Hq\ClaimStartsController;
use App\Http\Controllers\Hq\CostController;
use App\Http\Controllers\Hq\CountriesController;
use App\Http\Controllers\Hq\CountryCellController;
use App\Http\Controllers\Hq\CountryFormsController;
use App\Http\Controllers\Hq\CountryMoneyController;
use App\Http\Controllers\Hq\CountryTestsController;
use App\Http\Controllers\Hq\DisputesController;
use App\Http\Controllers\Hq\ExchangeController as HqExchange;
use App\Http\Controllers\Hq\FirstOrdersController;
use App\Http\Controllers\Hq\FixesController;
use App\Http\Controllers\Hq\HelpController as HqHelp;
use App\Http\Controllers\Hq\HospitalAppController;
use App\Http\Controllers\Hq\HospitalCareController;
use App\Http\Controllers\Hq\InvoicesController;
use App\Http\Controllers\Hq\LateOrdersController;
use App\Http\Controllers\Hq\LaunchController;
use App\Http\Controllers\Hq\LeadsController;
use App\Http\Controllers\Hq\LessonsController;
use App\Http\Controllers\Hq\LevelsController;
use App\Http\Controllers\Hq\LibraryDeskController;
use App\Http\Controllers\Hq\NewsController;
use App\Http\Controllers\Hq\OnCallController;
use App\Http\Controllers\Hq\OwnStartsController;
use App\Http\Controllers\Hq\PackagesController;
use App\Http\Controllers\Hq\PartnersController;
use App\Http\Controllers\Hq\ProtectionController;
use App\Http\Controllers\Hq\QuestionsController;
use App\Http\Controllers\Hq\RequestsController;
use App\Http\Controllers\Hq\ResultWatchController;
use App\Http\Controllers\Hq\RoomController as HqRoomController;
use App\Http\Controllers\Hq\SafetyController as HqSafety;
use App\Http\Controllers\Hq\SafetyReviewController;
use App\Http\Controllers\Hq\SecondSiteController;
use App\Http\Controllers\Hq\SettingsController as HqSettings;
use App\Http\Controllers\Hq\ShareLibraryController;
use App\Http\Controllers\Hq\StartsController;
use App\Http\Controllers\Hq\StoreController as HqStore;
use App\Http\Controllers\Hq\SwitchTrialController;
use App\Http\Controllers\Hq\TeachingController;
use App\Http\Controllers\Hq\TestWordsController;
use App\Http\Controllers\Hq\TrainingController;
use App\Http\Controllers\Hq\TrendsController;
use App\Http\Controllers\Hq\UpdatesController;
use App\Http\Controllers\Hq\WardByWardController;
use App\Http\Controllers\Hq\WebsiteController;
use App\Http\Controllers\Hq\WordsController;
use App\Http\Controllers\Identity\EmailController;
use App\Http\Controllers\Identity\MySignInController;
use App\Http\Controllers\Identity\SecondStepController;
use App\Http\Controllers\Identity\SignInController;
use App\Http\Controllers\Identity\StartController;
use App\Http\Controllers\InspectorController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\LabDoorController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LogoController;
use App\Http\Controllers\NextController;
use App\Http\Controllers\OpenPagesController;
use App\Http\Controllers\OverController;
use App\Http\Controllers\Partner\PartnerController;
use App\Http\Controllers\Patient\CardController;
use App\Http\Controllers\Patient\DoorController;
use App\Http\Controllers\Patient\FamilyNewsController;
use App\Http\Controllers\Patient\GoingHomeController;
use App\Http\Controllers\Patient\HelpController as PatientHelp;
use App\Http\Controllers\Patient\HomeCareController;
use App\Http\Controllers\Patient\HospitalDayController;
use App\Http\Controllers\Patient\ImplantsController;
use App\Http\Controllers\Patient\LeaveController;
use App\Http\Controllers\Patient\MoneyController;
use App\Http\Controllers\Patient\MyHospitalController;
use App\Http\Controllers\Patient\OperationController;
use App\Http\Controllers\Patient\PackagesController as MyPackagesController;
use App\Http\Controllers\Patient\PassportController;
use App\Http\Controllers\Patient\PeopleController;
use App\Http\Controllers\Patient\PrivacyController;
use App\Http\Controllers\Patient\ResultsController;
use App\Http\Controllers\Patient\RoomController as PatientRoomPages;
use App\Http\Controllers\Patient\SaysController;
use App\Http\Controllers\Patient\ScriptsController as MyScriptsController;
use App\Http\Controllers\Patient\ShareController as PatientShare;
use App\Http\Controllers\Patient\StayController;
use App\Http\Controllers\Patient\StayMedicinesController;
use App\Http\Controllers\Patient\SystemsController;
use App\Http\Controllers\Patient\TreatmentController;
use App\Http\Controllers\Patient\VisitsController;
use App\Http\Controllers\Patient\WorkPapersController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PharmacyController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\PulseController;
use App\Http\Controllers\ReaderController;
use App\Http\Controllers\ReviewerController;
use App\Http\Controllers\SchemeController;
use App\Http\Controllers\ScreenController;
use App\Http\Controllers\SharedPassportController;
use App\Http\Controllers\ShopPhotoController;
use App\Http\Controllers\TestPayController;
use App\Http\Controllers\Vendor\BranchesController;
use App\Http\Controllers\Vendor\DeliveriesController;
use App\Http\Controllers\Vendor\HelpController as VendorHelp;
use App\Http\Controllers\Vendor\MoneyController as VendorMoneyController;
use App\Http\Controllers\Vendor\OrdersController as VendorOrders;
use App\Http\Controllers\Vendor\PackageController as VendorPackageController;
use App\Http\Controllers\Vendor\ProductsController;
use App\Http\Controllers\Vendor\QuotesController as VendorQuotes;
use App\Http\Controllers\Vendor\RecallsController;
use App\Http\Controllers\Vendor\ReturnsController;
use App\Http\Controllers\Vendor\SellController;
use App\Http\Controllers\Vendor\ServiceController;
use App\Http\Controllers\Vendor\ShopController;
use App\Http\Controllers\Vendor\UsedGoodsController;
use App\Http\Controllers\WritesController;
use App\Http\Middleware\CallPage;
use App\Http\Middleware\ClosedInPractice;
use App\Http\Middleware\CountForUpdates;
use App\Http\Middleware\EnsureDemoIsOn;
use App\Http\Middleware\EnterAgent;
use App\Http\Middleware\EnterAmbulance;
use App\Http\Middleware\EnterCentre;
use App\Http\Middleware\EnterEmployer;
use App\Http\Middleware\EnterHq;
use App\Http\Middleware\EnterPartner;
use App\Http\Middleware\EnterVendor;
use App\Http\Middleware\KnowThePerson;
use App\Http\Middleware\OnlySetUp;
use App\Http\Middleware\OwnWard;
use App\Http\Middleware\RequireSecondStep;
use Illuminate\Support\Facades\Route;

// A call that a phone app opens in the browser of the phone. The link itself is the key, once.
Route::get('/interpreter/{code}', [CallController::class, 'interpreter'])->where('code', '[0-9a-f]{40}')->middleware('throttle:30,1')->name('interpreter');
Route::get('/call/enter/{code}', [CallController::class, 'enter'])->where('code', '[0-9a-f]{48}')->middleware('throttle:30,1')->name('call.enter');
Route::middleware('throttle:call-notes')->group(function (): void {
    Route::get('/call', [CallController::class, 'show'])->middleware(CallPage::class)->name('call');
    Route::post('/call/promise', [CallController::class, 'promise']);
    Route::post('/call/ticket', [CallController::class, 'ticket']);
    Route::post('/call/dropped', [CallController::class, 'dropped']);
    Route::post('/call/notes', [CallController::class, 'notes']);
});

Route::get('/', [PublicSiteController::class, 'show'])->name('website');
Route::withoutMiddleware('web')->middleware('throttle:120,1')->group(function (): void {
    Route::get('/robots.txt', [PublicSiteController::class, 'robots']);
    Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap']);
    Route::get('/llms.txt', [PublicSiteController::class, 'forAssistants']);
});
Route::get('/for/{page}', [PublicSiteController::class, 'show'])->whereIn('page', ['doctors', 'centres', 'laboratories', 'hospitals', 'shops', 'patients'])->name('site.for');

foreach (['prices', 'switch', 'safety', 'agents'] as $sitePage) {
    Route::get("/{$sitePage}", [PublicSiteController::class, 'show'])->defaults('page', $sitePage)->name("site.{$sitePage}");
}

Route::get('/ask/site', [AskController::class, 'site'])->middleware('throttle:60,1')->name('ask.site');
Route::post('/ask/miss', [AskController::class, 'miss'])->middleware('throttle:20,1');
Route::post('/ask/help', [AskController::class, 'help'])->middleware('throttle:ask-help');
Route::post('/ask/call', [AskController::class, 'call'])->middleware('throttle:join');
Route::get('/a/{code}', [AgentController::class, 'link'])->where('code', '[A-Za-z0-9]{4,12}')->middleware('throttle:120,1')->name('agent.link');
Route::get('/news', [PublicSiteController::class, 'news'])->name('site.news');
Route::get('/news/{slug}', [PublicSiteController::class, 'piece'])->where('slug', '[a-z0-9-]{1,110}')->name('site.news.piece');
Route::get('/website/picture/{picture}', [PublicSiteController::class, 'picture'])->whereUuid('picture')->withoutMiddleware('web')->middleware('throttle:300,1');
// A service outside asks this each minute, and calls a person when the answer is no.
// The hosting asks both sites, and sends people to the one that says yes.
Route::get('/writes', WritesController::class)->withoutMiddleware('web')->middleware('throttle:120,1')->name('writes');
Route::get('/pulse', PulseController::class)->withoutMiddleware('web')->middleware('throttle:120,1')->name('pulse');

// Everybody can read these. The stores link to them.
Route::get('/privacy', [OpenPagesController::class, 'privacy'])->name('privacy');
Route::get('/support', [OpenPagesController::class, 'support'])->name('support');
Route::get('/get-the-app', [OpenPagesController::class, 'app'])->name('get-the-app');
Route::get('/delete-account', [OpenPagesController::class, 'delete'])->name('delete-account');

Route::get('/join', [JoinController::class, 'show'])->name('join');
Route::post('/join', [JoinController::class, 'store'])->middleware('throttle:join');

// No sign-in: whoever has the link may pay. 24 random letters, and a limit per address.
Route::middleware('throttle:60,1')->where(['word' => '[A-Za-z0-9]{24}'])->group(function (): void {
    Route::get('/pay/{word}', [PayController::class, 'show'])->name('pay');
    Route::post('/pay/{word}', [PayController::class, 'start']);
});

// No sign-in: a pharmacist types the code and the birth date. See App\Scripts\PharmacyDoor.
Route::middleware('throttle:pharmacy')->group(function (): void {
    Route::get('/over', [OverController::class, 'show'])->name('over');
    Route::get('/over/{code}', [OverController::class, 'enter'])->where('code', '[0-9a-f]{40}')->middleware('throttle:over')->name('over.enter');
    Route::post('/over/open', [OverController::class, 'open'])->middleware('throttle:over');
    Route::post('/over/take', [OverController::class, 'take'])->middleware('throttle:over');
    Route::get('/inspector', [InspectorController::class, 'show'])->name('inspector');
    Route::get('/inspector/lists/{subject}', [InspectorController::class, 'sheet'])->whereAlpha('subject');
    Route::get('/inspector/files/{dossier}', [InspectorController::class, 'file'])->whereUuid('dossier');
    Route::post('/inspector/findings/{defect}', [InspectorController::class, 'judge'])->whereUuid('defect');
    Route::get('/inspector/{token}', [InspectorController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('inspector.enter');
    foreach (['open', 'ask', 'find', 'close'] as $step) {
        Route::post("/inspector/{$step}", [InspectorController::class, $step]);
    }
    Route::get('/reviewer', [ReviewerController::class, 'show'])->name('reviewer');
    Route::get('/reviewer/{token}', [ReviewerController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('reviewer.enter');
    Route::post('/reviewer/points/{reviewpoint}', [ReviewerController::class, 'judge'])->whereUuid('reviewpoint');
    foreach (['open', 'free', 'found', 'finish', 'close'] as $step) {
        Route::post("/reviewer/{$step}", [ReviewerController::class, $step]);
    }
    Route::get('/reader', [ReaderController::class, 'show'])->name('reader');
    Route::get('/reader/{token}', [ReaderController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('reader.enter');
    foreach (['yes', 'no', 'word', 'close'] as $step) {
        // A doctor can read fifty short texts in one go.
        Route::post("/reader/{$step}", [ReaderController::class, $step])->withoutMiddleware('throttle:pharmacy')->middleware('throttle:120,1');
    }
    Route::post('/reader/open', [ReaderController::class, 'open']);
    Route::get('/scheme', [SchemeController::class, 'show'])->name('scheme');
    Route::get('/scheme/papers/{proof}', [SchemeController::class, 'paper'])->whereUuid('proof');
    Route::get('/scheme/letter', [SchemeController::class, 'letter']);
    Route::get('/scheme/{token}', [SchemeController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('scheme.enter');
    foreach (['open', 'ask', 'close'] as $step) {
        Route::post("/scheme/{$step}", [SchemeController::class, $step]);
    }
    Route::get('/advice', [AdviceController::class, 'show'])->name('advice');
    Route::get('/advice/{code}', [AdviceController::class, 'enter'])->where('code', '[0-9a-f]{40}')->name('advice.enter');
    Route::get('/advice/photos/{line}', [AdviceController::class, 'photo'])->whereUuid('line');
    foreach (['number', 'code', 'say', 'advise', 'decline', 'close'] as $step) {
        Route::post("/advice/{$step}", [AdviceController::class, $step]);
    }
    // The next doctor reads a report. See App\AfterHome\NextDoctor.
    Route::get('/next', [NextController::class, 'show'])->name('next');
    Route::get('/next/{token}', [NextController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('next.enter');
    foreach (['open', 'took', 'ask', 'close'] as $step) {
        Route::post("/next/{$step}", [NextController::class, $step]);
    }
    // Somebody of the family. See App\Wards\NewsDoor.
    Route::get('/family', [FamilyController::class, 'show'])->name('family');
    Route::get('/family/{token}', [FamilyController::class, 'enter'])->where('token', '[0-9a-f]{40}')->name('family.enter');
    foreach (['open', 'close'] as $step) {
        Route::post("/family/{$step}", [FamilyController::class, $step]);
    }
    Route::get('/rx', [PharmacyController::class, 'show'])->name('rx');
    Route::get('/rx/{code}', [PharmacyController::class, 'scan'])->where('code', '[A-Za-z0-9-]{10,14}')->name('rx.scan');
    Route::post('/rx/open', [PharmacyController::class, 'open']);
    Route::post('/rx/give', [PharmacyController::class, 'give']);
    Route::post('/rx/ask', [PharmacyController::class, 'ask']);
    Route::post('/rx/close', [PharmacyController::class, 'close']);
    // An outside laboratory types the code of a bag. See App\Lab\LabDoor.
    Route::get('/lab', [LabDoorController::class, 'show'])->name('lab');
    Route::get('/lab/{code}', [LabDoorController::class, 'scan'])->where('code', '[A-Za-z0-9-]{10,14}')->name('lab.scan');
    Route::post('/lab/open', [LabDoorController::class, 'open']);
    Route::post('/lab/answer', [LabDoorController::class, 'answer']);
    Route::post('/lab/all', [LabDoorController::class, 'all']);
    Route::post('/lab/close', [LabDoorController::class, 'close']);
    Route::post('/lab/warm', [LabDoorController::class, 'warm']);
    // A courier types the code of the outside. See App\Collecting\CarryDoor.
    Route::get('/carry', [CarryController::class, 'show'])->name('carry');
    Route::get('/carry/{code}', [CarryController::class, 'scan'])->where('code', '[A-Za-z0-9-]{10,14}')->name('carry.scan');

    foreach (['open', 'take', 'give', 'close'] as $step) {
        Route::post("/carry/{$step}", [CarryController::class, $step]);
    }

    // Whoever brings medicine to a home. See App\Repeats\DropDoor.
    Route::get('/drop', [DropController::class, 'show'])->name('drop');
    Route::get('/drop/{code}', [DropController::class, 'scan'])->where('code', '[A-Za-z0-9-]{10,14}')->name('drop.scan');

    foreach (['open', 'hand', 'miss', 'close'] as $step) {
        Route::post("/drop/{$step}", [DropController::class, $step]);
    }

    foreach (['ready', 'send', 'hand', 'back', 'receiver'] as $step) {
        Route::post("/rx/{$step}", [PharmacyController::class, $step]);
    }
});

// A logo is public. Its address changes with the picture, so it is kept for a year and needs no session.
Route::get('/looks/{centre}/{mark}.png', LogoController::class)->whereUuid('centre')->where('mark', '[a-f0-9]{16}')->withoutMiddleware('web')->middleware('throttle:600,1');

// Photos of products are public. The address never changes and cannot be guessed.
Route::get('/shop/photos/{photo}.jpg', ShopPhotoController::class)->whereUuid('photo')->withoutMiddleware('web')->middleware('throttle:1200,1');

// The desk without internet. The page is the same for everybody and holds no data, so it needs no session.
Route::withoutMiddleware('web')->middleware('throttle:600,1')->group(function (): void {
    Route::get('/desk', [DeskPageController::class, 'page']);
    Route::get('/desk-helper.js', [DeskPageController::class, 'helper']);
});

// Our own texts in another language. Nothing about a person, so the browser may keep them.
Route::get('/words/{lang}', [LanguageController::class, 'texts'])->whereAlpha('lang')->withoutMiddleware('web')->middleware('throttle:600,1');
Route::put('/language', [LanguageController::class, 'choose'])->middleware('throttle:30,1');

// The television in the waiting room. Nobody is signed in: it is known by its own cookie.
Route::get('/screen', [ScreenController::class, 'show'])->middleware('throttle:60,1');
Route::get('/screen/state', [ScreenController::class, 'state'])->middleware('throttle:240,1');

Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [SignInController::class, 'show'])->name('sign-in');
    Route::post('/sign-in', [SignInController::class, 'send'])->middleware('throttle:sign-in');
    Route::post('/sign-in/code', [SignInController::class, 'check'])->middleware('throttle:sign-in');
    Route::post('/sign-in/password', [SignInController::class, 'password'])->middleware('throttle:sign-in');
    Route::post('/sign-in/app', [SignInController::class, 'app'])->middleware('throttle:sign-in');
    Route::post('/sign-in/send-code', [SignInController::class, 'code'])->middleware('throttle:sign-in');
    Route::post('/sign-in/key/options', [SignInController::class, 'keyOptions'])->middleware('throttle:sign-in');
    Route::post('/sign-in/key', [SignInController::class, 'key'])->middleware('throttle:sign-in');
    Route::post('/sign-in/other-number', [SignInController::class, 'otherNumber'])->middleware('throttle:60,1');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/sign-out', [SignInController::class, 'signOut']);
    Route::get('/start', [StartController::class, 'show'])->name('start');
    Route::get('/my-sign-in', [MySignInController::class, 'show'])->name('my-sign-in');
    Route::middleware('throttle:sign-in')->prefix('/my-sign-in')->group(function (): void {
        Route::post('/sure', [MySignInController::class, 'sure']);
        Route::put('/password', [MySignInController::class, 'password']);
        Route::post('/keys/options', [MySignInController::class, 'keyOptions']);
        Route::post('/keys', [MySignInController::class, 'addKey']);
        Route::delete('/keys/{key}', [MySignInController::class, 'removeKey'])->whereUuid('key');
        Route::delete('/devices/{device}', [MySignInController::class, 'forgetDevice'])->whereUuid('device');
    });
    Route::get('/email', [EmailController::class, 'show'])->name('email');
    Route::post('/email', [EmailController::class, 'ask'])->middleware('throttle:sign-in');
    Route::post('/email/code', [EmailController::class, 'confirm'])->middleware('throttle:sign-in');
    Route::post('/email/other', [EmailController::class, 'other']);
    Route::delete('/email', [EmailController::class, 'remove']);
    Route::get('/me/door', [DoorController::class, 'show'])->name('me.door');
    Route::post('/me/door', [DoorController::class, 'open'])->middleware('throttle:sign-in');
    Route::post('/me/door/code', [DoorController::class, 'code'])->middleware('throttle:connect');
    Route::post('/me/door/new-owner', [DoorController::class, 'claim'])->middleware('throttle:sign-in');
    Route::post('/me/door/start', [DoorController::class, 'fresh'])->middleware('throttle:sign-in');

    Route::middleware(KnowThePerson::class)->group(function (): void {
        Route::get('/me', [PeopleController::class, 'index'])->name('me');
        Route::post('/me/people', [PeopleController::class, 'store']);
        Route::put('/me/people/{person}', [PeopleController::class, 'update'])->whereUuid('person');
        Route::get('/me/visits', [VisitsController::class, 'index'])->name('me.visits');
        Route::get('/me/book', [VisitsController::class, 'places'])->name('me.places');
        Route::get('/me/book/{centre}', [VisitsController::class, 'create'])->whereUuid('centre');
        Route::post('/me/book/{centre}', [VisitsController::class, 'store'])->whereUuid('centre')->middleware('throttle:own-visits');
        Route::post('/me/connect', [VisitsController::class, 'connect'])->middleware('throttle:connect');
        Route::whereUuid(['link', 'id'])->prefix('/me/visits/{link}/{id}')->group(function (): void {
            Route::get('/', [VisitsController::class, 'show'])->name('me.visit');
            Route::get('/move', [VisitsController::class, 'edit']);
            Route::put('/', [VisitsController::class, 'update'])->middleware('throttle:own-visits');
            Route::post('/cancel', [VisitsController::class, 'cancel']);
            Route::put('/form', [VisitsController::class, 'fill']);
            Route::post('/arrive', [VisitsController::class, 'arrive'])->middleware('throttle:connect');
            Route::get('/online', [PatientRoomPages::class, 'show'])->middleware(CallPage::class)->name('me.online');
            Route::whereUuid('line')->prefix('/online')->middleware('throttle:room')->group(function (): void {
                Route::get('/now', [PatientRoomPages::class, 'now']);
                Route::post('/agree', [PatientRoomPages::class, 'agree']);
                Route::post('/lines', [PatientRoomPages::class, 'say']);
                Route::get('/lines/{line}', [PatientRoomPages::class, 'picture']);
                Route::post('/interpreter', [PatientRoomPages::class, 'interpreter']);
                Route::post('/interpreter/end', [PatientRoomPages::class, 'endInterpreter']);
                Route::post('/ticket', [PatientRoomPages::class, 'ticket']);
                Route::post('/dropped', [PatientRoomPages::class, 'dropped']);
                Route::post('/notes', [PatientRoomPages::class, 'notes'])->withoutMiddleware('throttle:room')->middleware('throttle:call-notes');
                Route::post('/door', [PatientRoomPages::class, 'door']);
            });
        });
        Route::get('/me/leave', [LeaveController::class, 'show'])->name('me.leave');
        Route::post('/me/leave', [LeaveController::class, 'store'])->middleware('throttle:connect');
        Route::delete('/me/leave', [LeaveController::class, 'stay']);
        Route::get('/me/privacy', [PrivacyController::class, 'index'])->name('me.privacy');
        Route::post('/me/privacy/answers', [PrivacyController::class, 'answer']);
        Route::get('/me/privacy/my-data.{kind}', [PrivacyController::class, 'download'])->whereIn('kind', ['html', 'json']);
        Route::delete('/me/privacy/phones/{phone}', [PrivacyController::class, 'endPhone'])->whereNumber('phone');
        Route::post('/me/privacy/sign-out-everywhere', [PrivacyController::class, 'endAll']);
        Route::whereUuid(['link', 'coming', 'sheet'])->prefix('/me/stay')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [StayController::class, 'index'])->name('me.stay');
            Route::get('/all', [MyHospitalController::class, 'index'])->name('me.hospital');
            Route::get('/family', [FamilyNewsController::class, 'index'])->name('me.family');
            Route::get('/medicines', [StayMedicinesController::class, 'index'])->name('me.staymedicines');
            Route::get('/day', [HospitalDayController::class, 'index'])->name('me.day');
            Route::get('/implants', [ImplantsController::class, 'index'])->name('me.implants');
            Route::get('/home', [GoingHomeController::class, 'index'])->name('me.gohome');
            Route::whereUuid('homepaper')->prefix('/{link}/home/{homepaper}')->group(function (): void {
                Route::post('/said', [GoingHomeController::class, 'said']);
                Route::post('/read', [GoingHomeController::class, 'read']);
                Route::post('/ask', [GoingHomeController::class, 'ask']);
                Route::post('/after', [GoingHomeController::class, 'after']);
                Route::post('/doctors/{nextdoor}/{answer}', [GoingHomeController::class, 'doctor'])->whereUuid('nextdoor')->whereIn('answer', ['yes', 'no', 'stop']);
            });
            Route::get('/operation', [OperationController::class, 'index'])->name('me.operation');
            Route::whereUuid('operation')->prefix('/{link}/operation/{operation}')->group(function (): void {
                Route::post('/answers', [OperationController::class, 'answers']);
                Route::post('/times', [OperationController::class, 'times']);
                Route::post('/read', [OperationController::class, 'read']);
                Route::post('/ask', [OperationController::class, 'ask']);
                Route::post('/no', [OperationController::class, 'no']);
                Route::post('/again', [OperationController::class, 'again']);
            });
            Route::whereUuid(['stay', 'patientneed', 'roundquestion'])->prefix('/{link}/day/{stay}')->group(function (): void {
                Route::post('/needs', [HospitalDayController::class, 'need']);
                Route::post('/needs/{patientneed}/back', [HospitalDayController::class, 'needBack']);
                Route::post('/questions', [HospitalDayController::class, 'ask']);
                Route::post('/questions/{roundquestion}/back', [HospitalDayController::class, 'unask']);
                Route::post('/meals', [HospitalDayController::class, 'choose']);
            });
            Route::post('/{link}/family', [FamilyNewsController::class, 'add']);
            Route::post('/{link}/family/{relative}', [FamilyNewsController::class, 'change'])->whereUuid('relative');
            Route::post('/{link}/family/{relative}/stop', [FamilyNewsController::class, 'stop'])->whereUuid('relative');
            Route::post('/{link}/family/{relative}/code', [FamilyNewsController::class, 'code'])->whereUuid('relative');
            Route::post('/{link}/{coming}/form', [StayController::class, 'fill']);
            Route::post('/{link}/{coming}/packed', [StayController::class, 'packed']);
            Route::post('/{link}/{coming}/papers/{sheet}', [StayController::class, 'answer']);
        });
        Route::whereUuid(['link', 'fitness'])->prefix('/me/work')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [WorkPapersController::class, 'index'])->name('me.work');
            Route::post('/{link}/{fitness}/yes', [WorkPapersController::class, 'yes']);
            Route::post('/{link}/{fitness}/stop', [WorkPapersController::class, 'stop']);
        });
        Route::whereUuid(['link', 'system'])->prefix('/me/systems')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [SystemsController::class, 'index'])->name('me.systems');
            Route::post('/{link}/{system}/yes', [SystemsController::class, 'yes']);
            Route::post('/{link}/{system}/stop', [SystemsController::class, 'stop']);
        });
        Route::get('/me/share', [PatientShare::class, 'index'])->name('me.share');
        Route::post('/me/share', [PatientShare::class, 'store'])->middleware('throttle:share');
        Route::post('/me/share/{share}/no', [PatientShare::class, 'no'])->whereUuid('share');
        Route::post('/me/share/{share}/stop', [PatientShare::class, 'stop'])->whereUuid('share');
        Route::get('/me/says', [SaysController::class, 'index'])->name('me.says');
        Route::post('/me/says', [SaysController::class, 'store'])->middleware('throttle:help');
        Route::post('/me/unclear', [LanguageController::class, 'unclear'])->middleware('throttle:20,60');
        Route::get('/me/help/ask', [AskController::class, 'me'])->middleware('throttle:60,1');
        Route::get('/me/help', [PatientHelp::class, 'index'])->name('me.help');
        Route::post('/me/help', [PatientHelp::class, 'store'])->middleware('throttle:help');
        Route::get('/me/help/{help}', [PatientHelp::class, 'show'])->whereUuid('help')->name('me.help.show');
        Route::post('/me/help/{help}', [PatientHelp::class, 'reply'])->whereUuid('help')->middleware('throttle:help');
        Route::post('/me/help/{help}/done', [PatientHelp::class, 'finish'])->whereUuid('help');
        Route::get('/me/care', [HomeCareController::class, 'care'])->name('me.care');
        Route::whereUuid('person')->prefix('/me/emergency')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [CardController::class, 'index'])->name('me.emergency');
            Route::put('/{person}', [CardController::class, 'store']);
            Route::post('/{person}/number', [CardController::class, 'number']);
            Route::delete('/{person}', [CardController::class, 'off']);
        });
        Route::whereUuid(['link', 'bill'])->prefix('/me/money')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [MoneyController::class, 'index'])->name('me.money');
            Route::get('/{link}/{bill}', [MoneyController::class, 'show'])->name('me.bill');
            Route::post('/{link}/{bill}/ask', [MoneyController::class, 'ask']);
            Route::post('/{link}/{bill}/pay', [MoneyController::class, 'pay']);
            Route::post('/{link}/{bill}/papers', [MoneyController::class, 'papers']);
            Route::post('/{link}/plans/{payplan}', [MoneyController::class, 'plan'])->whereUuid('payplan');
        });
        Route::get('/me/pictures/{link}/{image}', [ResultsController::class, 'picture'])->whereUuid(['link', 'image'])->middleware('throttle:treatment')->name('me.picture');
        Route::whereUuid(['link', 'work'])->prefix('/me/results')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [ResultsController::class, 'index'])->name('me.results');
            Route::get('/{link}/{work}', [ResultsController::class, 'show'])->name('me.result');
            Route::get('/{link}/{work}/voice', [ResultsController::class, 'voice']);
            Route::post('/{link}/{work}/ask', [ResultsController::class, 'ask']);
            Route::post('/{link}/{work}/clear', [ResultsController::class, 'clear']);
            Route::post('/{link}/{work}/stuck', [ResultsController::class, 'stuck']);
        });
        Route::whereUuid(['link', 'plan', 'pickup'])->prefix('/me/treatment')->middleware('throttle:treatment')->group(function (): void {
            Route::get('/', [TreatmentController::class, 'index'])->name('me.treatment');
            Route::post('/{link}/visits/{pickup}', [TreatmentController::class, 'wish']);
            Route::post('/{link}/plans/{plan}', [TreatmentController::class, 'answer']);
            Route::post('/{link}/therapy/{plan}', [TreatmentController::class, 'tick']);
        });
        Route::whereUuid('help')->prefix('/me/home')->middleware('throttle:60,1')->group(function (): void {
            Route::get('/', [HomeCareController::class, 'index'])->name('me.home');
            Route::post('/', [HomeCareController::class, 'store'])->middleware('throttle:home');
            Route::put('/{help}', [HomeCareController::class, 'update']);
            Route::post('/{help}/yes', [HomeCareController::class, 'yes']);
            Route::post('/{help}/no', [HomeCareController::class, 'no']);
            Route::post('/{help}/stop', [HomeCareController::class, 'stop']);
            Route::post('/{help}/ticks', [HomeCareController::class, 'tick']);
        });
        Route::get('/me/packages', [MyPackagesController::class, 'index'])->name('me.packages');
        Route::whereUuid(['link', 'offer', 'package'])->prefix('/me/packages/{link}')->middleware('throttle:30,1')->group(function (): void {
            Route::post('/buy/{offer}', [MyPackagesController::class, 'buy']);
            Route::post('/{package}/pay', [MyPackagesController::class, 'pay']);
            Route::post('/{package}/back', [MyPackagesController::class, 'back']);
        });
        Route::get('/me/scripts', [MyScriptsController::class, 'index'])->name('me.scripts');
        Route::whereUuid(['link', 'script'])->prefix('/me/scripts/{link}/{script}')->middleware('throttle:20,1')->group(function (): void {
            Route::post('/ask', [MyScriptsController::class, 'ask']);
            Route::post('/off', [MyScriptsController::class, 'off']);
            Route::post('/receiver', [MyScriptsController::class, 'receiver']);
        });
        Route::get('/me/passport', [PassportController::class, 'index'])->name('me.passport');
        Route::post('/me/passport/records', [PassportController::class, 'store']);
        Route::post('/me/passport/records/{record}/stop', [PassportController::class, 'stop'])->whereUuid('record');
        Route::delete('/me/passport/records/{record}', [PassportController::class, 'destroy'])->whereUuid('record');
        Route::post('/me/passport/papers', [PassportController::class, 'paper'])->middleware('throttle:papers');
        Route::get('/me/passport/papers/{paper}', [PassportController::class, 'picture'])->whereUuid('paper');
        Route::delete('/me/passport/papers/{paper}', [PassportController::class, 'removePaper'])->whereUuid('paper');
    });

    Route::get('/sell', [SellController::class, 'show'])->name('sell');
    Route::post('/sell', [SellController::class, 'store'])->middleware('throttle:join');

    Route::get('/ask/{side}', [AskController::class, 'written'])->whereIn('side', ['hq', 'partner', 'agent'])->middleware('throttle:60,1');
    // Sharing needs no second step. Money and the bank account do.
    Route::get('/agent/library', [AgentController::class, 'library'])->name('agent.library');
    Route::get('/agent', [AgentController::class, 'home'])->middleware(EnterAgent::class)->name('agent.home');
    Route::get('/agents/begin', [AgentController::class, 'begin'])->name('agent.begin');
    Route::post('/agents/begin', [AgentController::class, 'join'])->middleware('throttle:join');

    Route::get('/second-step', [SecondStepController::class, 'show'])->name('second-step');
    Route::post('/second-step', [SecondStepController::class, 'check'])->middleware('throttle:sign-in');
    Route::middleware('throttle:sign-in')->prefix('/second-step')->group(function (): void {
        Route::post('/set-up', [SecondStepController::class, 'confirm']);
        Route::post('/password', [SecondStepController::class, 'password']);
        Route::post('/choose', [SecondStepController::class, 'choose']);
        Route::post('/send-code', [SecondStepController::class, 'sendCode']);
        Route::post('/code', [SecondStepController::class, 'code']);
        Route::post('/key/options', [SignInController::class, 'keyOptions']);
        Route::post('/key', [SecondStepController::class, 'key']);
    });

    Route::middleware(RequireSecondStep::class)->group(function (): void {
        Route::post('/start/begin/{number}', [StartController::class, 'begin'])->whereNumber('number')->middleware('throttle:10,1');
        Route::post('/start/round', [StartController::class, 'round'])->middleware('throttle:60,60');
        Route::post('/start/centres/{centre}', [StartController::class, 'choose'])->whereUuid('centre');

        // Outside the centre on purpose: one request works for one centre only.
        Route::post('/practice/enter', [PracticeDoorController::class, 'enter'])->middleware('throttle:20,1');
        Route::post('/practice/fresh', [PracticeDoorController::class, 'fresh'])->middleware('throttle:10,1');
        Route::post('/practice/leave', [PracticeDoorController::class, 'leave']);

        // Outside the centre on purpose: see SharedPassportController.
        Route::get('/centre/patients/{patient}/passport', [SharedPassportController::class, 'show'])->middleware(ClosedInPractice::class)->whereUuid('patient')->name('shared.passport');
        Route::get('/centre/patients/{patient}/story', [SharedPassportController::class, 'story'])->whereUuid('patient')->name('story');
        Route::get('/centre/patients/{patient}/passport/papers/{paper}', [SharedPassportController::class, 'paper'])->middleware(ClosedInPractice::class)->whereUuid(['patient', 'paper']);

        Route::middleware([ClosedInPractice::class, CountForUpdates::class, EnterCentre::class, OnlySetUp::class, OwnWard::class])->prefix('centre')->name('centre.')->group(function (): void {
            Route::get('/', HomeController::class)->name('home');
            Route::get('/activity', ActivityController::class)->name('activity');
            Route::get('/help/ask', [AskController::class, 'centre'])->middleware('throttle:60,1');
            Route::get('/help', [CentreHelp::class, 'index'])->name('help');
            Route::post('/help', [CentreHelp::class, 'store'])->middleware('throttle:help');
            Route::get('/help/films', [CentreHelp::class, 'films'])->name('help.films');
            Route::prefix('/help/learn')->group(function (): void {
                Route::get('/', [TeachController::class, 'index'])->name('learn');

                foreach (['step' => 'learn', 'vote' => 'vote', 'missed' => 'missed', 'champion' => 'ask', 'champion/answer' => 'answer', 'champion/stop' => 'stop'] as $path => $what) {
                    Route::post("/{$path}", [TeachController::class, $what])->middleware('throttle:60,1');
                }
            });
            Route::post('/help/day', [FirstWeeksController::class, 'day'])->middleware('throttle:help');
            Route::post('/help/training/{training}', [FirstWeeksController::class, 'rate'])->whereUuid('training')->middleware('throttle:help');
            Route::get('/help/{help}', [CentreHelp::class, 'show'])->whereUuid('help')->name('help.show');
            Route::post('/help/{help}', [CentreHelp::class, 'reply'])->whereUuid('help')->middleware('throttle:help');
            Route::post('/help/{help}/done', [CentreHelp::class, 'finish'])->whereUuid('help');
            Route::post('/help/looks/{look}/answer', [CentreHelp::class, 'answerLook'])->whereUuid('look');
            Route::post('/help/looks/{look}/stop', [CentreHelp::class, 'stopLook'])->whereUuid('look');
            Route::whereUuid(['list', 'task', 'lesson', 'incident'])->prefix('/quality')->group(function (): void {
                Route::get('/', [QualityController::class, 'index'])->name('quality');
                Route::get('/lists/new', [QualityController::class, 'newList']);
                Route::post('/lists', [QualityController::class, 'saveList']);
                Route::get('/lists/{list}', [QualityController::class, 'list'])->name('quality.list');
                Route::get('/lists/{list}/change', [QualityController::class, 'editList']);
                Route::put('/lists/{list}', [QualityController::class, 'saveList']);
                Route::post('/lists/{list}/rounds', [QualityController::class, 'round']);
                Route::post('/tasks', [QualityController::class, 'task']);
                Route::post('/tasks/{task}/done', [QualityController::class, 'taskDone']);
                Route::post('/tasks/{task}/helped', [QualityController::class, 'helped']);
                Route::post('/tasks/{task}/judge', [ChecksController::class, 'judge']);
                Route::post('/lessons', [QualityController::class, 'tell']);
                Route::post('/lessons/{lesson}/read', [QualityController::class, 'read']);
                Route::delete('/lessons/{lesson}', [QualityController::class, 'untell']);
                Route::post('/incidents/{incident}/why', [QualityController::class, 'why']);
            });
            Route::whereUuid(['mark', 'policy', 'edition', 'risk'])->prefix('/checks')->group(function (): void {
                Route::get('/photos/{mark}', [ChecksController::class, 'photo']);
                Route::post('/photos/{mark}/away', [ChecksController::class, 'away']);
                Route::get('/policies', [ChecksController::class, 'policies'])->name('policies');
                Route::post('/policies', [ChecksController::class, 'savePolicy'])->middleware('throttle:60,1');
                Route::post('/policies/ask', [ChecksController::class, 'nudge'])->middleware('throttle:10,1');
                Route::get('/policies/{policy}', [ChecksController::class, 'policy'])->name('policy');
                Route::post('/policies/{policy}/stop', [ChecksController::class, 'stopPolicy']);
                Route::get('/versions/{edition}/file', [ChecksController::class, 'pdf']);
                Route::post('/versions/{edition}/approve', [ChecksController::class, 'approve']);
                Route::post('/versions/{edition}/read', [ChecksController::class, 'read']);
                Route::get('/risks', [ChecksController::class, 'risks'])->name('risks');
                Route::post('/risks', [ChecksController::class, 'addRisk']);
                Route::post('/risks/words', [ChecksController::class, 'scale']);
                Route::post('/risks/{risk}', [ChecksController::class, 'lookRisk']);
                Route::get('/folder', [ChecksController::class, 'folder'])->name('folder');
            });
            Route::whereUuid(['kind', 'infection', 'alarm'])->prefix('/infections')->group(function (): void {
                Route::get('/', [QualityController::class, 'infections'])->name('infections');
                Route::post('/', [QualityController::class, 'add'])->middleware('throttle:30,1');
                Route::post('/kinds', [QualityController::class, 'kind']);
                Route::put('/kinds/{kind}', [QualityController::class, 'kind']);
                Route::post('/alarms/{alarm}', [QualityController::class, 'closeAlarm']);
                Route::post('/{infection}/reported', [QualityController::class, 'reported']);
                Route::post('/{infection}/end', [QualityController::class, 'end']);
            });
            Route::get('/safety', [CentreSafety::class, 'index'])->name('safety');
            Route::whereUuid(['inspection', 'dossier', 'wish', 'defect'])->prefix('/inspections')->group(function (): void {
                Route::get('/', [InspectionsController::class, 'index'])->name('inspections');
                Route::get('/new', [InspectionsController::class, 'create']);
                Route::post('/', [InspectionsController::class, 'store']);
                Route::get('/files/{dossier}', [InspectionsController::class, 'file']);
                foreach (['release' => 'release', 'refuse' => 'refuse', 'away' => 'takeAway'] as $what => $does) {
                    Route::post("/files/{dossier}/{$what}", [InspectionsController::class, $does]);
                }
                Route::post('/asks/{wish}', [InspectionsController::class, 'answer']);
                foreach (['hand' => 'hand', 'done' => 'repaired', 'judge' => 'judge'] as $what => $does) {
                    Route::post("/findings/{defect}/{$what}", [InspectionsController::class, $does]);
                }
                Route::get('/{inspection}', [InspectionsController::class, 'show'])->name('inspection');
                Route::get('/{inspection}/answer', [InspectionsController::class, 'answerPaper']);
                Route::get('/{inspection}/lists/{subject}', [InspectionsController::class, 'sheet'])->whereAlpha('subject');
                foreach (['door' => 'door', 'stop' => 'stop', 'change' => 'change', 'report' => 'report', 'answered' => 'answered', 'close' => 'close', 'files' => 'want', 'findings' => 'find'] as $what => $does) {
                    Route::post("/{inspection}/{$what}", [InspectionsController::class, $does]);
                }
            });
            Route::get('/safety/report', [CentreSafety::class, 'create'])->name('report');
            Route::post('/safety/report', [CentreSafety::class, 'store'])->middleware('throttle:30,1');
            Route::post('/safety/papers', [CentreSafety::class, 'paper']);
            Route::delete('/safety/papers/{paper}', [CentreSafety::class, 'removePaper'])->whereUuid('paper');
            Route::post('/safety/looks/{flag}', [CentreSafety::class, 'look'])->whereUuid('flag');
            Route::get('/safety/notices/{notice}', [CentreSafety::class, 'notice'])->whereUuid('notice')->name('notice');
            Route::post('/safety/notices/{notice}', [CentreSafety::class, 'answered'])->whereUuid('notice');
            Route::whereUuid(['incident', 'step'])->prefix('/safety/incidents/{incident}')->group(function (): void {
                Route::get('/', [CentreSafety::class, 'show'])->name('incident');
                Route::post('/steps', [CentreSafety::class, 'addStep']);
                Route::post('/steps/{step}', [CentreSafety::class, 'step']);
                Route::post('/words', [CentreSafety::class, 'write']);
                Route::post('/level', [CentreSafety::class, 'level']);
                Route::post('/close', [CentreSafety::class, 'close']);
                Route::post('/again', [CentreSafety::class, 'again']);
            });
            Route::get('/store', [CentreStore::class, 'index'])->name('store');
            Route::get('/store/{product}', [CentreStore::class, 'show'])->whereUuid('product');
            Route::get('/store/compare', [CentreStore::class, 'compare']);
            Route::get('/store/needs/{need}', [CentreStore::class, 'need'])->whereAlpha('need');
            Route::get('/store/basket', [BuyingController::class, 'basket'])->name('basket');
            Route::put('/store/basket', [BuyingController::class, 'put']);
            Route::post('/store/basket', [BuyingController::class, 'ask'])->middleware('throttle:30,1');
            Route::put('/store/limit', [BuyingController::class, 'limit']);
            Route::whereUuid('buy')->prefix('/store/requests/{buy}')->group(function (): void {
                Route::get('/', [BuyingController::class, 'show'])->name('buy');
                Route::post('/yes', [BuyingController::class, 'yes']);
                Route::post('/no', [BuyingController::class, 'no']);
                Route::post('/withdraw', [BuyingController::class, 'withdraw']);
            });
            Route::get('/store/orders', [CentreOrders::class, 'index'])->name('orders');
            Route::whereUuid(['order', 'return', 'offer'])->prefix('/store/orders/{order}')->group(function (): void {
                Route::post('/not-here', [CentreOrders::class, 'notHere']);
                Route::get('/back/{return}/photo', [CentreOrders::class, 'goodsPhoto']);
                Route::get('/proof', [CentreOrders::class, 'proof']);
                Route::get('/machines/{job}', [CentreOrders::class, 'certificate'])->whereUuid('job');
                Route::get('/machines/{job}/photo', [CentreOrders::class, 'machinePhoto'])->whereUuid('job');
                Route::post('/machines/{job}/sign', [CentreOrders::class, 'sign'])->whereUuid('job');
                Route::get('/', [CentreOrders::class, 'show'])->name('order');
                Route::post('/cancel', [CentreOrders::class, 'cancel']);
                Route::post('/paid', [CentreOrders::class, 'paid']);
                Route::post('/received', [CentreOrders::class, 'received']);
                Route::post('/offers/{offer}/yes', [CentreOrders::class, 'takeOffer']);
                Route::post('/offers/{offer}/no', [CentreOrders::class, 'refuseOffer']);
                Route::post('/back', [CentreOrders::class, 'back']);
                Route::post('/back/{return}/{step}', [CentreOrders::class, 'returnStep'])->whereIn('step', ['solved', 'keep', 'hq']);
            });
            Route::get('/patients', [PatientsController::class, 'index'])->name('patients');
            Route::post('/patients', [PatientsController::class, 'store']);
            Route::post('/patients/find', [PatientsController::class, 'find']);
            Route::get('/patients/{patient}', [PatientsController::class, 'show'])->whereUuid('patient')->name('patient');
            Route::put('/patients/{patient}', [PatientsController::class, 'update'])->whereUuid('patient');
            Route::post('/patients/{patient}/died', [DeathController::class, 'tell'])->whereUuid('patient');
            Route::post('/patients/{patient}/died/mistake', [DeathController::class, 'mistake'])->whereUuid('patient');
            Route::get('/diary', [DiaryController::class, 'index'])->name('diary');
            Route::get('/diary/online', [OnlineBookingController::class, 'index'])->name('booking');
            Route::put('/diary/online', [OnlineBookingController::class, 'update']);
            Route::post('/patients/{patient}/check', [OnlineBookingController::class, 'check'])->whereUuid('patient');
            Route::post('/patients/{patient}/code', [OnlineBookingController::class, 'code'])->whereUuid('patient')->middleware('throttle:30,1');
            Route::delete('/patients/{patient}/app', [OnlineBookingController::class, 'endApp'])->whereUuid('patient');
            Route::get('/hours', [HoursController::class, 'index'])->name('hours');
            Route::put('/hours', [HoursController::class, 'save']);
            Route::post('/hours/now', [HoursController::class, 'now'])->middleware('throttle:30,1');
            Route::put('/hours/ways/{service}', [HoursController::class, 'ways'])->whereUuid('service');
            Route::get('/visit-packages', [VisitPackagesController::class, 'index'])->name('packages');
            Route::post('/visit-packages', [VisitPackagesController::class, 'store']);
            Route::post('/visit-packages/offers/{offer}/turn', [VisitPackagesController::class, 'turn'])->whereUuid('offer');
            Route::post('/visit-packages/{package}/end', [VisitPackagesController::class, 'end'])->whereUuid('package');
            Route::post('/patients/{patient}/packages', [VisitPackagesController::class, 'sell'])->whereUuid('patient');
            Route::post('/visits/{visit}/package', [VisitPackagesController::class, 'take'])->whereUuid('visit');
            Route::post('/visits/{visit}/package/undo', [VisitPackagesController::class, 'undo'])->whereUuid('visit');
            Route::get('/diary/paper', [DiaryController::class, 'paper'])->name('diary.paper');
            Route::get('/diary/plan', [DiaryController::class, 'plan'])->name('diary.plan');
            Route::put('/diary/plan/{member}', [DiaryController::class, 'hours'])->whereUuid('member');
            Route::post('/diary/plan/{member}/away', [DiaryController::class, 'away'])->whereUuid('member');
            Route::delete('/diary/away/{away}', [DiaryController::class, 'back'])->whereUuid('away');
            Route::post('/diary/rooms', [DiaryController::class, 'room']);
            Route::delete('/diary/rooms/{room}', [DiaryController::class, 'closeRoom'])->whereUuid('room');
            Route::get('/diary/waiting', [DiaryController::class, 'waiting'])->name('waiting');
            Route::delete('/diary/waiting/{waiting}', [DiaryController::class, 'leaveWaiting'])->whereUuid('waiting');
            Route::get('/patients/{patient}/visit', [DiaryController::class, 'create'])->whereUuid('patient');
            Route::post('/patients/{patient}/visit', [DiaryController::class, 'store'])->whereUuid('patient');
            Route::post('/patients/{patient}/wait', [DiaryController::class, 'wait'])->whereUuid('patient');
            Route::get('/visits/{visit}', [DiaryController::class, 'show'])->whereUuid('visit')->name('visit');
            Route::get('/visits/{visit}/move', [DiaryController::class, 'edit'])->whereUuid('visit');
            Route::put('/visits/{visit}', [DiaryController::class, 'update'])->whereUuid('visit');
            Route::post('/visits/{visit}/step', [DiaryController::class, 'step'])->whereUuid('visit');
            Route::post('/visits/{visit}/cancel', [DiaryController::class, 'cancel'])->whereUuid('visit');
            Route::whereUuid(['visit', 'mark'])->where(['step' => '[a-z0-9-]{1,40}'])->prefix('/visits/{visit}/steps')->group(function (): void {
                Route::get('/', [WaysController::class, 'visit'])->name('visit.steps');
                Route::post('/move', [WaysController::class, 'move']);
                Route::get('/photos/{mark}', [WaysController::class, 'photo']);
                Route::post('/{step}/done', [WaysController::class, 'finish']);
                Route::post('/{step}/skip', [WaysController::class, 'skip']);
                Route::post('/{step}/back', [WaysController::class, 'back']);
            });
            Route::whereUuid(['plan', 'step', 'patient'])->prefix('/programmes')->group(function (): void {
                Route::get('/', [ProgrammesController::class, 'index'])->name('programmes');
                Route::get('/new/{patient}', [ProgrammesController::class, 'create'])->name('plan.new');
                Route::post('/new/{patient}', [ProgrammesController::class, 'store']);
                Route::get('/{plan}', [ProgrammesController::class, 'show'])->name('plan');

                foreach (['booklet', 'recount', 'call', 'phone', 'stop'] as $what) {
                    Route::post("/{plan}/{$what}", [ProgrammesController::class, $what]);
                }

                foreach (['done' => 'finish', 'back' => 'back', 'skip' => 'skip', 'move' => 'move'] as $path => $what) {
                    Route::post("/{plan}/steps/{step}/{$path}", [ProgrammesController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'plan', 'item', 'mark'])->prefix('/teeth')->group(function (): void {
                Route::get('/', [TeethController::class, 'index'])->name('teeth');
                Route::get('/patients/{patient}', [TeethController::class, 'show'])->name('teeth.file');
                Route::post('/patients/{patient}/marks', [TeethController::class, 'mark']);
                Route::post('/patients/{patient}/marks/{mark}/back', [TeethController::class, 'takeBack']);
                Route::post('/patients/{patient}/plans', [TeethController::class, 'plan']);
                Route::get('/plans/{plan}/paper', [TeethController::class, 'paper']);

                foreach (['offer', 'withdraw', 'answer', 'end'] as $what) {
                    Route::post("/plans/{plan}/{$what}", [TeethController::class, $what]);
                }

                foreach (['done' => 'finish', 'back' => 'back', 'drop' => 'drop'] as $path => $what) {
                    Route::post("/plans/{plan}/items/{item}/{$path}", [TeethController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'script', 'order'])->prefix('/eyes')->group(function (): void {
                Route::get('/', [EyesController::class, 'index'])->name('eyes');
                Route::post('/registration', [EyesController::class, 'register']);
                Route::get('/patients/{patient}', [EyesController::class, 'show'])->name('eyes.file');
                Route::post('/patients/{patient}/tests', [EyesController::class, 'test']);
                Route::post('/patients/{patient}/scripts', [EyesController::class, 'sign']);
                Route::get('/scripts/{script}', [EyesController::class, 'paper'])->name('eyes.paper');
                Route::post('/scripts/{script}/stop', [EyesController::class, 'stop']);
                Route::post('/scripts/{script}/orders', [EyesController::class, 'order']);
                Route::post('/orders/{order}', [EyesController::class, 'move']);
            });
            Route::whereUuid(['employer', 'contact', 'hand', 'group', 'seat', 'fitness', 'account'])->prefix('/employers')->group(function (): void {
                Route::get('/', [EmployersController::class, 'index'])->name('employers');
                Route::post('/', [EmployersController::class, 'store']);
                Route::get('/days/{group}', [EmployersController::class, 'day'])->name('employers.day');
                Route::post('/days/{group}/people', [EmployersController::class, 'give'])->middleware('throttle:30,1');
                Route::post('/days/{group}/close', [EmployersController::class, 'closeDay']);
                Route::post('/seats/{seat}', [EmployersController::class, 'mark']);
                Route::get('/people/{hand}', [EmployersController::class, 'worker'])->name('employers.worker');
                Route::post('/people/{hand}/file', [EmployersController::class, 'file'])->middleware('throttle:30,1');
                Route::post('/people/{hand}/paper', [EmployersController::class, 'sign']);
                Route::get('/papers/{fitness}', [EmployersController::class, 'paper'])->name('employers.paper');
                Route::post('/papers/{fitness}/yes', [EmployersController::class, 'yes']);
                Route::post('/papers/{fitness}/no', [EmployersController::class, 'no']);
                Route::post('/contacts/{contact}/stop', [EmployersController::class, 'stopPerson']);
                Route::get('/invoices/{account}', [EmployersController::class, 'invoice'])->name('employers.invoice');
                Route::post('/invoices/{account}/paid', [EmployersController::class, 'paid']);
                Route::post('/invoices/{account}/credit', [EmployersController::class, 'credit']);
                Route::get('/{employer}', [EmployersController::class, 'show'])->name('employers.one');
                Route::put('/{employer}', [EmployersController::class, 'update']);
                Route::post('/{employer}/stop', [EmployersController::class, 'stop']);
                Route::post('/{employer}/contacts', [EmployersController::class, 'invite'])->middleware('throttle:20,1');
                Route::post('/{employer}/people', [EmployersController::class, 'workers']);
                Route::post('/{employer}/days', [EmployersController::class, 'openDay']);
                Route::post('/{employer}/invoices', [EmployersController::class, 'makeInvoice']);
            });
            Route::whereUuid(['system', 'patient'])->prefix('/exchange')->group(function (): void {
                Route::get('/', [ExchangeController::class, 'index'])->name('exchange');
                Route::post('/', [ExchangeController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/example', [ExchangeController::class, 'example'])->name('exchange.example');
                Route::get('/patients/{patient}', [ExchangeController::class, 'patient'])->name('exchange.patient');
                Route::post('/patients/{patient}/{system}/yes', [ExchangeController::class, 'yes']);
                Route::post('/patients/{patient}/{system}/no', [ExchangeController::class, 'no']);
                Route::get('/{system}', [ExchangeController::class, 'show'])->name('exchange.system');
                Route::post('/{system}/key', [ExchangeController::class, 'key'])->middleware('throttle:20,1');
                Route::post('/{system}/stop', [ExchangeController::class, 'stop']);
            });
            Route::whereUuid(['claim', 'patient', 'service', 'codes', 'example', 'ask', 'proof', 'appeal', 'opening', 'asking', 'check'])->prefix('/claims')->group(function (): void {
                Route::get('/', [ClaimsController::class, 'index'])->name('claims');
                Route::get('/codes', [ClaimsController::class, 'codes'])->middleware('throttle:240,1');
                Route::post('/older', [ClaimsController::class, 'bringIn']);
                Route::get('/setup', [ClaimsController::class, 'setup'])->name('claims.setup');
                Route::put('/setup/numbers', [ClaimsController::class, 'numbers']);
                Route::put('/setup/services/{service}', [ClaimsController::class, 'service']);
                Route::post('/setup/lists', [ClaimsController::class, 'load'])->middleware('throttle:20,1');
                Route::post('/setup/lists/{codes}', [ClaimsController::class, 'use']);
                Route::get('/learning', [ClaimsController::class, 'learning'])->name('claims.learning');
                Route::post('/learning/examples', [ClaimsController::class, 'teach']);
                Route::post('/learning/examples/{example}/stop', [ClaimsController::class, 'stopExample']);
                Route::get('/{claim}/hints', [ClaimsController::class, 'hints'])->middleware('throttle:120,1');
                Route::get('/answers', [AnswersController::class, 'index'])->name('claims.answers');
                Route::post('/answers/look', [AnswersController::class, 'look'])->middleware('throttle:20,1');
                Route::post('/send', [AnswersController::class, 'send'])->middleware('throttle:20,1');
                Route::post('/{claim}/answer', [AnswersController::class, 'store']);
                Route::post('/{claim}/answer/book', [AnswersController::class, 'book']);
                Route::post('/{claim}/answer/more', [AnswersController::class, 'more']);
                Route::get('/proof', [ProofController::class, 'index'])->name('claims.proof');
                Route::get('/{claim}/proof', [ProofController::class, 'show'])->name('claim.proof');
                Route::post('/{claim}/proof', [ProofController::class, 'ask']);
                Route::post('/{claim}/appeal', [ProofController::class, 'write']);
                Route::post('/{claim}/opening', [ProofController::class, 'open'])->middleware('throttle:20,1');
                Route::post('/asks/{ask}/drop', [ProofController::class, 'drop']);
                Route::post('/asks/{ask}/agree', [ProofController::class, 'agree']);
                Route::post('/asks/{ask}/give', [ProofController::class, 'give']);
                Route::get('/papers/{proof}', [ProofController::class, 'paper']);
                Route::post('/papers/{proof}/release', [ProofController::class, 'release']);
                Route::post('/papers/{proof}/refuse', [ProofController::class, 'refuse']);
                Route::get('/appeals/{appeal}', [ProofController::class, 'letter'])->name('claims.letter');
                foreach (['sign', 'sent', 'result', 'away'] as $what) {
                    Route::post("/appeals/{appeal}/{$what}", [ProofController::class, $what]);
                }
                Route::post('/openings/{opening}/stop', [ProofController::class, 'stop']);
                Route::post('/askings/{asking}', [ProofController::class, 'answer']);
                Route::get('/better', [OwnChecksController::class, 'index'])->name('claims.better');
                Route::post('/better', [OwnChecksController::class, 'store'])->middleware('throttle:60,1');
                Route::post('/better/{check}/on', [OwnChecksController::class, 'on']);
                Route::post('/better/{check}/off', [OwnChecksController::class, 'off']);
                Route::get('/link', [ClaimsController::class, 'link'])->name('claims.link');
                Route::get('/side', [ClaimSideController::class, 'index'])->name('claims.side');
                Route::post('/{claim}/side', [ClaimSideController::class, 'store']);
                Route::post('/{claim}/take-back', [ClaimSideController::class, 'takeBack']);
                Route::post('/patients/{patient}/ask-now', [ClaimsController::class, 'askNow'])->middleware('throttle:60,1');
                Route::get('/patients/{patient}', [ClaimsController::class, 'person'])->name('claims.person');
                Route::put('/patients/{patient}/member', [ClaimsController::class, 'member']);
                Route::post('/patients/{patient}/agree', [ClaimsController::class, 'agree']);
                Route::post('/patients/{patient}/asked', [ClaimsController::class, 'asked']);
                Route::get('/{claim}', [ClaimsController::class, 'show'])->name('claim');
                Route::get('/{claim}/paper', [ClaimsController::class, 'paper']);
                Route::put('/{claim}/codes', [ClaimsController::class, 'confirm']);
                Route::put('/{claim}/extra', [ClaimsController::class, 'extra']);

                foreach (['ask', 'ready', 'given', 'back', 'close', 'send', 'again', 'stop'] as $what) {
                    Route::post("/{claim}/{$what}", [ClaimsController::class, $what]);
                }
            });
            Route::whereUuid(['follow', 'patient'])->prefix('/follow-ups')->group(function (): void {
                Route::get('/', [FollowController::class, 'index'])->name('follow');
                Route::put('/duty', [FollowController::class, 'duty']);
                Route::post('/patients/{patient}', [FollowController::class, 'store']);

                foreach (['done' => 'finish', 'move' => 'move', 'hand' => 'hand'] as $path => $what) {
                    Route::post("/{follow}/{$path}", [FollowController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'pickup', 'bag', 'work'])->prefix('/collect')->group(function (): void {
                Route::get('/', [CollectController::class, 'index'])->name('collect');
                Route::get('/new/{patient}', [CollectController::class, 'create'])->name('collect.new');
                Route::post('/new/{patient}', [CollectController::class, 'store']);
                Route::post('/limits', [CollectController::class, 'limit']);
                Route::post('/visits/{pickup}/move', [CollectController::class, 'move']);
                Route::post('/visits/{pickup}/off', [CollectController::class, 'off']);
                Route::post('/visits/{pickup}/step', [CollectController::class, 'step']);
                Route::post('/bags/{bag}/hand', [CollectController::class, 'hand']);
                Route::post('/bags/{bag}/decide', [CollectController::class, 'decide']);
                Route::get('/bags/{bag}/label', [CollectController::class, 'label']);
                Route::post('/results/{work}/paper', [CollectController::class, 'onPaper']);
            });
            Route::whereUuid(['work', 'stand', 'bundle'])->prefix('/results')->group(function (): void {
                Route::get('/', [InboxController::class, 'index'])->name('results');
                Route::get('/look/{work}', [InboxController::class, 'look']);
                Route::post('/stand-ins', [InboxController::class, 'stand']);
                Route::post('/stand-ins/{stand}/end', [InboxController::class, 'end']);
                Route::post('/sets', [InboxController::class, 'keepSet']);
                Route::delete('/sets/{bundle}', [InboxController::class, 'dropSet']);
            });
            Route::whereUuid(['patient', 'sample', 'bag'])->prefix('/tests')->group(function (): void {
                Route::get('/', [LabController::class, 'index'])->name('tests');
                Route::get('/results/{work}', [BenchController::class, 'result'])->whereUuid('work')->name('tests.result');

                Route::whereUuid(['work', 'test', 'sentence'])->prefix('/letters')->group(function (): void {
                    Route::get('/', [LettersController::class, 'index'])->name('letters');
                    Route::get('/words', [LettersController::class, 'words'])->name('letters.words');
                    Route::post('/words/{test}', [LettersController::class, 'describe']);
                    Route::post('/words/{test}/check', [LettersController::class, 'check']);
                    Route::post('/words/{test}/ready', [LettersController::class, 'ready']);
                    Route::post('/sentences', [LettersController::class, 'sentence']);
                    Route::delete('/sentences/{sentence}', [LettersController::class, 'sentenceGone']);
                    Route::get('/{work}/voice', [LettersController::class, 'voice']);

                    foreach (['show', 'hide', 'answer', 'called', 'told'] as $what) {
                        Route::post("/{work}/{$what}", [LettersController::class, $what]);
                    }
                });

                foreach (['seen', 'show', 'hide'] as $what) {
                    Route::post("/results/{work}/{$what}", [BenchController::class, $what])->whereUuid('work');
                }

                Route::post('/find', [LabController::class, 'find']);
                Route::get('/local', [LocalLabController::class, 'index'])->name('tests.local');
                Route::post('/local/link/{test}', [LocalLabController::class, 'link'])->whereUuid('test');
                Route::post('/local/read', [LocalLabController::class, 'read'])->middleware('throttle:30,1');
                Route::get('/local/month', [LocalLabController::class, 'month'])->name('tests.month');
                Route::get('/setup', [LabController::class, 'setup'])->name('tests.setup');
                Route::post('/setup/places', [LabController::class, 'place']);
                Route::post('/setup/tests', [LabController::class, 'test']);
                Route::get('/patients/{patient}', [LabController::class, 'patient'])->name('tests.patient');
                Route::post('/patients/{patient}', [LabController::class, 'order']);
                Route::get('/take/{patient}', [LabController::class, 'take'])->name('tests.take');
                Route::post('/take/{patient}', [LabController::class, 'check']);
                Route::get('/take/{patient}/labels', [LabController::class, 'labels'])->name('tests.labels');
                Route::post('/take/{patient}/back', [LabController::class, 'putBack']);
                Route::post('/bags', [LabController::class, 'pack']);
                Route::get('/bags/{bag}', [LabController::class, 'bag'])->name('tests.bag');
                Route::get('/bags/{bag}/paper', [LabController::class, 'paper']);
                Route::post('/bags/{bag}/here', [LabController::class, 'allHere']);
                Route::get('/samples/{sample}', [LabController::class, 'sample'])->name('tests.sample');

                foreach (['label' => 'relabel', 'taken' => 'taken', 'answer' => 'answer', 'again' => 'again', 'off' => 'off'] as $path => $what) {
                    Route::post("/samples/{sample}/{$path}", [LabController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'image', 'file', 'draft'])->prefix('/imaging')->group(function (): void {
                Route::get('/', [ImagingController::class, 'index'])->name('imaging');
                Route::get('/setup', [ImagingController::class, 'setup'])->name('imaging.setup');
                Route::post('/setup/machines', [ImagingController::class, 'machine']);
                Route::post('/setup/exams', [ImagingController::class, 'exam']);
                Route::post('/setup/accept', [ImagingController::class, 'accept']);
                Route::get('/register', [ImagingController::class, 'register'])->name('imaging.register');
                Route::get('/register/table', [ImagingController::class, 'table']);
                Route::get('/patients/{patient}', [ImagingController::class, 'patient'])->name('imaging.patient');
                Route::post('/patients/{patient}', [ImagingController::class, 'order']);
                Route::get('/orders/{image}', [ImagingController::class, 'show'])->name('imaging.order');

                foreach (['plan' => 'plan', 'here' => 'arrived', 'check' => 'check', 'decide' => 'decide', 'done' => 'finish', 'off' => 'off'] as $path => $what) {
                    Route::post("/orders/{image}/{$path}", [ImagingController::class, $what]);
                }

                Route::get('/reading', [ReadingController::class, 'index'])->name('imaging.reading');
                Route::post('/reading/bring', [ReadingController::class, 'bring']);
                Route::get('/orders/{image}/read', [ReadingController::class, 'show'])->name('imaging.read');
                Route::get('/orders/{image}/viewer', [ReadingController::class, 'viewer']);
                Route::get('/orders/{image}/practice', [ReadingController::class, 'practice'])->name('imaging.practice');

                foreach (['take' => 'take', 'leave' => 'leave', 'keep' => 'keep', 'report' => 'sign', 'seen' => 'seen', 'phoned' => 'phoned', 'elsewhere' => 'elsewhere', 'back' => 'back', 'letter' => 'letter', 'hide' => 'hide'] as $path => $what) {
                    Route::post("/orders/{image}/{$path}", [ReadingController::class, $what]);
                }

                Route::post('/orders/{image}/note-help', [ReadingController::class, 'speak'])->middleware('throttle:note-help');
                Route::get('/orders/{image}/note-help/{draft}', [ReadingController::class, 'draft']);
                Route::post('/orders/{image}/note-help/{draft}/take', [ReadingController::class, 'useDraft']);
                Route::delete('/orders/{image}/note-help/{draft}', [ReadingController::class, 'throwDraft']);
                Route::post('/orders/{image}/files', [ImagingController::class, 'upload'])->middleware('throttle:60,1');
                Route::get('/orders/{image}/files/{file}', [ImagingController::class, 'picture']);
                Route::get('/orders/{image}/files/{file}/whole', [ImagingController::class, 'whole']);
                Route::post('/orders/{image}/files/{file}/hide', [ImagingController::class, 'hide']);
            });
            Route::whereUuid(['patient', 'room', 'door'])->prefix('/counsel')->group(function (): void {
                Route::get('/', [CounselController::class, 'index'])->name('counsel');
                Route::post('/awake', [CounselController::class, 'awake']);
                Route::post('/close', [CounselController::class, 'close']);
                Route::get('/new/{patient}', [CounselController::class, 'create']);
                Route::post('/new/{patient}', [CounselController::class, 'store']);
                Route::get('/patients/{patient}/safety', [CounselController::class, 'shared']);
                Route::get('/{room}', [CounselController::class, 'show'])->name('counsel.file');
                Route::get('/{room}/lock', [CounselController::class, 'lock'])->name('counsel.lock');
                Route::post('/{room}/lock', [CounselController::class, 'unlock']);
                Route::post('/{room}/doors/{door}/shut', [CounselController::class, 'shut']);

                foreach (['talk' => 'talk', 'contact' => 'contact', 'safety' => 'safety', 'doors' => 'letIn', 'hand-over' => 'handOver', 'end' => 'end'] as $path => $what) {
                    Route::post("/{room}/{$path}", [CounselController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'birth', 'check'])->prefix('/births')->group(function (): void {
                Route::get('/', [BirthsController::class, 'index'])->name('births');
                Route::get('/new/{patient}', [BirthsController::class, 'create']);
                Route::post('/new/{patient}', [BirthsController::class, 'store']);
                Route::get('/{birth}', [BirthsController::class, 'show'])->name('birth');
                Route::post('/{birth}/checks', [BirthsController::class, 'check']);
                Route::post('/{birth}/checks/{check}/back', [BirthsController::class, 'takeBack']);
                Route::post('/{birth}/answered', [BirthsController::class, 'answered']);
                Route::post('/{birth}/died', [BirthsController::class, 'died']);
            });
            Route::get('/start', [CentreStartController::class, 'guide'])->name('start');
            Route::post('/start/{step}', [CentreStartController::class, 'skip'])->whereAlpha('step');
            Route::get('/practice', [CentreStartController::class, 'practice'])->name('practice');
            Route::whereUuid(['libraryitem', 'thing'])->prefix('/library')->group(function (): void {
                Route::get('/', [LibraryController::class, 'index'])->name('library');
                Route::post('/', [LibraryController::class, 'send'])->middleware('throttle:20,1');
                Route::post('/lesson', [LibraryController::class, 'lesson'])->middleware('throttle:20,1');
                Route::get('/choices', [LibraryController::class, 'choices'])->name('library.choices');
                Route::post('/sets/{starterset}', [LibraryController::class, 'starter'])->whereUuid('starterset')->middleware('throttle:20,1');
                Route::get('/before/{kind}/{thing}', [LibraryController::class, 'before'])->whereIn('kind', ['way', 'list', 'report']);

                foreach (['take', 'say', 'back'] as $what) {
                    Route::post("/{libraryitem}/{$what}", [LibraryController::class, $what])->middleware('throttle:60,1');
                }
            });
            Route::get('/begin', [BeginController::class, 'index'])->name('begin');

            foreach (['numbers', 'yes', 'no'] as $what) {
                Route::post("/begin/{$what}", [BeginController::class, $what])->middleware('throttle:20,1');
            }

            Route::whereUuid('import')->prefix('/import')->group(function (): void {
                Route::get('/', [ImportController::class, 'index'])->name('import');
                Route::post('/', [ImportController::class, 'store'])->middleware('throttle:10,1');
                Route::get('/{import}', [ImportController::class, 'show'])->name('import.show');
                Route::get('/{import}/problems', [ImportController::class, 'problems']);

                foreach (['columns' => 'columns', 'save' => 'save', 'throw' => 'throwAway', 'undo' => 'undo'] as $path => $what) {
                    Route::post("/{import}/{$path}", [ImportController::class, $what]);
                }
            });
            Route::get('/switching', [LabTrialController::class, 'both'])->name('switching');
            Route::whereUuid(['pilot', 'pair', 'test'])->prefix('/lab-trial')->group(function (): void {
                Route::get('/', [LabTrialController::class, 'index'])->name('lab-trial');
                Route::get('/{pilot}/paper', [LabTrialController::class, 'paper'])->name('lab-trial.paper');
                Route::post('/', [LabTrialController::class, 'start']);
                Route::post('/read', [LabTrialController::class, 'read'])->middleware('throttle:30,1');
                Route::post('/end', [LabTrialController::class, 'end']);
                Route::post('/stop', [LabTrialController::class, 'stop']);

                foreach (['say', 'answer'] as $what) {
                    Route::post("/results/{pair}/{$what}", [LabTrialController::class, $what]);
                }

                foreach (['limits', 'sign', 'leave'] as $what) {
                    Route::post("/tests/{test}/{$what}", [LabTrialController::class, $what]);
                }
            });
            Route::whereUuid(['repair', 'guide', 'edition'])->prefix('/lab-quality')->name('lab-quality.')->group(function (): void {
                Route::get('/', [LabQualityController::class, 'index'])->name('board');
                Route::get('/paper', [LabQualityController::class, 'paper'])->name('paper');
                Route::post('/repairs', [LabQualityController::class, 'open']);
                Route::get('/repairs/{repair}', [LabQualityController::class, 'fix'])->name('fix');

                foreach (['plan', 'proof', 'judge', 'hand'] as $what) {
                    Route::post("/repairs/{repair}/{$what}", [LabQualityController::class, $what]);
                }

                Route::get('/methods', [LabQualityController::class, 'methods'])->name('methods');
                Route::post('/methods', [LabQualityController::class, 'save'])->middleware('throttle:60,1');
                Route::get('/methods/{guide}', [LabQualityController::class, 'method'])->name('method');
                Route::post('/methods/{guide}/stop', [LabQualityController::class, 'stop']);
                Route::get('/versions/{edition}/file', [LabQualityController::class, 'pdf']);
                Route::post('/versions/{edition}/approve', [LabQualityController::class, 'approve']);
                Route::post('/versions/{edition}/read', [LabQualityController::class, 'read']);
            });
            Route::whereUuid(['work', 'machine', 'test'])->prefix('/bench')->group(function (): void {
                Route::get('/', [BenchController::class, 'index'])->name('bench');
                Route::get('/machines', [BenchController::class, 'machines'])->name('bench.machines');
                Route::post('/machines', [BenchController::class, 'saveMachine']);
                Route::post('/machines/{machine}/check', [BenchController::class, 'check']);
                Route::post('/machines/{machine}/close', [BenchController::class, 'close']);
                Route::get('/machines/{machine}/link', [TalkController::class, 'link'])->name('bench.link');

                foreach (['way', 'codes', 'key', 'stop', 'control'] as $what) {
                    Route::post("/machines/{machine}/link/{$what}", [TalkController::class, $what]);
                }

                Route::get('/talk', [TalkController::class, 'index'])->name('bench.talk');

                foreach (['take', 'away', 'again'] as $what) {
                    Route::post("/talk/{say}/{$what}", [TalkController::class, $what])->whereUuid('say');
                }

                Route::get('/tests/{test}', [BenchController::class, 'test'])->name('bench.test');
                Route::post('/tests/{test}', [BenchController::class, 'saveTest']);
                Route::get('/sign', [SignController::class, 'index'])->name('bench.sign');
                Route::post('/sign', [SignController::class, 'together']);
                Route::post('/phrases', [SignController::class, 'phrase']);
                Route::post('/phrases/{phrase}/gone', [SignController::class, 'phraseGone'])->whereUuid('phrase');
                Route::post('/{work}/later', [SignController::class, 'later']);
                Route::post('/{work}/more', [SignController::class, 'more']);
                Route::get('/{work}', [BenchController::class, 'work'])->name('bench.work');

                foreach (['type', 'release', 'back', 'told', 'sure'] as $what) {
                    Route::post("/{work}/{$what}", [BenchController::class, $what]);
                }
            });
            Route::get('/mine', [WorkController::class, 'mine'])->name('mine');
            Route::whereUuid(['member', 'leave', 'training', 'line', 'paper'])->prefix('/work')->group(function (): void {
                Route::get('/', [WorkController::class, 'index'])->name('work');
                Route::post('/leaves', [WorkController::class, 'store'])->middleware('throttle:30,1');
                Route::get('/leaves/{leave}/cover', [WorkController::class, 'cover'])->name('work.cover');
                Route::get('/people/{member}/cover', [WorkController::class, 'leaving'])->name('work.leaving');

                foreach (['/leaves/{leave}/answer' => 'answer', '/leaves/{leave}/back' => 'back', '/leaves/{leave}/proof' => 'proof', '/leaves/{leave}/cover' => 'give', '/people/{member}/cover' => 'giveLeaving', '/people/{member}/dates' => 'dates', '/people/{member}/papers' => 'paper', '/trainings' => 'training', '/trainings/starter' => 'starter', '/trainings/{training}/off' => 'trainingOff', '/trainings/{training}/learned' => 'learned', '/learned/{line}/gone' => 'mistake'] as $path => $what) {
                    Route::post($path, [WorkController::class, $what]);
                }
            });
            Route::whereUuid(['call', 'visit'])->prefix('/calls')->group(function (): void {
                Route::get('/', [PhoneCallsController::class, 'index'])->name('calls');
                Route::get('/new', [PhoneCallsController::class, 'create']);
                Route::post('/', [PhoneCallsController::class, 'store'])->middleware('throttle:60,1');
                Route::get('/{call}', [PhoneCallsController::class, 'show'])->name('call');
                Route::post('/{call}/check', [PhoneCallsController::class, 'check'])->middleware('throttle:20,1');
                Route::get('/{call}/visit', [PhoneCallsController::class, 'visit'])->name('call.visit');
                Route::post('/{call}/visit', [PhoneCallsController::class, 'book']);
                Route::get('/{call}/visits/{visit}', [PhoneCallsController::class, 'visit']);
                Route::put('/{call}/visits/{visit}', [PhoneCallsController::class, 'move']);
                Route::post('/{call}/visits/{visit}/cancel', [PhoneCallsController::class, 'cancel']);

                foreach (['later', 'care', 'end'] as $what) {
                    Route::post("/{call}/{$what}", [PhoneCallsController::class, $what]);
                }
            });
            Route::whereUuid(['ward', 'bed', 'shift', 'duty'])->prefix('/beds')->group(function (): void {
                Route::get('/', [WardsController::class, 'index'])->name('beds');
                Route::get('/ask', [WardsController::class, 'asking']);
                Route::post('/ask', [WardsController::class, 'ask']);
                Route::get('/setup', [WardsController::class, 'setup']);
                Route::get('/cases', [CasesController::class, 'index'])->name('cases');
                Route::get('/round', [WardRoundController::class, 'index'])->name('wardround');
                Route::post('/round/rule', [WardRoundController::class, 'rule']);
                Route::get('/day', [CentreHospitalDay::class, 'index'])->name('patientday');
                Route::get('/patients', [PatientAppController::class, 'index'])->name('patientapp');
                Route::whereUuid('leadrule')->prefix('/lead')->group(function (): void {
                    Route::get('/', [WardLeadController::class, 'index'])->name('wardlead');
                    Route::get('/ask', [WardLeadController::class, 'who']);
                    Route::post('/ask', [WardLeadController::class, 'ask']);
                    Route::post('/note', [WardLeadController::class, 'note']);
                    Route::post('/came/{duty}', [WardLeadController::class, 'came']);
                    Route::get('/rules', [WardLeadController::class, 'rules'])->name('leadrules');
                    Route::post('/rules/care', [WardLeadController::class, 'care']);
                    Route::post('/rules/risk', [WardLeadController::class, 'riskRule']);
                    Route::post('/rules/{leadrule}/sign', [WardLeadController::class, 'sign']);
                    Route::post('/rules/{leadrule}/off', [WardLeadController::class, 'off']);
                });
                Route::whereUuid(['scandevice', 'scanname', 'scanlabel'])->prefix('/scan')->group(function (): void {
                    Route::get('/', [WardScanController::class, 'index'])->name('wardscan');
                    Route::post('/', [WardScanController::class, 'scan'])->middleware('throttle:240,1');
                    Route::get('/setup', [WardScanController::class, 'setup'])->name('scansetup');
                    Route::get('/sheet', [WardScanController::class, 'sheet']);
                    Route::post('/devices', [WardScanController::class, 'device']);
                    Route::post('/devices/{scandevice}/off', [WardScanController::class, 'deviceOff']);
                    Route::get('/devices/{scandevice}/test', [WardScanController::class, 'test']);
                    Route::post('/devices/{scandevice}/test', [WardScanController::class, 'tested'])->middleware('throttle:240,1');
                    Route::post('/names', [WardScanController::class, 'pair']);
                    Route::post('/names/{scanname}/sign', [WardScanController::class, 'sign']);
                    Route::post('/names/{scanname}/off', [WardScanController::class, 'unpair']);
                    Route::post('/labels/size', [WardScanController::class, 'size']);
                    Route::get('/labels/size.css', [WardScanController::class, 'css']);
                    Route::get('/labels/{scanlabel}', [WardScanController::class, 'labelPaper'])->name('scanlabel');
                });
                Route::whereUuid(['cupboard', 'stocktrip'])->whereNumber('stockmove')->prefix('/cupboards')->group(function (): void {
                    Route::get('/', [WardStockController::class, 'index'])->name('cupboards');
                    Route::post('/', [WardStockController::class, 'openCupboard']);
                    Route::get('/prices', [WardStockController::class, 'prices'])->name('cupboardprices');
                    Route::post('/prices', [WardStockController::class, 'link']);
                    Route::post('/trips/{stocktrip}/receive', [WardStockController::class, 'receive']);
                    Route::post('/trips/{stocktrip}/{end}', [WardStockController::class, 'settle'])->where('end', 'found|lost');
                    Route::post('/lines/{stockmove}/second', [WardStockController::class, 'second']);
                    Route::get('/{cupboard}', [WardStockController::class, 'show'])->name('cupboard');
                    Route::post('/{cupboard}/close', [WardStockController::class, 'close']);
                    Route::post('/{cupboard}/label', [WardScanController::class, 'label']);

                    foreach (['levels' => 'level', 'send' => 'send', 'back' => 'back', 'count' => 'count', 'waste' => 'waste'] as $path => $what) {
                        Route::post("/{cupboard}/{$path}", [WardStockController::class, $what]);
                    }
                });
                Route::get('/medicine-round', [MedicineRoundController::class, 'index'])->name('medicineround');
                Route::get('/medicine-round/rule', [MedicineRoundController::class, 'rules'])->name('medicineroundrule');
                Route::post('/medicine-round/rule', [MedicineRoundController::class, 'saveRule']);
                Route::post('/medicine-round/rule/{roundrule}/{step}', [MedicineRoundController::class, 'ruleStep'])->whereUuid('roundrule')->where('step', 'sign|off');
                Route::get('/medicines', [CentreStayMedicines::class, 'index'])->name('wardmedicines');
                Route::get('/medicines/points', [CentreStayMedicines::class, 'risks'])->name('medicinerisks');
                Route::post('/medicines/points', [CentreStayMedicines::class, 'saveRisk']);
                Route::post('/medicines/points/{medicinerisk}/{step}', [CentreStayMedicines::class, 'riskStep'])->whereUuid('medicinerisk')->where('step', 'sign|off');
                Route::get('/kitchen', [CentreHospitalDay::class, 'kitchen'])->name('kitchen');
                Route::get('/menu', [CentreHospitalDay::class, 'menu'])->name('foodmenu');
                Route::post('/menu/kinds', [CentreHospitalDay::class, 'saveKind']);
                Route::post('/menu/meals', [CentreHospitalDay::class, 'saveMeal']);
                Route::post('/menu/dishes', [CentreHospitalDay::class, 'saveDish']);
                Route::get('/shift', [WardShiftController::class, 'index'])->name('wardshift');
                Route::post('/shift/hand-over', [WardShiftController::class, 'handOver'])->middleware('throttle:60,1');
                Route::get('/hours', [HourChartController::class, 'index'])->name('hours_board');
                Route::get('/hours/sheets', [HourChartController::class, 'sheets'])->name('hour_sheets');
                Route::post('/hours/sheets', [HourChartController::class, 'saveSheet']);
                Route::get('/last', [LastDaysController::class, 'index'])->name('last_board');
                Route::get('/last/sheets', [LastDaysController::class, 'sheets'])->name('last_sheets');
                Route::post('/last/sheets', [LastDaysController::class, 'saveSheet']);
                Route::post('/care-sheets/{caresheet}/{end}', [HourChartController::class, 'sheetEnds'])->whereUuid('caresheet')->whereIn('end', ['sign', 'off']);
                Route::get('/scores', [WardShiftController::class, 'scores'])->name('wardscores');
                Route::post('/scores', [WardShiftController::class, 'saveScore']);
                Route::post('/scores/{wardscore}/sign', [WardShiftController::class, 'signScore'])->whereUuid('wardscore');
                Route::post('/scores/{wardscore}/off', [WardShiftController::class, 'scoreOff'])->whereUuid('wardscore');
                Route::post('/round/calls/{wardcall}/{step}', [WardRoundController::class, 'step'])->whereUuid('wardcall')->where('step', 'coming|said|pass|here|off');
                Route::get('/sets', [WardRoundController::class, 'sets'])->name('wardsets');
                Route::post('/sets', [WardRoundController::class, 'saveSet']);
                Route::post('/sets/{wardset}/sign', [WardRoundController::class, 'signSet'])->whereUuid('wardset');
                Route::post('/sets/{wardset}/off', [WardRoundController::class, 'setOff'])->whereUuid('wardset');
                Route::get('/paper', [WardPaperController::class, 'index'])->name('wardpapers');
                Route::get('/paper/card', [WardPaperController::class, 'card']);
                Route::get('/paper/pack', [WardPaperController::class, 'pack'])->middleware('throttle:desk');
                Route::post('/paper/printed', [WardPaperController::class, 'printed'])->middleware('throttle:desk');
                Route::post('/paper/numbers', [WardPaperController::class, 'number']);
                Route::post('/paper/numbers/{wardnumber}/off', [WardPaperController::class, 'numberOff'])->whereUuid('wardnumber');
                Route::post('/paper/drills', [WardPaperController::class, 'drill']);
                Route::post('/paper/rule', [WardPaperController::class, 'rule']);
                Route::post('/paper/gaps', [WardPaperController::class, 'startGap']);
                Route::whereUuid(['wardgap', 'wardlate'])->prefix('/paper/gaps/{wardgap}')->group(function (): void {
                    Route::get('/', [WardPaperController::class, 'gap'])->name('wardgap');
                    Route::post('/lines', [WardPaperController::class, 'late']);
                    Route::post('/lines/{wardlate}/wrong', [WardPaperController::class, 'wrong']);
                    Route::post('/looks', [WardPaperController::class, 'look']);
                    Route::post('/finish', [WardPaperController::class, 'finish']);
                });
                Route::get('/paper/{ward}', [WardPaperController::class, 'paper'])->name('wardsheet');
                Route::get('/family', [CentreFamilyNews::class, 'index'])->name('familynews');
                Route::post('/family/times', [CentreFamilyNews::class, 'times']);
                Route::post('/family/breaks', [CentreFamilyNews::class, 'addBreak']);
                Route::post('/family/breaks/{pause}/off', [CentreFamilyNews::class, 'breakOff'])->whereUuid('pause');
                Route::get('/clean', [BedBoardController::class, 'cleaning'])->name('bedclean');
                Route::post('/aim', [BedBoardController::class, 'aim']);
                Route::post('/marks', [BedBoardController::class, 'addMark']);
                Route::post('/marks/{mark}/off', [BedBoardController::class, 'markOff'])->whereUuid('mark');
                Route::post('/marks/{mark}', [BedBoardController::class, 'marked'])->whereUuid('mark');
                Route::post('/{bed}/begin', [BedBoardController::class, 'begin']);
                Route::post('/{bed}/first', [BedBoardController::class, 'first']);
                Route::get('/access', [WardAccessController::class, 'index'])->name('wardaccess');
                Route::post('/access', [WardAccessController::class, 'rule']);
                Route::post('/openings', [WardAccessController::class, 'open'])->middleware('throttle:60,1');
                Route::post('/openings/{peek}', [WardAccessController::class, 'look'])->whereUuid('peek');
                Route::get('/bands/setup', [WardAccessController::class, 'bands'])->name('bandsetup');
                Route::post('/bands/setup', [WardAccessController::class, 'saveBands']);
                Route::get('/bands/test', [WardAccessController::class, 'testPaper']);
                Route::post('/bands/test', [WardAccessController::class, 'tested']);
                Route::get('/bands/size.css', [WardAccessController::class, 'size']);
                Route::get('/admissions', [AdmissionController::class, 'index'])->name('admissions');
                Route::post('/admissions', [AdmissionController::class, 'start']);
                Route::post('/bands', [AdmissionController::class, 'find'])->middleware('throttle:120,1');
                Route::get('/prices', [StayPricesController::class, 'index'])->name('stayprices');
                Route::post('/prices/items', [StayPricesController::class, 'addItem']);
                Route::post('/prices/items/{piece}/off', [StayPricesController::class, 'itemOff'])->whereUuid('piece');
                Route::post('/prices/rule', [StayPricesController::class, 'rule']);
                Route::post('/prices/lists', [StayPricesController::class, 'start']);
                Route::get('/coming', [ComingController::class, 'index']);
                Route::get('/coming/new', [ComingController::class, 'create']);
                Route::post('/coming', [ComingController::class, 'store']);
                Route::get('/papers', [ComingController::class, 'papers']);
                Route::post('/papers', [ComingController::class, 'savePaper']);
                Route::post('/papers/{sheet}/off', [ComingController::class, 'paperOff'])->whereUuid('sheet');
                Route::post('/things', [ComingController::class, 'addThing']);
                Route::post('/things/{thing}/off', [ComingController::class, 'thingOff'])->whereUuid('thing');
                Route::post('/wards', [WardsController::class, 'addWard']);
                Route::post('/wards/{ward}', [WardsController::class, 'changeWard']);
                Route::post('/wards/{ward}/beds', [WardsController::class, 'addBeds']);
                Route::post('/shifts', [WardsController::class, 'addShift']);
                Route::post('/shifts/{shift}/off', [WardsController::class, 'shiftOff']);
                Route::post('/needs', [WardsController::class, 'need']);
                Route::get('/plan', [WardsController::class, 'duty']);
                Route::post('/plan', [WardsController::class, 'plan']);
                Route::post('/plan/{duty}/off', [WardsController::class, 'planOff']);
                Route::post('/{bed}/state', [WardsController::class, 'state']);
                Route::post('/{bed}/out', [WardsController::class, 'outBed']);
            });
            Route::whereUuid('coming')->prefix('/coming/{coming}')->group(function (): void {
                Route::get('/', [ComingController::class, 'show'])->name('coming');
                Route::post('/day', [ComingController::class, 'move']);
                Route::post('/off', [ComingController::class, 'off']);
                Route::post('/wishes', [BedBoardController::class, 'wishPlan']);
                Route::post('/hold', [BedBoardController::class, 'hold']);
                Route::post('/hold/off', [BedBoardController::class, 'letGo']);
                Route::post('/here', [ComingController::class, 'here']);
                Route::post('/cost', [ComingController::class, 'cost']);
                Route::get('/estimate', [StayPricesController::class, 'estimate'])->name('estimate');
                Route::post('/estimate', [StayPricesController::class, 'make']);
                Route::post('/estimate/bills', [StayPricesController::class, 'bills']);
                Route::post('/form', [ComingController::class, 'write']);
                Route::post('/answer', [ComingController::class, 'answer']);
            });
            Route::whereUuid('pricelist')->prefix('/stay-lists/{pricelist}')->group(function (): void {
                Route::get('/', [StayPricesController::class, 'show'])->name('pricelist');
                Route::post('/prices', [StayPricesController::class, 'prices']);
                Route::post('/paste', [StayPricesController::class, 'paste']);
                Route::post('/step', [StayPricesController::class, 'step']);
            });
            Route::whereUuid('admission')->prefix('/admissions/{admission}')->group(function (): void {
                Route::get('/', [AdmissionController::class, 'show'])->name('admission');
                Route::get('/band', [AdmissionController::class, 'bandPaper'])->name('admission.band');
                Route::get('/paper', [AdmissionController::class, 'paper']);
                Route::post('/permission', [AdmissionController::class, 'permission']);
                Route::post('/ask', [AdmissionController::class, 'ask']);
                Route::post('/deposit', [AdmissionController::class, 'receive']);
                Route::post('/deposit/back', [AdmissionController::class, 'giveBack']);
                Route::post('/deposit/bill', [AdmissionController::class, 'toBill']);
                Route::post('/band', [AdmissionController::class, 'band']);
                Route::post('/things', [AdmissionController::class, 'keep']);
                Route::post('/things/back', [AdmissionController::class, 'returned']);
                Route::post('/things/place', [AdmissionController::class, 'moveThing']);
            });
            Route::whereUuid('stay')->prefix('/stays/{stay}')->group(function (): void {
                Route::get('/hours', [HourChartController::class, 'stay'])->name('stayhours');
                Route::post('/hours/begin', [HourChartController::class, 'begin']);
                Route::post('/hours/end', [HourChartController::class, 'end']);
                Route::post('/hours', [HourChartController::class, 'write']);
                Route::post('/hours/{hourline}', [HourChartController::class, 'correct'])->whereUuid('hourline');
                Route::get('/words', [LastDaysController::class, 'words'])->name('staywords');
                Route::post('/words', [LastDaysController::class, 'wish']);
                Route::post('/words/decisions', [LastDaysController::class, 'decide']);
                Route::post('/words/decisions/{line}/{answer}', [LastDaysController::class, 'answer'])->whereNumber('line')->whereIn('answer', ['agree', 'off']);
                Route::get('/last', [LastDaysController::class, 'last'])->name('staylast');
                Route::post('/last/time', [LastDaysController::class, 'time']);
                Route::post('/last/hand', [LastDaysController::class, 'hand']);
                Route::post('/last/notes', [LastDaysController::class, 'note']);
                Route::post('/last/steps/{step}/{state}', [LastDaysController::class, 'step'])->whereNumber('step')->whereIn('state', ['done', 'skip', 'undo']);
                Route::get('/risks', [WardLeadController::class, 'stay'])->name('stayrisks');
                Route::post('/risks', [WardLeadController::class, 'risk']);
                Route::post('/level', [WardLeadController::class, 'level']);
                Route::get('/', [WardsController::class, 'stay'])->name('stay');
                Route::post('/withdraw', [WardsController::class, 'withdraw']);
                Route::post('/bed', [WardsController::class, 'give']);
                Route::post('/ready', [WardsController::class, 'ready']);
                Route::whereUuid(['caseask', 'casepaper', 'casecount'])->prefix('/case')->group(function (): void {
                    Route::get('/', [CasesController::class, 'show'])->name('case');
                    Route::post('/asks', [CasesController::class, 'ask']);
                    Route::post('/asks/{caseask}/answer', [CasesController::class, 'answer']);
                    Route::post('/asks/{caseask}/off', [CasesController::class, 'off']);
                    Route::post('/needs', [CasesController::class, 'need'])->middleware('throttle:60,1');
                    Route::post('/papers', [CasesController::class, 'paper']);
                    Route::get('/papers/{casepaper}', [CasesController::class, 'showPaper'])->name('casepaper');
                    Route::post('/costs', [CasesController::class, 'count']);
                    Route::get('/costs/{casecount}', [CasesController::class, 'costPaper']);
                    Route::post('/talks', [CasesController::class, 'talk']);
                });
                Route::get('/round', [WardRoundController::class, 'stay'])->name('stayround');
                Route::post('/orders', [WardRoundController::class, 'order']);
                Route::whereUuid(['medicinegive'])->prefix('/give')->group(function (): void {
                    Route::get('/', [MedicineRoundController::class, 'stay'])->name('give');
                    Route::get('/paper', [MedicineRoundController::class, 'paper']);
                    Route::post('/', [MedicineRoundController::class, 'write'])->middleware('throttle:120,1');
                    Route::post('/{medicinegive}/{step}', [MedicineRoundController::class, 'step'])->where('step', 'second|done|undo');
                });
                Route::whereUuid(['stockuse'])->prefix('/items')->group(function (): void {
                    Route::get('/', [WardStockController::class, 'stay'])->name('stayitems');
                    Route::post('/', [WardStockController::class, 'take'])->middleware('throttle:120,1');
                    Route::post('/{stockuse}/undo', [WardStockController::class, 'undo']);
                });
                Route::whereUuid(['staymedicine', 'medicinetalk', 'homemedicine', 'medicinelist'])->prefix('/medicines')->group(function (): void {
                    Route::get('/', [CentreStayMedicines::class, 'stay'])->name('staymedicines');
                    Route::get('/paper', [CentreStayMedicines::class, 'paper'])->name('medicinepaper');
                    Route::post('/', [CentreStayMedicines::class, 'sign'])->middleware('throttle:60,1');
                    Route::post('/home', [CentreStayMedicines::class, 'home']);
                    Route::post('/home/{homemedicine}/gone', [CentreStayMedicines::class, 'gone']);
                    Route::post('/answers', [CentreStayMedicines::class, 'compare']);
                    Route::post('/compared', [CentreStayMedicines::class, 'finish']);
                    Route::post('/lists', [CentreStayMedicines::class, 'release']);
                    Route::post('/lists/{medicinelist}/back', [CentreStayMedicines::class, 'takeBack']);
                    Route::post('/talks/{medicinetalk}/{end}', [CentreStayMedicines::class, 'answer'])->where('end', 'said|no|back');
                    Route::post('/{staymedicine}/stop', [CentreStayMedicines::class, 'stop']);
                    Route::post('/{staymedicine}/talks', [CentreStayMedicines::class, 'say']);
                });
                Route::whereUuid(['dayline', 'patientneed', 'roundquestion'])->prefix('/day')->group(function (): void {
                    Route::get('/', [CentreHospitalDay::class, 'stay'])->name('stayday');
                    Route::post('/lines', [CentreHospitalDay::class, 'line']);
                    Route::post('/lines/{dayline}/{end}', [CentreHospitalDay::class, 'lineEnds'])->where('end', 'done|off');
                    Route::post('/needs/{patientneed}/{step}', [CentreHospitalDay::class, 'need'])->where('step', 'coming|done');
                    Route::post('/questions/{roundquestion}', [CentreHospitalDay::class, 'reply']);
                    Route::post('/food', [CentreHospitalDay::class, 'food']);
                    Route::post('/meals', [CentreHospitalDay::class, 'choose']);
                });
                Route::get('/chart', [WardShiftController::class, 'chart'])->name('staychart');
                Route::post('/vitals', [WardShiftController::class, 'measure'])->middleware('throttle:60,1');
                Route::post('/vitals/{set}/correct', [WardShiftController::class, 'correct'])->whereUuid('set');
                Route::post('/plan', [WardShiftController::class, 'plan'])->middleware('throttle:60,1');
                Route::post('/tasks/{wardtask}/later', [WardShiftController::class, 'later'])->whereUuid('wardtask');
                Route::post('/care/{kind}', [WardShiftController::class, 'care'])->where('kind', 'take|give|leave');
                Route::post('/tasks/{wardtask}/{end}', [WardRoundController::class, 'task'])->whereUuid('wardtask')->where('end', 'done|off');
                Route::post('/calls', [WardRoundController::class, 'call'])->middleware('throttle:60,1');
                Route::get('/family', [CentreFamilyNews::class, 'stay'])->name('stayfamily');
                Route::get('/family/paper', [CentreFamilyNews::class, 'paper']);
                Route::post('/family', [CentreFamilyNews::class, 'add']);
                Route::post('/family/news', [CentreFamilyNews::class, 'tell'])->middleware('throttle:60,1');
                Route::whereUuid('relative')->prefix('/family/{relative}')->group(function (): void {
                    Route::post('/yes', [CentreFamilyNews::class, 'yes']);
                    Route::post('/no', [CentreFamilyNews::class, 'no']);
                    Route::post('/code', [CentreFamilyNews::class, 'code']);
                });
                Route::post('/likely', [BedBoardController::class, 'likely']);
                Route::post('/wishes', [BedBoardController::class, 'wishStay']);
                Route::post('/end', [WardsController::class, 'end']);
            });
            Route::whereUuid('arrival')->prefix('/after-care')->group(function (): void {
                Route::get('/', [AfterCareController::class, 'index'])->name('after-care');
                Route::get('/{arrival}', [AfterCareController::class, 'show'])->name('after-care.one');
                Route::get('/{arrival}/paper', [AfterCareController::class, 'paper'])->name('after-care.paper');
                Route::post('/{arrival}/calm', [AfterCareController::class, 'calm']);
                Route::post('/{arrival}/done', [AfterCareController::class, 'services']);
                Route::post('/{arrival}/file', [AfterCareController::class, 'file'])->middleware('throttle:20,1');
                Route::post('/{arrival}/payer', [AfterCareController::class, 'payer']);
                Route::post('/{arrival}/given', [AfterCareController::class, 'given']);
                Route::post('/{arrival}/answered', [AfterCareController::class, 'answered']);
                Route::post('/{arrival}/watch', [AfterCareController::class, 'watch']);
                Route::post('/{arrival}/let-go', [AfterCareController::class, 'askOff']);
                Route::post('/{arrival}/let-go/answer', [AfterCareController::class, 'sayOff']);
                Route::post('/{arrival}/tell', [AfterCareController::class, 'tell']);
            });
            Route::whereUuid(['theatrecase', 'sleeprule'])->prefix('/sleep')->group(function (): void {
                Route::get('/', [SleepController::class, 'index'])->name('sleep');
                Route::get('/rules', [SleepController::class, 'rules'])->name('sleep.rules');
                Route::post('/rules', [SleepController::class, 'saveRule']);
                Route::post('/rules/{sleeprule}/sign', [SleepController::class, 'signRule']);
                Route::get('/{theatrecase}', [SleepController::class, 'show'])->name('sleep.one');

                foreach (['look', 'unseen', 'begin', 'given', 'note', 'undo', 'end', 'came', 'score', 'left', 'without', 'seen', 'sign', 'add'] as $what) {
                    Route::post("/{theatrecase}/{$what}", [SleepController::class, $what]);
                }
            });
            Route::whereUuid(['theatrecase', 'theatreform', 'theatreuse', 'monitor', 'monitorlink', 'monitormark', 'countlist', 'theatresample', 'theatreplace'])->prefix('/theatre')->group(function (): void {
                Route::get('/', [TheatreController::class, 'index'])->name('theatre');
                Route::post('/', [TheatreController::class, 'begin']);
                Route::get('/forms', [TheatreController::class, 'forms'])->name('theatre.forms');
                Route::post('/forms', [TheatreController::class, 'saveForm']);
                Route::post('/forms/{theatreform}/sign', [TheatreController::class, 'signForm']);
                Route::post('/forms/{theatreform}/off', [TheatreController::class, 'formOff']);
                Route::get('/things', [TheatreStockController::class, 'index'])->name('theatre.things');
                Route::post('/things/rule', [TheatreStockController::class, 'rule']);
                Route::post('/things/{theatreuse}/settle', [TheatreStockController::class, 'settle']);
                Route::post('/things/look', [TheatreStockController::class, 'look']);
                Route::get('/plan', [TheatrePlanController::class, 'index'])->name('theatre.plan');
                Route::post('/plan', [TheatrePlanController::class, 'put']);
                Route::post('/plan/places', [TheatrePlanController::class, 'place']);
                Route::post('/plan/places/{theatreplace}/off', [TheatrePlanController::class, 'placeOff']);
                Route::post('/plan/{theatrecase}/off', [TheatrePlanController::class, 'off']);
                Route::get('/counts', [TheatreCountController::class, 'list'])->name('theatre.counts');
                Route::post('/counts', [TheatreCountController::class, 'saveList']);
                Route::post('/counts/{countlist}/sign', [TheatreCountController::class, 'signList']);
                Route::get('/samples', [TheatreCountController::class, 'samples'])->name('theatre.samples');
                Route::get('/samples/{theatresample}/label', [TheatreCountController::class, 'label'])->name('theatre.label');
                Route::post('/samples/{theatresample}/gone', [TheatreCountController::class, 'gone']);
                Route::post('/samples/{theatresample}/here', [TheatreCountController::class, 'arrived']);
                Route::post('/samples/{theatresample}/off', [TheatreCountController::class, 'sampleOff']);
                Route::get('/{theatrecase}/count', [TheatreCountController::class, 'show'])->name('theatre.count');
                Route::post('/{theatrecase}/count', [TheatreCountController::class, 'count']);
                Route::post('/{theatrecase}/count/in', [TheatreCountController::class, 'in']);
                Route::post('/{theatrecase}/count/undo', [TheatreCountController::class, 'undo']);
                Route::post('/{theatrecase}/count/settle', [TheatreCountController::class, 'settle']);
                Route::post('/{theatrecase}/count/without', [TheatreCountController::class, 'without']);
                Route::post('/{theatrecase}/count/team', [TheatreCountController::class, 'team']);
                Route::post('/{theatrecase}/samples', [TheatreCountController::class, 'sample']);
                Route::post('/{theatrecase}/samples/none', [TheatreCountController::class, 'noSample']);
                Route::get('/monitors', [MonitorController::class, 'index'])->name('theatre.monitors');
                Route::post('/monitors', [MonitorController::class, 'add']);
                Route::post('/monitors/{monitor}', [MonitorController::class, 'change']);
                Route::post('/monitors/{monitor}/codes', [MonitorController::class, 'codes']);
                Route::post('/monitors/{monitor}/key', [MonitorController::class, 'key']);
                Route::post('/monitors/{monitor}/stop', [MonitorController::class, 'stop']);
                Route::get('/{theatrecase}/numbers', [MonitorController::class, 'show'])->name('theatre.numbers');
                Route::post('/{theatrecase}/numbers', [MonitorController::class, 'type']);
                Route::post('/{theatrecase}/numbers/connect', [MonitorController::class, 'connect']);
                Route::post('/{theatrecase}/numbers/wrong', [MonitorController::class, 'wrong']);
                Route::post('/{theatrecase}/numbers/wrong/{monitormark}/undo', [MonitorController::class, 'right']);
                Route::post('/{theatrecase}/numbers/{monitorlink}/same', [MonitorController::class, 'same']);
                Route::post('/{theatrecase}/numbers/{monitorlink}/end', [MonitorController::class, 'end']);
                Route::get('/{theatrecase}/used', [TheatreStockController::class, 'show'])->name('theatre.used');
                Route::post('/{theatrecase}/used', [TheatreStockController::class, 'write']);
                Route::post('/{theatrecase}/used/{theatreuse}/undo', [TheatreStockController::class, 'undo']);
                Route::post('/{theatrecase}/out/{theatreuse}', [TheatreStockController::class, 'out']);
                Route::post('/{theatrecase}/time', [TheatreStockController::class, 'time']);
                Route::get('/{theatrecase}', [TheatreController::class, 'show'])->name('theatre.one');
                Route::post('/{theatrecase}', [TheatreController::class, 'change']);
                Route::post('/{theatrecase}/off', [TheatreController::class, 'off']);
                Route::post('/{theatrecase}/yes', [TheatreController::class, 'yes']);
                Route::post('/{theatrecase}/back', [TheatreController::class, 'back']);
                Route::post('/{theatrecase}/without', [TheatreController::class, 'without']);
                Route::post('/{theatrecase}/mark', [TheatreController::class, 'mark']);
                Route::post('/{theatrecase}/check/{moment}', [TheatreController::class, 'check'])->whereIn('moment', ['sleep', 'cut', 'leave']);
                Route::post('/{theatrecase}/on/{moment}', [TheatreController::class, 'goOn'])->whereIn('moment', ['sleep', 'cut', 'leave']);
                Route::post('/{theatrecase}/note', [TheatreController::class, 'note']);
                Route::post('/{theatrecase}/added', [TheatreController::class, 'add']);
            });
            Route::whereUuid(['stay', 'afterrule', 'nextreport', 'nextdoor'])->whereNumber('line')->prefix('/after-home')->group(function (): void {
                Route::get('/', [AfterHomeController::class, 'index'])->name('after');
                Route::get('/rules', [AfterHomeController::class, 'rules'])->name('after.rules');
                Route::post('/rules', [AfterHomeController::class, 'saveRule']);
                Route::post('/rules/{afterrule}/sign', [AfterHomeController::class, 'signRule']);
                Route::post('/reports/{nextreport}/sign', [AfterHomeController::class, 'signReport']);
                Route::post('/reports/{nextreport}/ask', [AfterHomeController::class, 'ask']);
                Route::post('/doors/{nextdoor}/answer', [AfterHomeController::class, 'answer']);
                Route::post('/doors/{nextdoor}/open', [AfterHomeController::class, 'openDoor']);
                Route::post('/doors/{nextdoor}/stop', [AfterHomeController::class, 'stopDoor']);
                Route::post('/doors/{nextdoor}/reply/{line}', [AfterHomeController::class, 'reply']);
                Route::get('/{stay}', [AfterHomeController::class, 'show'])->name('after.one');
                Route::get('/{stay}/paper', [AfterHomeController::class, 'paper']);
                Route::post('/{stay}/called', [AfterHomeController::class, 'called']);
                Route::post('/{stay}/missed', [AfterHomeController::class, 'missed']);
                Route::post('/{stay}/stop', [AfterHomeController::class, 'stop']);
                Route::post('/{stay}/seen/{line}', [AfterHomeController::class, 'seen']);
                Route::post('/{stay}/things', [AfterHomeController::class, 'thing']);
                Route::post('/{stay}/things/{line}', [AfterHomeController::class, 'step']);
                Route::post('/{stay}/report', [AfterHomeController::class, 'report']);
            });
            Route::whereUuid('familysay')->prefix('/family-says')->group(function (): void {
                Route::get('/', [FamilySaysController::class, 'index'])->name('says');
                Route::post('/', [FamilySaysController::class, 'store']);
                Route::post('/{familysay}/{step}', [FamilySaysController::class, 'step'])->where('step', 'look|answer|hq');
            });
            Route::whereUuid(['hospitaljob', 'leavehold', 'stay'])->prefix('/jobs')->group(function (): void {
                Route::get('/', [HospitalJobsController::class, 'index'])->name('jobs');
                Route::post('/', [HospitalJobsController::class, 'ask']);
                Route::get('/setup', [HospitalJobsController::class, 'setup'])->name('jobs.setup');
                Route::post('/setup/kinds', [HospitalJobsController::class, 'kind']);
                Route::post('/setup/reasons', [HospitalJobsController::class, 'reason']);
                Route::get('/trays', [HospitalJobsController::class, 'trays'])->name('jobs.trays');
                Route::post('/trays/{stay}', [HospitalJobsController::class, 'tray']);
                Route::get('/leaving', [HospitalJobsController::class, 'leaving'])->name('jobs.leaving');
                Route::post('/leaving/{stay}/hold', [HospitalJobsController::class, 'hold']);
                Route::post('/leaving/{stay}/ride', [HospitalJobsController::class, 'ride']);
                Route::post('/holds/{leavehold}/solved', [HospitalJobsController::class, 'solved']);
                Route::post('/{hospitaljob}/{step}', [HospitalJobsController::class, 'step'])->where('step', 'take|begin|back|done|off');
            });
            Route::whereUuid(['stay', 'homesheet', 'homepaper', 'homewords'])->whereNumber('line')->prefix('/going-home')->group(function (): void {
                Route::get('/', [HomePagesController::class, 'index'])->name('gohome');
                Route::get('/sheets', [HomePagesController::class, 'sheets'])->name('gohome.sheets');
                Route::post('/sheets', [HomePagesController::class, 'save']);
                Route::post('/sheets/{homesheet}/sign', [HomePagesController::class, 'signSheet']);
                Route::post('/sheets/{homesheet}/off', [HomePagesController::class, 'sheetOff']);
                Route::post('/sheets/{homesheet}/words', [HomePagesController::class, 'translateSheet']);
                Route::post('/words/{homewords}/check', [HomePagesController::class, 'check']);
                Route::post('/words/{homewords}/off', [HomePagesController::class, 'wordsOff']);
                Route::post('/pages/{homepaper}/sign', [HomePagesController::class, 'sign']);
                Route::post('/pages/{homepaper}/heard', [HomePagesController::class, 'heard']);
                Route::post('/pages/{homepaper}/given', [HomePagesController::class, 'given']);
                Route::post('/pages/{homepaper}/words', [HomePagesController::class, 'translate']);
                Route::get('/{stay}', [HomePagesController::class, 'show'])->name('gohome.one');
                Route::post('/{stay}', [HomePagesController::class, 'write']);
                Route::get('/{stay}/paper', [HomePagesController::class, 'paper']);
                Route::post('/{stay}/reply/{line}', [HomePagesController::class, 'reply']);
            });
            Route::whereUuid(['operation', 'operationsheet', 'operationwords'])->prefix('/operations')->group(function (): void {
                Route::get('/', [OperationsController::class, 'index'])->name('operations');
                Route::post('/', [OperationsController::class, 'begin']);
                Route::get('/sheets', [OperationsController::class, 'sheets'])->name('operations.sheets');
                Route::post('/sheets', [OperationsController::class, 'save']);
                Route::post('/sheets/{operationsheet}/sign', [OperationsController::class, 'sign']);
                Route::post('/sheets/{operationsheet}/off', [OperationsController::class, 'sheetOff']);
                Route::post('/sheets/{operationsheet}/words', [OperationsController::class, 'translate']);
                Route::post('/words/{operationwords}/check', [OperationsController::class, 'check']);
                Route::post('/words/{operationwords}/off', [OperationsController::class, 'wordsOff']);
                Route::get('/{operation}', [OperationsController::class, 'show'])->name('operations.one');
                Route::post('/{operation}/time', [OperationsController::class, 'time']);
                Route::post('/{operation}/off', [OperationsController::class, 'off']);
                Route::post('/{operation}/answers', [OperationsController::class, 'answers']);
                Route::post('/{operation}/times', [OperationsController::class, 'times']);
                Route::post('/{operation}/seen/{line}', [OperationsController::class, 'seen'])->whereNumber('line');
                Route::post('/{operation}/reply/{line}', [OperationsController::class, 'reply'])->whereNumber('line');
            });
            Route::whereUuid(['arrival', 'arrivalbay', 'hourform'])->prefix('/emergency-board')->group(function (): void {
                Route::get('/', [EmergencyBoardController::class, 'index'])->name('emergency-board');
                Route::get('/wall', [EmergencyBoardController::class, 'wall'])->name('emergency-board.wall');
                Route::get('/setup', [EmergencyBoardController::class, 'setup'])->name('emergency-board.setup');
                Route::post('/setup', [EmergencyBoardController::class, 'write']);
                Route::post('/setup/{hourform}/sign', [EmergencyBoardController::class, 'sign']);
                Route::post('/setup/{hourform}/off', [EmergencyBoardController::class, 'drop']);
                Route::post('/bays', [EmergencyBoardController::class, 'addBay']);
                Route::post('/bays/{arrivalbay}/off', [EmergencyBoardController::class, 'dropBay']);
                Route::post('/bays/{arrivalbay}/ready', [EmergencyBoardController::class, 'ready']);
                Route::get('/{arrival}/band', [EmergencyBoardController::class, 'band'])->name('emergency-board.band');
                Route::post('/{arrival}/sort', [EmergencyBoardController::class, 'sort']);
                Route::post('/{arrival}/doctor', [EmergencyBoardController::class, 'doctor']);
                Route::post('/{arrival}/place', [EmergencyBoardController::class, 'place']);
            });
            Route::whereUuid(['arrival', 'arrivaltask', 'hourform'])->prefix('/first-hour')->group(function (): void {
                Route::get('/', [FirstHourController::class, 'index'])->name('first-hour');
                Route::post('/', [FirstHourController::class, 'come'])->middleware('throttle:60,1');
                Route::post('/here', [FirstHourController::class, 'here'])->middleware('throttle:60,1');
                Route::get('/forms', [FirstHourController::class, 'forms'])->name('first-hour.forms');
                Route::post('/forms', [FirstHourController::class, 'write']);
                Route::post('/forms/{hourform}/sign', [FirstHourController::class, 'sign']);
                Route::post('/forms/{hourform}/off', [FirstHourController::class, 'formOff']);
                Route::get('/{arrival}', [FirstHourController::class, 'show'])->name('first-hour.one');
                Route::post('/{arrival}/join', [FirstHourController::class, 'join']);
                Route::post('/{arrival}/crew', [FirstHourController::class, 'crew']);
                Route::post('/{arrival}/who', [FirstHourController::class, 'whoIs']);
                Route::post('/{arrival}/file', [FirstHourController::class, 'file'])->middleware('throttle:20,1');
                Route::post('/{arrival}/card', [FirstHourController::class, 'card'])->middleware('throttle:20,1');
                Route::post('/{arrival}/sets', [FirstHourController::class, 'set']);
                Route::post('/{arrival}/tasks', [FirstHourController::class, 'task']);
                Route::post('/{arrival}/tasks/{arrivaltask}/{to}', [FirstHourController::class, 'end'])->where('to', 'done|not');
                Route::post('/{arrival}/values', [FirstHourController::class, 'measured']);
                Route::post('/{arrival}/words', [FirstHourController::class, 'say']);
                Route::post('/{arrival}/must-not', [FirstHourController::class, 'mustNot']);
                Route::post('/{arrival}/must-not/{line}', [FirstHourController::class, 'notSo'])->whereUuid('line');
                Route::post('/{arrival}/handover', [FirstHourController::class, 'hand']);
                Route::post('/{arrival}/handover/back', [FirstHourController::class, 'back']);
                Route::post('/{arrival}/handover/take', [FirstHourController::class, 'take']);
                Route::post('/{arrival}/off', [FirstHourController::class, 'off']);
            });
            Route::whereUuid(['ambulance', 'carrier', 'gate'])->prefix('/ambulances')->group(function (): void {
                Route::get('/', [AmbulancesController::class, 'index'])->name('ambulances');
                Route::get('/new', [AmbulancesController::class, 'form'])->name('ambulances.new');
                Route::post('/', [AmbulancesController::class, 'ask'])->middleware('throttle:30,1');
                Route::get('/services', [AmbulancesController::class, 'keep'])->name('ambulances.services');
                Route::post('/services', [AmbulancesController::class, 'invite'])->middleware('throttle:20,1');
                Route::post('/services/{carrier}/licence', [AmbulancesController::class, 'licence']);
                Route::post('/services/{carrier}/stop', [AmbulancesController::class, 'stop']);
                Route::post('/places', [AmbulancesController::class, 'place']);
                Route::post('/places/{gate}/off', [AmbulancesController::class, 'placeOff']);
                Route::get('/{ambulance}', [AmbulancesController::class, 'show'])->name('ambulances.one');
                Route::post('/{ambulance}/say', [AmbulancesController::class, 'say'])->middleware('throttle:60,1');
                Route::post('/{ambulance}/off', [AmbulancesController::class, 'off']);
            });
            Route::whereUuid('trip')->prefix('/trips')->group(function (): void {
                Route::get('/', [TripsController::class, 'index'])->name('trips');
                Route::post('/', [TripsController::class, 'write'])->middleware('throttle:180,1');
                Route::get('/{trip}', [TripsController::class, 'show'])->name('trip');
                Route::post('/{trip}/card', [TripsController::class, 'card'])->middleware('throttle:20,1');
                Route::post('/{trip}/code', [TripsController::class, 'code'])->middleware('throttle:20,1');
                Route::post('/{trip}/take', [TripsController::class, 'take']);
                Route::post('/{trip}/file', [TripsController::class, 'file'])->middleware('throttle:20,1');
            });
            Route::whereUuid(['patient', 'round'])->prefix('/rounds')->group(function (): void {
                Route::get('/', [RoundsController::class, 'index'])->name('rounds');
                Route::get('/new/{patient}', [RoundsController::class, 'create']);
                Route::post('/new/{patient}', [RoundsController::class, 'store']);

                foreach (['move', 'off', 'seen'] as $what) {
                    Route::post("/{round}/{$what}", [RoundsController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'plan', 'session', 'exercise'])->prefix('/therapy')->group(function (): void {
                Route::get('/', [TherapyController::class, 'index'])->name('therapy');
                Route::get('/new/{patient}', [TherapyController::class, 'create'])->name('therapy.new');
                Route::post('/new/{patient}', [TherapyController::class, 'store']);
                Route::get('/{plan}', [TherapyController::class, 'show'])->name('therapy.plan');
                Route::post('/{plan}/sessions', [TherapyController::class, 'session']);
                Route::post('/{plan}/sessions/{session}/back', [TherapyController::class, 'takeBack']);
                Route::post('/{plan}/exercises', [TherapyController::class, 'exercise']);
                Route::post('/{plan}/exercises/{exercise}/end', [TherapyController::class, 'endExercise']);

                foreach (['settings', 'looked', 'end'] as $what) {
                    Route::post("/{plan}/{$what}", [TherapyController::class, $what]);
                }
            });
            Route::prefix('/hospital-report')->middleware('throttle:60,1')->group(function (): void {
                Route::get('/', [HospitalReportController::class, 'index'])->name('hospital-report');
                Route::get('/file', [HospitalReportController::class, 'file']);
                Route::post('/goal', [HospitalReportController::class, 'goal']);
                Route::post('/count', [HospitalReportController::class, 'count']);
            });
            Route::whereUuid('report')->prefix('/reports')->middleware('throttle:60,1')->group(function (): void {
                Route::get('/', [ReportsController::class, 'index'])->name('reports');
                Route::get('/show', [ReportsController::class, 'show'])->name('report.show');
                Route::get('/file', [ReportsController::class, 'file']);
                Route::post('/printed', [ReportsController::class, 'printed']);
                Route::post('/count', [ReportsController::class, 'count']);
                Route::post('/', [ReportsController::class, 'store']);
                Route::put('/{report}', [ReportsController::class, 'update']);
                Route::delete('/{report}', [ReportsController::class, 'destroy']);
            });
            Route::whereUuid(['machine', 'job', 'loan'])->whereIn('way', ['out', 'back'])->prefix('/machines')->group(function (): void {
                Route::get('/', [MachinesController::class, 'index'])->name('machines');
                Route::get('/new', [MachinesController::class, 'create']);
                Route::post('/', [MachinesController::class, 'store']);
                Route::post('/take-over', [MachinesController::class, 'takeOver']);
                Route::get('/work/{job}', [MachinesController::class, 'paper'])->name('machine.paper');
                Route::get('/work/{job}/photo', [MachinesController::class, 'photo']);

                foreach (['yes', 'no', 'cancel', 'sign'] as $step) {
                    Route::post("/work/{job}/{$step}", [MachinesController::class, $step]);
                }

                Route::post('/loans/{loan}/yes', [MachinesController::class, 'takeLoan']);
                Route::post('/loans/{loan}/no', [MachinesController::class, 'noLoan']);
                Route::post('/loans/{loan}/sign', [MachinesController::class, 'signLoan']);
                Route::get('/loans/{loan}/{way}/photo', [MachinesController::class, 'loanPhoto']);
                Route::get('/{machine}', [MachinesController::class, 'show'])->name('machine');
                Route::get('/{machine}/edit', [MachinesController::class, 'edit']);
                Route::put('/{machine}', [MachinesController::class, 'update']);
                Route::post('/{machine}/out', [MachinesController::class, 'stop']);
                Route::post('/{machine}/use', [MachinesController::class, 'work']);
                Route::post('/{machine}/visit', [MachinesController::class, 'visited']);
                Route::post('/{machine}/gone', [MachinesController::class, 'gone']);
                Route::post('/{machine}/ask', [MachinesController::class, 'ask'])->middleware('throttle:30,1');
            });
            Route::whereUuid(['ask', 'quote'])->prefix('/quotes')->group(function (): void {
                Route::get('/', [CentreQuotes::class, 'index'])->name('quotes');
                Route::get('/new', [CentreQuotes::class, 'create']);
                Route::post('/', [CentreQuotes::class, 'store'])->middleware('throttle:20,1');
                Route::get('/{ask}', [CentreQuotes::class, 'show'])->name('quote');
                Route::post('/one/{quote}/yes', [CentreQuotes::class, 'yes']);
                Route::post('/one/{quote}/no', [CentreQuotes::class, 'no']);
                Route::post('/one/{quote}/ask', [CentreQuotes::class, 'askForYes'])->middleware('throttle:20,1');
            });
            Route::whereUuid(['item', 'line', 'stock', 'script', 'give', 'pull', 'person'])->whereNumber('move')->prefix('/shelf')->group(function (): void {
                Route::get('/', [ShelfController::class, 'index'])->name('shelf');
                Route::get('/in', [ShelfController::class, 'goodsIn'])->name('shelf.in');
                Route::post('/in', [ShelfController::class, 'put']);
                Route::post('/scan', [ShelfController::class, 'scan']);
                Route::post('/arrived/{line}/skip', [ShelfController::class, 'skip']);
                Route::get('/count', [ShelfController::class, 'counting']);
                Route::post('/count', [ShelfController::class, 'count']);
                Route::get('/items/{item}', [ShelfController::class, 'item'])->name('shelf.item');
                Route::put('/items/{item}', [ShelfController::class, 'saveItem']);
                Route::post('/stock/{stock}/waste', [ShelfController::class, 'waste']);
                Route::post('/stock/{stock}/move', [ShelfController::class, 'bring']);
                Route::get('/book', [ShelfController::class, 'register']);
                Route::post('/book/{move}/second', [ShelfController::class, 'second']);
                Route::get('/give', [ShelfController::class, 'dispensary'])->name('dispensary');
                Route::get('/give/{script}', [ShelfController::class, 'script'])->name('dispense');
                Route::post('/give/{script}', [ShelfController::class, 'prepare']);
                Route::post('/ready/{give}/out', [ShelfController::class, 'handOut']);
                Route::post('/ready/{give}/stop', [ShelfController::class, 'stopGive']);
                Route::get('/ready/{give}/label', [ShelfController::class, 'label']);
                Route::post('/pulls', [ShelfController::class, 'startPull'])->middleware('throttle:10,1');
                Route::get('/pulls/{pull}', [ShelfController::class, 'pull'])->name('pull');
                Route::post('/pulls/{pull}/tell', [ShelfController::class, 'tell'])->middleware('throttle:10,1');
                Route::post('/pulls/{pull}/people/{person}', [ShelfController::class, 'reached']);
            });
            Route::get('/talks', [TalksController::class, 'index'])->name('talks');
            Route::get('/patients/{patient}/ask', [TalksController::class, 'create'])->whereUuid('patient');
            Route::post('/patients/{patient}/ask', [TalksController::class, 'store'])->whereUuid('patient')->middleware('throttle:30,1');
            Route::whereUuid(['talk', 'guest', 'line'])->prefix('/talks/{talk}')->group(function (): void {
                Route::get('/', [TalksController::class, 'show'])->name('talk');
                Route::get('/photos/{line}', [TalksController::class, 'photo']);
                Route::post('/lines', [TalksController::class, 'say']);
                Route::post('/advice', [TalksController::class, 'advise']);
                Route::post('/decline', [TalksController::class, 'decline']);
                Route::post('/finish', [TalksController::class, 'finish']);
                Route::post('/doctors', [TalksController::class, 'invite'])->middleware('throttle:10,1');
                Route::post('/doctors/{guest}/again', [TalksController::class, 'again'])->middleware('throttle:10,1');
                Route::post('/doctors/{guest}/stop', [TalksController::class, 'stop']);
            });
            Route::get('/steps', [WaysController::class, 'board'])->name('steps');
            Route::get('/steps/new', [WaysController::class, 'build']);
            Route::post('/steps', [WaysController::class, 'save']);
            Route::whereUuid(['way', 'version'])->prefix('/steps/{way}')->group(function (): void {
                Route::get('/', [WaysController::class, 'build'])->name('steps.build');
                Route::put('/', [WaysController::class, 'save']);
                Route::post('/start', [WaysController::class, 'start']);
                Route::post('/not-yet', [WaysController::class, 'refuse']);
                Route::post('/stop', [WaysController::class, 'stop']);
                Route::post('/versions/{version}', [WaysController::class, 'again']);
            });
            Route::post('/visits/{visit}/offer/{waiting}', [DiaryController::class, 'offer'])->whereUuid(['visit', 'waiting']);
            Route::get('/scripts', [ScriptsController::class, 'index'])->name('scripts');
            Route::get('/repeats', [RepeatsController::class, 'index'])->name('repeats');
            Route::post('/repeats/{again}', [RepeatsController::class, 'answer'])->whereUuid('again');
            Route::get('/scripts/{script}', [ScriptsController::class, 'show'])->whereUuid('script')->name('script');
            Route::post('/scripts/{script}/stop', [ScriptsController::class, 'stop'])->whereUuid('script');
            Route::post('/scripts/questions/{question}', [ScriptsController::class, 'answer'])->whereUuid('question');
            Route::put('/scripts/me', [ScriptsController::class, 'register']);
            Route::whereUuid('patient')->prefix('/patients/{patient}/scripts')->group(function (): void {
                Route::get('/new', [ScriptsController::class, 'write'])->name('prescribe');
                Route::get('/form', [ScriptsController::class, 'form']);
                Route::post('/check', [ScriptsController::class, 'check'])->middleware('throttle:60,1')->name('scripts.check');
                Route::post('/', [ScriptsController::class, 'store'])->middleware('throttle:20,1');
            });
            Route::get('/online', [CentreRooms::class, 'index'])->name('online');
            Route::get('/visits/{visit}/online', [CentreRooms::class, 'show'])->whereUuid('visit')->middleware(CallPage::class)->name('room');
            Route::whereUuid(['visit', 'line'])->prefix('/visits/{visit}/online')->middleware('throttle:room')->group(function (): void {
                Route::get('/now', [CentreRooms::class, 'now']);
                Route::post('/admit', [CentreRooms::class, 'admit']);
                Route::post('/finish', [CentreRooms::class, 'finish']);
                Route::post('/invite', [CentreRooms::class, 'invite']);
                Route::post('/lines', [CentreRooms::class, 'say']);
                Route::get('/lines/{line}', [CentreRooms::class, 'picture']);
                Route::post('/interpreter', [CentreRooms::class, 'interpreter']);
                Route::post('/interpreter/end', [CentreRooms::class, 'endInterpreter']);
                Route::post('/ticket', [CentreRooms::class, 'ticket']);
                Route::post('/dropped', [CentreRooms::class, 'dropped']);
                Route::post('/notes', [CentreRooms::class, 'notes'])->withoutMiddleware('throttle:room')->middleware('throttle:call-notes');
                Route::post('/door', [CentreRooms::class, 'door']);
            });
            Route::get('/desk', [DeskController::class, 'index'])->name('desk');
            Route::get('/desk/pack', [DeskController::class, 'pack'])->middleware('throttle:desk');
            Route::post('/desk/taps', [DeskController::class, 'take'])->middleware('throttle:desk');
            Route::post('/desk/by-hand', [DeskController::class, 'byHand'])->middleware('throttle:desk');
            Route::get('/queue', [QueueController::class, 'index'])->name('queue');
            Route::post('/queue/screens', [QueueController::class, 'connect'])->middleware('throttle:20,1');
            Route::delete('/queue/screens/{screen}', [QueueController::class, 'endScreen'])->whereUuid('screen');
            Route::post('/queue/{place}/call', [QueueController::class, 'call'])->whereUuid('place');
            Route::post('/queue/{place}/again', [QueueController::class, 'again'])->whereUuid('place');
            Route::post('/queue/{place}/not-there', [QueueController::class, 'notThere'])->whereUuid('place');
            Route::put('/queue/{place}/urgency', [QueueController::class, 'urgency'])->whereUuid('place');
            Route::get('/patients/{patient}/walk-in', [QueueController::class, 'create'])->whereUuid('patient');
            Route::post('/patients/{patient}/walk-in', [QueueController::class, 'store'])->whereUuid('patient');
            Route::get('/note-help', [NoteHelpController::class, 'index'])->name('note-help');
            Route::whereUuid(['patient', 'help', 'note'])->prefix('/patients/{patient}')->group(function (): void {
                Route::post('/note-help', [NoteHelpController::class, 'start'])->middleware('throttle:note-help');
                Route::get('/note-help/{help}', [NoteHelpController::class, 'show']);
                Route::post('/note-help/{help}/take', [NoteHelpController::class, 'take']);
                Route::delete('/note-help/{help}', [NoteHelpController::class, 'destroy']);
                Route::post('/notes/{note}/check', [NoteHelpController::class, 'answer']);
            });
            Route::put('/patients/{patient}/note/draft', [NotesController::class, 'draft'])->whereUuid('patient');
            Route::post('/patients/{patient}/notes', [NotesController::class, 'store'])->whereUuid('patient');
            Route::post('/patients/{patient}/notes/{note}/correct', [NotesController::class, 'correct'])->whereUuid(['patient', 'note']);
            Route::put('/patients/{patient}/notes/{note}/open', [NotesController::class, 'open'])->whereUuid(['patient', 'note']);
            Route::post('/patients/{patient}/passport/ask', [CentrePassport::class, 'ask'])->whereUuid('patient')->middleware('throttle:share');
            Route::post('/patients/{patient}/passport/open', [CentrePassport::class, 'open'])->whereUuid('patient')->middleware('throttle:share');
            Route::get('/patients/{patient}/care', [CareController::class, 'index'])->whereUuid('patient')->name('care');
            Route::post('/patients/{patient}/vitals', [CareController::class, 'measure'])->whereUuid('patient');
            Route::post('/patients/{patient}/vitals/{set}/correct', [CareController::class, 'correct'])->whereUuid(['patient', 'set']);
            Route::post('/patients/{patient}/treatments', [CareController::class, 'treat'])->whereUuid('patient');
            Route::post('/patients/{patient}/treatments/{treatment}/undo', [CareController::class, 'undo'])->whereUuid(['patient', 'treatment']);
            Route::put('/patients/{patient}/urgency', [CareController::class, 'urgency'])->whereUuid('patient');
            Route::get('/cash', [DrawersController::class, 'index'])->name('cash');
            Route::post('/cash', [DrawersController::class, 'start']);
            Route::whereUuid(['remit', 'one', 'bill', 'gone'])->prefix('/matching')->group(function (): void {
                Route::get('/', [MatchingController::class, 'index'])->name('matching');
                Route::post('/', [MatchingController::class, 'read'])->middleware('throttle:60,1');
                Route::post('/days', [MatchingController::class, 'day']);
                Route::post('/bills/{bill}/let-go', [MatchingController::class, 'letGo']);
                Route::post('/let-go/{gone}', [MatchingController::class, 'sayLetGo']);
                Route::get('/{remit}', [MatchingController::class, 'show'])->name('matching.one');
                Route::post('/{remit}/bank', [MatchingController::class, 'tie']);
                Route::post('/{remit}/bank/undo', [MatchingController::class, 'untie']);
                Route::post('/{remit}/{one}', [MatchingController::class, 'settle']);
                Route::post('/{remit}/{one}/aside', [MatchingController::class, 'aside']);
                Route::post('/{remit}/{one}/undo', [MatchingController::class, 'undo']);
            });
            // Not {stay}: whoever works with money belongs to no ward.
            Route::whereUuid(['wardpilot', 'pilotstay', 'pilotchart'])->prefix('/pilot')->group(function (): void {
                Route::get('/', [WardPilotController::class, 'index'])->name('pilot');
                Route::post('/', [WardPilotController::class, 'plan'])->middleware('throttle:60,1');
                Route::get('/charts/{pilotchart}', [WardPilotController::class, 'show'])->name('pilotchart');
                Route::post('/charts/{pilotchart}', [WardPilotController::class, 'answer'])->middleware('throttle:120,1');
                Route::get('/{wardpilot}', [WardPilotController::class, 'index'])->name('pilot.one');
                Route::get('/{wardpilot}/paper', [WardPilotController::class, 'paper']);
                Route::get('/{wardpilot}/talk', [WardPilotController::class, 'talking']);

                foreach (['ready' => 'tick', 'begin' => 'begin', 'longer' => 'longer', 'stop' => 'stop', 'talk' => 'talk', 'tasks' => 'give', 'looks' => 'look', 'sign' => 'sign'] as $path => $what) {
                    Route::post("/{wardpilot}/{$path}", [WardPilotController::class, $what])->middleware('throttle:120,1');
                }

                Route::get('/{wardpilot}/people/{pilotstay}', [WardPilotController::class, 'type']);
                Route::post('/{wardpilot}/people/{pilotstay}', [WardPilotController::class, 'chart'])->middleware('throttle:60,1');
            });
            Route::whereUuid(['countryway', 'centreway', 'bill'])->group(function (): void {
                Route::get('/local-money', [LocalMoneyController::class, 'index'])->name('localmoney');
                Route::post('/local-money/{countryway}/number', [LocalMoneyController::class, 'ask'])->middleware('throttle:20,1');
                Route::post('/local-money/{countryway}/days', [LocalMoneyController::class, 'compare'])->middleware('throttle:60,1');
                Route::post('/local-money/numbers/{centreway}/{step}', [LocalMoneyController::class, 'answer'])->where('step', 'yes|stop');
                Route::post('/bills/{bill}/local-payments', [LocalMoneyController::class, 'receive'])->middleware('throttle:60,1');
            });
            Route::whereUuid(['localpaper', 'member', 'patient'])->group(function (): void {
                Route::get('/local-rules', [LocalRulesController::class, 'index'])->name('localrules');
                Route::post('/local-rules/people/{member}', [LocalRulesController::class, 'look'])->middleware('throttle:60,1');
                Route::get('/local-papers/{localpaper}', [LocalRulesController::class, 'paper'])->name('localpaper');
                Route::post('/local-papers/{localpaper}/back', [LocalRulesController::class, 'takeBack'])->middleware('throttle:30,1');
                Route::get('/patients/{patient}/local-papers', [LocalRulesController::class, 'patient'])->name('localpapers');
                Route::post('/patients/{patient}/local-papers', [LocalRulesController::class, 'sign'])->middleware('throttle:60,1');
            });
            Route::where(['department' => 'theatre|emergency'])->whereUuid(['starthelp', 'startpoint'])->prefix('/first-days')->group(function (): void {
                Route::get('/', [StartDaysController::class, 'index'])->name('firstdays');
                Route::get('/{department}', [StartDaysController::class, 'show'])->name('firstdays.one');
                Route::post('/{department}/helps/{starthelp}/off', [StartDaysController::class, 'helpOff'])->middleware('throttle:60,1');
                Route::post('/{department}/points/{startpoint}', [StartDaysController::class, 'finish'])->middleware('throttle:60,1');

                foreach (['list' => 'list', 'ready' => 'ready', 'date' => 'date', 'sign' => 'sign', 'begin' => 'begin', 'over' => 'over', 'back' => 'away', 'helps' => 'help', 'talks' => 'talk'] as $path => $what) {
                    Route::post("/{department}/{$path}", [StartDaysController::class, $what])->middleware('throttle:120,1');
                }
            });
            Route::whereUuid(['ward', 'champion', 'wardquestion'])->prefix('/ward-plan')->group(function (): void {
                Route::get('/', [WardPlanController::class, 'index'])->name('wardplan');
                Route::post('/', [WardPlanController::class, 'list'])->middleware('throttle:60,1');
                Route::post('/champions/{champion}/{step}', [WardPlanController::class, 'champ'])->where('step', 'yes|no')->middleware('throttle:60,1');
                Route::post('/questions/{wardquestion}', [WardPlanController::class, 'answer'])->middleware('throttle:60,1');
                Route::get('/{ward}', [WardPlanController::class, 'show'])->name('wardplan.one');

                foreach (['ready' => 'tick', 'date' => 'date', 'no-date' => 'noDate', 'champions' => 'champion', 'questions' => 'ask', 'sign' => 'sign', 'begin' => 'begin', 'back' => 'away'] as $path => $what) {
                    Route::post("/{ward}/{$path}", [WardPlanController::class, $what])->middleware('throttle:120,1');
                }
            });
            Route::whereUuid(['failplan', 'failpractice', 'nightcall'])->prefix('/failures')->group(function (): void {
                Route::get('/', [FailuresController::class, 'index'])->name('failures');
                Route::post('/plans', [FailuresController::class, 'plan'])->middleware('throttle:60,1');
                Route::get('/plans/{failplan}/paper', [FailuresController::class, 'sheet']);
                Route::post('/plans/{failplan}/{step}', [FailuresController::class, 'answer'])->where('step', 'yes|no');
                Route::post('/practices', [FailuresController::class, 'start'])->middleware('throttle:60,1');
                Route::get('/practices/{failpractice}', [FailuresController::class, 'practice'])->name('failpractice');

                foreach (['steps' => 'mark', 'end' => 'end', 'tasks' => 'give', 'looks' => 'look', 'call' => 'call'] as $path => $what) {
                    Route::post("/practices/{failpractice}/{$path}", [FailuresController::class, $what])->middleware('throttle:120,1');
                }

                Route::post('/calls', [FailuresController::class, 'call'])->middleware('throttle:30,1');
                Route::post('/calls/{nightcall}/back', [FailuresController::class, 'callBack']);
                Route::post('/calls/{nightcall}/over', [FailuresController::class, 'callOver']);
            });
            Route::whereUuid(['billstay', 'staydraft'])->prefix('/money-today')->group(function (): void {
                Route::get('/', [MoneyDayController::class, 'index'])->name('moneyday');
                Route::get('/days/{moneydate}', [MoneyDayController::class, 'day'])->name('moneyday.day')->where('moneydate', '\d{4}-\d{2}-\d{2}');
                Route::post('/days/{moneydate}/read', [MoneyDayController::class, 'read'])->where('moneydate', '\d{4}-\d{2}-\d{2}')->middleware('throttle:60,1');
                Route::post('/days/{moneydate}/close', [MoneyDayController::class, 'close'])->where('moneydate', '\d{4}-\d{2}-\d{2}')->middleware('throttle:60,1');
                Route::post('/waits/{billstay}', [MoneyDayController::class, 'wait'])->middleware('throttle:120,1');
                Route::post('/looks/{staydraft}', [MoneyDayController::class, 'look'])->middleware('throttle:60,1');

                foreach (['plan', 'tick', 'sign', 'begin'] as $what) {
                    Route::post("/{$what}", [MoneyDayController::class, $what])->middleware('throttle:120,1');
                }
            });
            Route::whereUuid(['billstay', 'pricefix'])->prefix('/bill-check')->group(function (): void {
                Route::get('/', [BillCheckController::class, 'index'])->name('billcheck');
                Route::post('/prices', [BillCheckController::class, 'fix'])->middleware('throttle:60,1');
                Route::post('/prices/{pricefix}/{step}', [BillCheckController::class, 'step'])->where('step', 'yes|no')->middleware('throttle:60,1');
                Route::get('/{billstay}', [BillCheckController::class, 'show'])->name('billcheckstay');
                Route::post('/{billstay}', [BillCheckController::class, 'say'])->middleware('throttle:60,1');
                Route::post('/{billstay}/reason', [BillCheckController::class, 'reason'])->middleware('throttle:120,1');
                Route::post('/{billstay}/again', [BillCheckController::class, 'again'])->middleware('throttle:60,1');
            });
            Route::whereUuid(['billstay', 'stayitem'])->prefix('/stay-bills')->group(function (): void {
                Route::get('/', [StayBillsController::class, 'index'])->name('staybills');
                Route::post('/vat/{stayitem}', [StayBillsController::class, 'vat']);
                Route::get('/{billstay}', [StayBillsController::class, 'show'])->name('staybill');
                Route::post('/{billstay}', [StayBillsController::class, 'write']);
                Route::post('/{billstay}/none', [StayBillsController::class, 'none']);
                Route::post('/{billstay}/close', [StayBillsController::class, 'close']);
                Route::post('/{billstay}/deposit', [StayBillsController::class, 'deposit']);
            });
            Route::whereUuid(['claim', 'stayitem'])->prefix('/stay-claims')->group(function (): void {
                Route::get('/', [StayClaimsController::class, 'index'])->name('stayclaims');
                Route::get('/codes', [StayClaimsController::class, 'codes'])->name('stayclaims.codes');
                Route::put('/codes/{stayitem}', [StayClaimsController::class, 'code']);
                Route::get('/{claim}', [StayClaimsController::class, 'show'])->name('stayclaim');
                Route::post('/{claim}/doctor', [StayClaimsController::class, 'doctor']);
                Route::post('/{claim}/number', [StayClaimsController::class, 'number']);
            });
            Route::whereUuid(['patient', 'payplan'])->prefix('/plans')->group(function (): void {
                Route::get('/', [PlansController::class, 'index'])->name('plans');
                Route::get('/statement/{patient}', [PlansController::class, 'statement']);
                Route::post('/statement/{patient}', [PlansController::class, 'send'])->middleware('throttle:60,1');
                Route::post('/for/{patient}', [PlansController::class, 'store']);
                Route::post('/{payplan}/end', [PlansController::class, 'end']);
            });
            Route::whereUuid(['cost', 'order', 'repeat', 'line', 'person', 'extra', 'statement'])->prefix('/finance')->group(function (): void {
                Route::get('/', [FinanceController::class, 'index'])->name('finance');
                Route::get('/costs', [FinanceController::class, 'costs'])->name('finance.costs');
                Route::post('/costs', [FinanceController::class, 'addCost']);
                Route::post('/costs/{cost}/answer', [FinanceController::class, 'answerCost']);
                Route::post('/costs/{cost}/paid', [FinanceController::class, 'payCost']);
                Route::post('/costs/{cost}/out', [FinanceController::class, 'dropCost']);
                Route::get('/costs/{cost}/photo', [FinanceController::class, 'costPhoto']);
                Route::post('/store/{order}', [FinanceController::class, 'storeCost']);
                Route::post('/repeats/{repeat}/stop', [FinanceController::class, 'stopRepeat']);
                Route::get('/bank', [BankController::class, 'index'])->name('finance.bank');
                Route::post('/bank', [BankController::class, 'read'])->middleware('throttle:bank-file');
                Route::post('/bank/sure', [BankController::class, 'sure']);
                Route::post('/bank/{line}/match', [BankController::class, 'match']);
                Route::post('/bank/{line}/other', [BankController::class, 'other']);
                Route::post('/bank/{line}/cost', [BankController::class, 'cost']);
                Route::post('/bank/{line}/undo', [BankController::class, 'undo']);
                Route::get('/doctors', [SharesController::class, 'index'])->name('finance.doctors');
                Route::post('/doctors/{person}/terms', [SharesController::class, 'agree']);
                Route::post('/doctors/{person}/extras', [SharesController::class, 'extra']);
                Route::post('/extras/{extra}/back', [SharesController::class, 'extraBack']);
                Route::post('/doctors/{person}/statement', [SharesController::class, 'send']);
                Route::post('/statements/{statement}/paid', [SharesController::class, 'paid']);
                Route::post('/returns/{return}', [FinanceController::class, 'returnCost'])->whereUuid('return');
                Route::get('/check', [MoneyCheckController::class, 'index'])->name('finance.check');
                Route::get('/check/file', [MoneyCheckController::class, 'file']);
                Route::get('/check/paper', [MoneyCheckController::class, 'paper']);
                Route::post('/check', [MoneyCheckController::class, 'answer']);
                Route::post('/check/{answer}/back', [MoneyCheckController::class, 'takeBack'])->whereUuid('answer');
                Route::get('/month', [FinanceController::class, 'monthPage'])->name('finance.month');
                Route::post('/month/close', [FinanceController::class, 'closeMonth']);
                Route::post('/month/open', [FinanceController::class, 'openMonth']);
                Route::get('/month/file', [FinanceController::class, 'monthFile']);
                Route::get('/month/paper', [FinanceController::class, 'monthPaper']);
            });
            Route::get('/my-share', [SharesController::class, 'mine'])->name('my-share');
            Route::get('/statements/{statement}', [SharesController::class, 'statement'])->whereUuid('statement')->name('statement');
            Route::post('/statements/{statement}/answer', [SharesController::class, 'answer'])->whereUuid('statement');
            Route::get('/income', [IncomeController::class, 'index'])->name('income');
            Route::get('/safe', [IncomeController::class, 'safe'])->name('safe');
            Route::post('/safe', [IncomeController::class, 'move']);
            Route::post('/safe/{move}/undo', [IncomeController::class, 'undo'])->whereUuid('move');
            Route::post('/safe/{move}/seen', [IncomeController::class, 'seen'])->whereUuid('move');
            Route::get('/cash/paper', [IncomeController::class, 'paper']);
            Route::put('/cash/limit', [IncomeController::class, 'limit']);
            Route::get('/cash/{drawer}', [DrawersController::class, 'show'])->whereUuid('drawer')->name('drawer');
            Route::post('/cash/{drawer}/moves', [DrawersController::class, 'move'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/counts', [DrawersController::class, 'count'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/reason', [DrawersController::class, 'explain'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/answer', [DrawersController::class, 'answer'])->whereUuid('drawer');
            Route::get('/bills', [BillsController::class, 'index'])->name('bills');
            Route::put('/bills/settings', [BillsController::class, 'settings']);
            Route::get('/patients/{patient}/bill', [BillsController::class, 'create'])->whereUuid('patient');
            Route::post('/patients/{patient}/bill', [BillsController::class, 'store'])->whereUuid('patient');
            Route::get('/bills/{bill}', [BillsController::class, 'show'])->whereUuid('bill')->name('bill');
            Route::get('/bills/{bill}/paper', [BillsController::class, 'paper'])->whereUuid('bill');
            Route::post('/bills/{bill}/payments', [BillsController::class, 'pay'])->whereUuid('bill');
            Route::post('/bills/{bill}/payments/{payment}/undo', [BillsController::class, 'undo'])->whereUuid(['bill', 'payment']);
            Route::post('/bills/{bill}/cancel', [BillsController::class, 'cancel'])->whereUuid('bill');
            Route::post('/bills/{bill}/send', [BillsController::class, 'send'])->whereUuid('bill');
            Route::post('/bills/{bill}/hand-back', [BillsController::class, 'handBack'])->whereUuid('bill');
            Route::get('/bills/own', [OwnPartController::class, 'index'])->name('own-parts');
            Route::post('/bills/{bill}/own', [OwnPartController::class, 'store'])->whereUuid('bill');
            Route::post('/bills/{bill}/own/back', [OwnPartController::class, 'destroy'])->whereUuid('bill');
            Route::post('/bills/{bill}/answer', [OwnPartController::class, 'answer'])->whereUuid('bill');
            Route::post('/bills/{bill}/pay-link', [BillsController::class, 'payLink'])->whereUuid('bill')->middleware('throttle:60,1');
            Route::post('/bills/{bill}/online/{online}/back', [BillsController::class, 'giveBack'])->whereUuid(['bill', 'online']);
            Route::post('/refunds/{refund}', [BillsController::class, 'answerRefund'])->whereUuid('refund');
            Route::post('/money-changes/{change}/yes', [CentreSettings::class, 'agreeToChange'])->whereUuid('change');
            Route::post('/money-changes/{change}/stop', [CentreSettings::class, 'stopChange'])->whereUuid('change');
            Route::get('/messages', [CentreSettings::class, 'messages'])->name('messages');
            Route::get('/settings', [CentreSettings::class, 'index'])->name('settings');
            Route::get('/integrations', [CentreSettings::class, 'integrations'])->name('integrations');
            Route::put('/settings/connections/{kind}', [CentreSettings::class, 'save'])->whereAlpha('kind');
            Route::post('/settings/connections/{kind}/test', [CentreSettings::class, 'test'])->whereAlpha('kind')->middleware('throttle:10,60');
            Route::post('/settings/connections/{kind}/turn', [CentreSettings::class, 'turn'])->whereAlpha('kind');
            Route::put('/settings/news', [CentreSettings::class, 'news']);
            Route::post('/updates/{update}', VoiceController::class)->where('update', '[a-z-]+')->middleware('throttle:20,1');
            Route::get('/settings/look', [LookController::class, 'index'])->name('look');
            Route::put('/settings/look', [LookController::class, 'update']);
            Route::post('/settings/look/logo', [LookController::class, 'logo'])->middleware('throttle:20,1');
            Route::delete('/settings/look/logo', [LookController::class, 'removeLogo']);
            Route::get('/settings/texts', [TextsController::class, 'index'])->name('texts');
            Route::put('/settings/texts/{key}', [TextsController::class, 'update'])->where('key', '[a-z_]+');
            Route::delete('/settings/texts/{key}', [TextsController::class, 'standard'])->where('key', '[a-z_]+');
            Route::post('/discounts/{discount}', [BillsController::class, 'decide'])->whereUuid('discount');
            Route::get('/prices', [PricesController::class, 'index'])->name('prices');
            Route::post('/prices/services', [PricesController::class, 'store']);
            Route::post('/prices/starter', [PricesController::class, 'starter']);
            Route::post('/prices/raise', [PricesController::class, 'raise']);
            Route::put('/prices/vat', [PricesController::class, 'vat']);
            Route::put('/prices/services/{service}', [PricesController::class, 'update'])->whereUuid('service');
            Route::post('/prices/services/{service}/offer', [PricesController::class, 'offer'])->whereUuid('service');
            Route::post('/prices/services/{service}/price', [PricesController::class, 'set'])->whereUuid('service');
            Route::get('/team', [TeamController::class, 'index'])->name('team');
            Route::get('/package', [PackageController::class, 'index'])->name('package');
            Route::put('/package/account', [PackageController::class, 'details']);
            Route::post('/package/partner', [PackageController::class, 'share']);
            Route::get('/package/invoices/{invoice}', [PackageController::class, 'paper'])->whereUuid('invoice');
            Route::post('/package/{module}/buy', [PackageController::class, 'buy'])->whereAlpha('module');
            Route::post('/package/{module}/stop', [PackageController::class, 'stop'])->whereAlpha('module');
            Route::post('/package/{module}/ask', [PackageController::class, 'wish'])->whereAlpha('module');
            Route::post('/team', [TeamController::class, 'store']);
            Route::put('/team/{member}', [TeamController::class, 'update'])->whereUuid('member');
            Route::post('/team/{member}/invite-again', [TeamController::class, 'inviteAgain'])->whereUuid('member');
            Route::post('/team/{member}/new-password', [TeamController::class, 'newPassword'])->whereUuid('member');
            Route::post('/team/{member}/stop', [TeamController::class, 'stop'])->whereUuid('member');
            Route::post('/team/{member}/let-back-in', [TeamController::class, 'letBackIn'])->whereUuid('member');
        });

        Route::post('/start/employers/{employer}', [StartController::class, 'chooseEmployer'])->whereUuid('employer');

        Route::middleware([CountForUpdates::class, EnterEmployer::class])->whereUuid(['hand', 'group', 'seat', 'fitness', 'account'])->prefix('employer')->name('employer.')->group(function (): void {
            Route::get('/', [EmployerController::class, 'home'])->name('home');
            Route::get('/book', [EmployerController::class, 'book'])->name('book');
            Route::post('/people', [EmployerController::class, 'workers'])->middleware('throttle:20,1');
            Route::post('/people/{hand}/off', [EmployerController::class, 'workerOff']);
            Route::post('/days/{group}/people', [EmployerController::class, 'give'])->middleware('throttle:20,1');
            Route::post('/seats/{seat}/move', [EmployerController::class, 'move'])->middleware('throttle:30,1');
            Route::post('/seats/{seat}/off', [EmployerController::class, 'off']);
            Route::get('/papers', [EmployerController::class, 'papers'])->name('papers');
            Route::get('/papers/{fitness}', [EmployerController::class, 'paper'])->name('paper');
            Route::get('/invoices', [EmployerController::class, 'invoices'])->name('invoices');
            Route::get('/invoices/{account}', [EmployerController::class, 'invoice'])->name('invoice');
        });

        Route::post('/start/ambulances/{service}', [StartController::class, 'chooseAmbulance'])->whereUuid('service');
        Route::get('/start/ambulance-invitations/{door}', [AmbulanceController::class, 'invitation'])->whereUuid('door')->name('ambulance.invitation');
        Route::post('/start/ambulance-invitations/{door}', [AmbulanceController::class, 'join'])->whereUuid('door')->middleware('throttle:20,1');

        Route::middleware(EnterAmbulance::class)->whereUuid(['ride', 'team', 'person'])->prefix('ambulance')->name('ambulance.')->group(function (): void {
            Route::get('/', [AmbulanceController::class, 'home'])->name('home');
            Route::get('/trips/{ride}', [AmbulanceController::class, 'trip'])->name('trip');
            Route::post('/trips/{ride}/take', [AmbulanceController::class, 'take']);
            Route::post('/trips/{ride}/team', [AmbulanceController::class, 'changeTeam']);
            Route::post('/trips/{ride}/no', [AmbulanceController::class, 'no']);
            Route::post('/trips/{ride}/back', [AmbulanceController::class, 'giveBack']);
            Route::post('/trips/{ride}/{step}', [AmbulanceController::class, 'step'])->where('step', 'way|there|left|arrived|handed|say')->name('step');
            Route::get('/teams', [AmbulanceController::class, 'crew'])->name('teams');
            Route::post('/teams', [AmbulanceController::class, 'saveTeam']);
            Route::put('/teams/{team}', [AmbulanceController::class, 'saveTeam']);
            Route::post('/teams/{team}/spot', [AmbulanceController::class, 'spot'])->middleware('throttle:60,1')->name('spot');
            Route::post('/teams/{team}/{to}', [AmbulanceController::class, 'turnTeam'])->where('to', 'on|off|gone')->name('turn');
            Route::post('/people', [AmbulanceController::class, 'invite'])->middleware('throttle:20,1');
            Route::post('/people/{person}/stop', [AmbulanceController::class, 'stopPerson']);
        });

        Route::middleware(EnterAgent::class)->prefix('agent')->name('agent.')->group(function (): void {
            Route::get('/team', [AgentController::class, 'team'])->name('team');
            Route::get('/money', [AgentController::class, 'money'])->name('money');
            Route::post('/money/bank', [AgentController::class, 'bank'])->middleware('throttle:10,1');
        });

        Route::post('/start/partners/{partner}', [StartController::class, 'choosePartner'])->whereUuid('partner');
        Route::middleware(EnterPartner::class)->whereUuid(['partnertalk', 'partnerterm', 'partnerperson'])->prefix('partner')->name('partner.')->group(function (): void {
            Route::get('/', [PartnerController::class, 'home'])->name('home');
            Route::get('/talks', [PartnerController::class, 'talks'])->name('talks');
            Route::post('/talks', [PartnerController::class, 'addTalk'])->middleware('throttle:60,1')->name('talks.add');
            Route::put('/talks/{partnertalk}', [PartnerController::class, 'moveTalk'])->name('talks.move');
            Route::delete('/talks/{partnertalk}', [PartnerController::class, 'dropTalk'])->name('talks.drop');
            Route::get('/money', [PartnerController::class, 'money'])->name('money');
            Route::post('/money/{partnerterm}', [PartnerController::class, 'answer']);
            Route::get('/people', [PartnerController::class, 'people'])->name('people');
            Route::post('/people', [PartnerController::class, 'invite'])->middleware('throttle:20,1');
            Route::post('/people/{partnerperson}/stop', [PartnerController::class, 'stop']);
        });

        Route::post('/start/vendors/{vendor}', [StartController::class, 'chooseVendor'])->whereUuid('vendor');

        Route::middleware([CountForUpdates::class, EnterVendor::class])->prefix('vendor')->name('vendor.')->group(function (): void {
            Route::get('/', [ShopController::class, 'home'])->name('home');
            Route::get('/help/ask', [AskController::class, 'vendor'])->middleware('throttle:60,1');
            Route::get('/help', [VendorHelp::class, 'index'])->name('help');
            Route::post('/help', [VendorHelp::class, 'store'])->middleware('throttle:help');
            Route::get('/help/{help}', [VendorHelp::class, 'show'])->whereUuid('help')->name('help.show');
            Route::post('/help/{help}', [VendorHelp::class, 'reply'])->whereUuid('help')->middleware('throttle:help');
            Route::post('/help/{help}/done', [VendorHelp::class, 'finish'])->whereUuid('help');
            Route::get('/company', [ShopController::class, 'company'])->name('company');
            Route::put('/company', [ShopController::class, 'saveCompany']);
            Route::put('/pace', [ShopController::class, 'pace']);
            Route::get('/package', [VendorPackageController::class, 'index'])->name('package');
            Route::put('/package', [VendorPackageController::class, 'address']);
            Route::get('/package/invoices/{invoice}', [VendorPackageController::class, 'paper'])->whereUuid('invoice');
            Route::get('/licences', [ShopController::class, 'licences'])->name('licences');
            Route::post('/licences', [ShopController::class, 'addLicence'])->middleware('throttle:papers');
            Route::get('/licences/{licence}/picture', [ShopController::class, 'licencePicture'])->whereUuid('licence');
            Route::get('/team', [ShopController::class, 'team'])->name('team');
            Route::post('/team', [ShopController::class, 'invite'])->middleware('throttle:30,1');
            Route::post('/team/{member}/stop', [ShopController::class, 'stop'])->whereUuid('member');
            Route::get('/orders', [VendorOrders::class, 'index'])->name('orders');
            Route::get('/orders/{order}', [VendorOrders::class, 'show'])->whereUuid('order')->name('order');
            Route::whereUuid(['order', 'return'])->prefix('/orders/{order}')->name('order.')->group(function (): void {
                foreach (['accept', 'refuse', 'send', 'money', 'stop', 'pass', 'hand'] as $step) {
                    Route::post("/{$step}", [VendorOrders::class, $step])->name($step);
                }

                Route::post('/back/{return}/answer', [VendorOrders::class, 'answerReturn'])->name('back');
                Route::post('/back/{return}/settle', [VendorOrders::class, 'settle'])->name('settle');
            });
            Route::get('/deliveries', [DeliveriesController::class, 'index'])->name('deliveries');
            Route::whereUuid(['order', 'delivery', 'crew', 'job'])->prefix('/deliveries')->name('deliveries.')->group(function (): void {
                Route::post('/orders/{order}/plan', [DeliveriesController::class, 'plan'])->name('plan');
                Route::get('/orders/{order}/label', [DeliveriesController::class, 'label'])->name('label');
                Route::post('/{delivery}/solved', [DeliveriesController::class, 'solved'])->name('solved');
                Route::get('/{delivery}/photo', [DeliveriesController::class, 'photo'])->name('photo');
                Route::post('/crew', [DeliveriesController::class, 'invite'])->middleware('throttle:30,1')->name('invite');
                Route::post('/crew/{crew}/stop', [DeliveriesController::class, 'stop'])->name('stop');
                Route::post('/crew/{crew}/cash', [DeliveriesController::class, 'cash'])->name('cash');
                Route::post('/machines/{job}/plan', [DeliveriesController::class, 'planJob'])->name('machine');
                Route::get('/machines/{job}', [DeliveriesController::class, 'certificate'])->name('certificate');
                Route::get('/machines/{job}/photo', [DeliveriesController::class, 'machinePhoto'])->name('machine.photo');
            });
            Route::get('/service', [ServiceController::class, 'index'])->name('service');
            Route::whereUuid(['job', 'loan', 'own'])->whereIn('way', ['out', 'back'])->prefix('/service')->name('service.')->group(function (): void {
                Route::post('/own', [ServiceController::class, 'addMachine'])->name('own');
                Route::put('/own/{own}', [ServiceController::class, 'changeMachine'])->name('own.change');
                Route::post('/loans/{loan}/plan', [ServiceController::class, 'planLoan'])->name('loan.plan');
                Route::post('/loans/{loan}/longer', [ServiceController::class, 'longer'])->name('loan.longer');
                Route::post('/loans/{loan}/end', [ServiceController::class, 'endLoan'])->name('loan.end');
                Route::post('/loans/{loan}/lost', [ServiceController::class, 'lost'])->name('loan.lost');
                Route::get('/loans/{loan}/{way}/photo', [ServiceController::class, 'loanPhoto'])->name('loan.photo');
                Route::get('/{job}', [ServiceController::class, 'paper'])->name('paper');
                Route::get('/{job}/photo', [ServiceController::class, 'photo'])->name('photo');

                foreach (['price', 'refuse', 'plan', 'solved', 'offer'] as $step) {
                    Route::post("/{job}/{$step}", [ServiceController::class, $step])->name($step);
                }
            });
            Route::get('/returns', [ReturnsController::class, 'index'])->name('back');
            Route::whereUuid('return')->prefix('/returns/{return}')->name('back.')->group(function (): void {
                Route::get('/photo', [ReturnsController::class, 'photo'])->name('photo');

                foreach (['answer', 'plan', 'here', 'look', 'settle'] as $step) {
                    Route::post("/{$step}", [ReturnsController::class, $step])->name($step);
                }
            });
            Route::get('/quotes', [VendorQuotes::class, 'index'])->name('quotes');
            Route::put('/quotes/discount', [VendorQuotes::class, 'discount'])->name('quotes.discount');
            Route::whereUuid('quote')->prefix('/quotes/{quote}')->name('quotes.')->group(function (): void {
                Route::get('/', [VendorQuotes::class, 'show'])->name('show');

                foreach (['answer', 'release', 'decline', 'give'] as $step) {
                    Route::post("/{$step}", [VendorQuotes::class, $step])->name($step);
                }
            });
            Route::get('/branches', [BranchesController::class, 'index'])->name('branches');
            Route::post('/branches', [BranchesController::class, 'store']);
            Route::put('/branches/hours', [BranchesController::class, 'hours']);
            Route::get('/branches/{branch}', [BranchesController::class, 'show'])->whereUuid('branch')->name('branch');
            Route::get('/branches/{branch}/aims', [BranchesController::class, 'aims'])->whereUuid('branch')->name('branch.aims');
            Route::post('/branches/{branch}/aims', [BranchesController::class, 'setAims'])->whereUuid('branch');
            Route::whereUuid(['branch', 'stock'])->prefix('/branches/{branch}')->name('branch.')->group(function (): void {
                Route::put('/', [BranchesController::class, 'update'])->name('update');
                Route::post('/turn', [BranchesController::class, 'turn'])->name('turn');
                Route::post('/stock', [BranchesController::class, 'add'])->name('add');
                Route::post('/stock/{stock}/count', [BranchesController::class, 'count'])->name('count');
                Route::post('/stock/{stock}/bring', [BranchesController::class, 'bring'])->name('bring');
            });
            Route::get('/used', [UsedGoodsController::class, 'index'])->name('used');
            Route::post('/used/{usedgoods}/seen', [UsedGoodsController::class, 'seen'])->whereUuid('usedgoods');
            Route::get('/recalls', [RecallsController::class, 'index'])->name('recalls');
            Route::post('/recalls', [RecallsController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/money', [VendorMoneyController::class, 'show'])->name('money');
            Route::put('/money', [VendorMoneyController::class, 'ways']);
            Route::post('/money/account', [VendorMoneyController::class, 'newAccount'])->middleware('throttle:10,1');
            Route::post('/money/account/{account}/yes', [VendorMoneyController::class, 'agree'])->whereUuid('account');
            Route::post('/money/account/{account}/stop', [VendorMoneyController::class, 'stop'])->whereUuid('account');
            Route::get('/products', [ProductsController::class, 'index'])->name('products');
            Route::get('/products/new', [ProductsController::class, 'create']);
            Route::post('/products', [ProductsController::class, 'store'])->middleware('throttle:shop-photos');
            Route::whereUuid(['product', 'photo'])->prefix('/products/{product}')->group(function (): void {
                Route::get('/', [ProductsController::class, 'show'])->name('product');
                Route::get('/edit', [ProductsController::class, 'edit']);
                Route::put('/', [ProductsController::class, 'update']);
                Route::put('/offer', [ProductsController::class, 'offer']);
                Route::post('/photos', [ProductsController::class, 'photo'])->middleware('throttle:shop-photos');
                Route::match(['put', 'delete'], '/photos/{photo}', [ProductsController::class, 'movePhoto']);
                Route::post('/send', [ProductsController::class, 'send']);
                Route::post('/turn', [ProductsController::class, 'turn']);
            });
        });

        Route::middleware(EnterHq::class)->prefix('hq')->name('hq.')->group(function (): void {
            Route::get('/', [CentresController::class, 'index'])->name('centres');
            Route::post('/centres', [CentresController::class, 'store']);
            Route::get('/results', [ResultWatchController::class, 'index'])->name('results');
            Route::post('/results', [ResultWatchController::class, 'store']);
            Route::whereUuid(['hospital', 'promise', 'supporttime'])->prefix('/hospitals')->group(function (): void {
                Route::get('/', [HospitalCareController::class, 'index'])->name('hospitals');
                Route::post('/times', [HospitalCareController::class, 'time']);
                Route::post('/times/{supporttime}/off', [HospitalCareController::class, 'timeOff']);
                Route::post('/promises/{promise}', [HospitalCareController::class, 'finish']);
                Route::get('/{hospital}', [HospitalCareController::class, 'show'])->name('hospital');
                Route::post('/{hospital}/care', [HospitalCareController::class, 'care']);
                Route::post('/{hospital}/talks', [HospitalCareController::class, 'talk']);
            });
            Route::get('/ward-by-ward', [WardByWardController::class, 'index'])->name('ward-by-ward');
            Route::whereUuid('lead')->prefix('/leads')->group(function (): void {
                Route::get('/', [LeadsController::class, 'index'])->name('leads');
                Route::post('/', [LeadsController::class, 'store'])->middleware('throttle:60,1');
                Route::put('/times', [LeadsController::class, 'times']);
                Route::get('/{lead}', [LeadsController::class, 'show'])->name('lead');
                Route::post('/{lead}/note', [LeadsController::class, 'note'])->middleware('throttle:60,1');
                Route::post('/{lead}/mine', [LeadsController::class, 'mine']);
                Route::post('/{lead}/move', [LeadsController::class, 'move']);
                Route::post('/{lead}/order', [LeadsController::class, 'order']);
            });
            Route::whereUuid('askanswer')->prefix('/questions')->group(function (): void {
                Route::get('/', [QuestionsController::class, 'index'])->name('questions');
                Route::post('/answers', [QuestionsController::class, 'write']);
                Route::post('/answers/{askanswer}', [QuestionsController::class, 'decide']);
                Route::post('/forget', [QuestionsController::class, 'forget']);
            });
            Route::prefix('/share-library')->group(function (): void {
                Route::get('/', [ShareLibraryController::class, 'index'])->name('share');
                Route::post('/', [ShareLibraryController::class, 'store'])->middleware('throttle:60,1');
                Route::post('/waiting/{sharepost}', [ShareLibraryController::class, 'decide'])->whereUuid('sharepost');
                Route::post('/{post}/turn', [ShareLibraryController::class, 'turn'])->where('post', '[a-z0-9-]{3,40}');
            });
            Route::whereUuid(['agent', 'agentplan', 'centre'])->prefix('/agents')->group(function (): void {
                Route::get('/', [AgentsController::class, 'index'])->name('agents');
                Route::post('/plans', [AgentsController::class, 'propose']);
                Route::post('/plans/{agentplan}/agree', [AgentsController::class, 'agree']);
                Route::post('/plans/{agentplan}/off', [AgentsController::class, 'drop']);
                Route::post('/papers', [AgentsController::class, 'papers'])->middleware('throttle:6,1');
                Route::post('/papers/paid', [AgentsController::class, 'paid']);
                Route::get('/{agent}', [AgentsController::class, 'show'])->name('agent');
                Route::post('/{agent}/paper', [AgentsController::class, 'paper']);
                Route::post('/{agent}/stop', [AgentsController::class, 'stop']);
                Route::post('/{agent}/centres/{centre}/end', [AgentsController::class, 'endCentre']);
            });

            Route::whereUuid(['partner', 'partnerterm', 'partnerpaper', 'partnerperson', 'centre'])->prefix('/partners')->group(function (): void {
                Route::get('/', [PartnersController::class, 'index'])->name('partners');
                Route::post('/', [PartnersController::class, 'store'])->middleware('throttle:30,1');
                Route::get('/{partner}', [PartnersController::class, 'show'])->name('partner');
                Route::post('/{partner}/terms', [PartnersController::class, 'propose']);
                Route::post('/{partner}/terms/{partnerterm}/agree', [PartnersController::class, 'second']);
                Route::post('/{partner}/terms/{partnerterm}/off', [PartnersController::class, 'drop']);
                Route::post('/{partner}/centres/{centre}/end', [PartnersController::class, 'endCentre']);
                Route::post('/{partner}/papers', [PartnersController::class, 'paper']);
                Route::post('/{partner}/papers/{partnerpaper}/paid', [PartnersController::class, 'paid']);
                Route::post('/{partner}/people', [PartnersController::class, 'invite'])->middleware('throttle:20,1');
                Route::post('/{partner}/people/{partnerperson}/stop', [PartnersController::class, 'stopPerson']);
                Route::post('/{partner}/end', [PartnersController::class, 'end']);
            });
            Route::get('/hospital-app', [HospitalAppController::class, 'index'])->name('hospital-app');
            Route::post('/hospital-app', [HospitalAppController::class, 'store']);
            Route::get('/test-words', [TestWordsController::class, 'index'])->name('test-words');
            Route::post('/test-words/readers', [TestWordsController::class, 'invite'])->middleware('throttle:30,1');
            Route::post('/test-words/readers/{reader}/stop', [TestWordsController::class, 'stop'])->whereUuid('reader');
            Route::post('/test-words/{text}', [TestWordsController::class, 'write'])->where('text', '[a-z0-9-]{2,40}');
            Route::post('/test-words/{text}/back', [TestWordsController::class, 'back'])->where('text', '[a-z0-9-]{2,40}');
            Route::get('/words/{lang?}', [WordsController::class, 'index'])->whereAlpha('lang')->name('words');
            Route::post('/words', [WordsController::class, 'language'])->middleware('throttle:10,1');
            Route::whereAlpha('lang')->prefix('/words/{lang}')->group(function (): void {
                Route::get('/trials', [WordsController::class, 'trials'])->name('words.trials');
                Route::post('/off', [WordsController::class, 'languageOff']);
                Route::get('/table', [WordsController::class, 'table']);
                Route::post('/table', [WordsController::class, 'import'])->middleware('throttle:20,1');
                Route::where(['word' => 'w[0-9a-f]{15}'])->group(function (): void {
                    Route::put('/{word}', [WordsController::class, 'write']);
                    Route::post('/{word}/check', [WordsController::class, 'check']);
                    Route::post('/{word}/try', [WordsController::class, 'try'])->middleware('throttle:120,1');
                    Route::post('/{word}/back', [WordsController::class, 'back']);
                });
            });
            Route::get('/training/results', [TeachingController::class, 'index'])->name('teaching');
            Route::post('/training/results', [TeachingController::class, 'news'])->middleware('throttle:30,1');
            Route::get('/training', [TrainingController::class, 'index'])->name('training');
            Route::post('/training', [TrainingController::class, 'store'])->middleware('throttle:30,1');
            Route::get('/training/{training}', [TrainingController::class, 'show'])->whereUuid('training')->name('training.show');
            Route::post('/training/{training}/move', [TrainingController::class, 'move'])->whereUuid('training');
            Route::post('/training/{training}/off', [TrainingController::class, 'off'])->whereUuid('training');
            Route::post('/training/{training}/finish', [TrainingController::class, 'finish'])->whereUuid('training');
            Route::get('/fixes', [FixesController::class, 'index'])->name('fixes');
            Route::post('/fixes', [FixesController::class, 'store'])->middleware('throttle:30,1');
            Route::put('/fixes/{fix}', [FixesController::class, 'update'])->whereUuid('fix');
            Route::post('/fixes/{fix}/end', [FixesController::class, 'end'])->whereUuid('fix');
            Route::post('/fixes/{fix}/again', [FixesController::class, 'again'])->whereUuid('fix');
            Route::post('/help/{help}/fix', [FixesController::class, 'link'])->whereUuid('help');
            Route::get('/starts', [StartsController::class, 'index'])->name('starts');
            Route::post('/starts/{centre}', [StartsController::class, 'note'])->whereUuid('centre');
            Route::post('/centres/{centre}/invite-again', [CentresController::class, 'inviteAgain'])->whereUuid('centre');
            Route::get('/centres/{centre}', [InvoicesController::class, 'centre'])->whereUuid('centre')->name('centre');
            Route::put('/centres/{centre}/terms', [InvoicesController::class, 'terms'])->whereUuid('centre');
            Route::put('/centres/{centre}/more-time', [InvoicesController::class, 'moreTime'])->whereUuid('centre');
            Route::put('/centres/{centre}/package', [InvoicesController::class, 'package'])->whereUuid('centre');
            Route::get('/packages', [PackagesController::class, 'index'])->name('packages');
            Route::post('/packages/prices', [PackagesController::class, 'price']);
            Route::put('/packages/{package}/modules', [PackagesController::class, 'modules']);
            Route::put('/packages/{package}/words', [PackagesController::class, 'words'])->where('package', '[a-z-]+');
            Route::delete('/packages/{package}/words', [PackagesController::class, 'standardWords'])->where('package', '[a-z-]+');
            Route::get('/website', [WebsiteController::class, 'index'])->name('website');
            Route::put('/website', [WebsiteController::class, 'save'])->middleware('throttle:60,1');
            Route::post('/website/ask', [WebsiteController::class, 'ask']);
            Route::post('/website/take-back', [WebsiteController::class, 'takeBack']);
            Route::post('/website/decide', [WebsiteController::class, 'decide']);
            Route::post('/website/pictures', [WebsiteController::class, 'picture'])->middleware('throttle:20,1');
            Route::post('/website/versions/{version}', [WebsiteController::class, 'bringBack'])->whereUuid('version');
            Route::delete('/website', [WebsiteController::class, 'throwAway']);
            Route::get('/news', [NewsController::class, 'index'])->name('news');
            Route::post('/news', [NewsController::class, 'begin'])->middleware('throttle:60,1');
            Route::prefix('/news/{piece}')->whereUuid('piece')->group(function (): void {
                Route::get('/', [NewsController::class, 'show'])->name('news.one');
                Route::put('/', [NewsController::class, 'save'])->middleware('throttle:60,1');
                Route::delete('/', [NewsController::class, 'throwAway']);
                Route::post('/ask', [NewsController::class, 'ask']);
                Route::post('/take-back', [NewsController::class, 'takeBack']);
                Route::post('/decide', [NewsController::class, 'decide']);
                Route::post('/picture', [NewsController::class, 'picture'])->middleware('throttle:20,1');
            });
            Route::get('/invoices', [InvoicesController::class, 'index'])->name('invoices');
            Route::post('/invoices', [InvoicesController::class, 'make']);
            Route::put('/invoices/company', [InvoicesController::class, 'company']);
            Route::get('/invoices/{invoice}', [InvoicesController::class, 'show'])->whereUuid('invoice')->name('invoice');
            Route::get('/invoices/{invoice}/paper', [InvoicesController::class, 'paper'])->whereUuid('invoice');
            Route::post('/invoices/{invoice}/payments', [InvoicesController::class, 'pay'])->whereUuid('invoice');
            Route::post('/invoices/{invoice}/payments/{payment}/undo', [InvoicesController::class, 'undo'])->whereUuid(['invoice', 'payment']);
            Route::get('/invoices/vendors/{vendor}', [InvoicesController::class, 'vendor'])->whereUuid('vendor')->name('invoices.vendor');
            Route::put('/invoices/vendors/{vendor}', [InvoicesController::class, 'vendorTerms'])->whereUuid('vendor');
            Route::get('/on-call', [OnCallController::class, 'index'])->name('on-call');
            Route::post('/on-call/test', [OnCallController::class, 'test'])->middleware('throttle:5,10');
            Route::put('/on-call/weeks/{week}', [OnCallController::class, 'plan'])->where('week', '\d{4}-\d{2}-\d{2}');
            Route::whereUuid('alarm')->prefix('/on-call/{alarm}')->group(function (): void {
                Route::post('/take', [OnCallController::class, 'take']);
                Route::post('/note', [OnCallController::class, 'note'])->middleware('throttle:30,1');
                Route::post('/explain', [OnCallController::class, 'explain']);
                Route::post('/over', [OnCallController::class, 'over']);
            });
            Route::get('/countries', [CountriesController::class, 'index'])->name('countries');
            Route::post('/countries', [CountriesController::class, 'store'])->middleware('throttle:10,1');
            Route::get('/countries/{land}', [CountriesController::class, 'show'])->where('land', '[A-Z]{2}')->name('country');
            Route::get('/countries/{land}/questions/{who}', [CountriesController::class, 'paper'])->where('land', '[A-Z]{2}')->whereAlpha('who');
            Route::where(['land' => '[A-Z]{2}'])->whereUuid('countryform')->prefix('/countries/{land}/forms')->group(function (): void {
                Route::get('/', [CountryFormsController::class, 'index'])->name('country.forms');
                Route::post('/', [CountryFormsController::class, 'store'])->middleware('throttle:30,1');
                Route::post('/pilot', [CountryFormsController::class, 'pilot']);
                Route::post('/{countryform}/check', [CountryFormsController::class, 'check']);
                Route::post('/{countryform}/off', [CountryFormsController::class, 'off']);
            });
            Route::where(['land' => '[A-Z]{2}', 'step' => 'check|off'])->whereUuid(['countryway', 'taxchange'])->prefix('/countries/{land}/money')->group(function (): void {
                Route::get('/', [CountryMoneyController::class, 'index'])->name('country.money');
                Route::post('/tax', [CountryMoneyController::class, 'tax'])->middleware('throttle:30,1');
                Route::post('/tax/{taxchange}/{step}', [CountryMoneyController::class, 'taxStep']);
                Route::post('/ways', [CountryMoneyController::class, 'way'])->middleware('throttle:30,1');
                Route::post('/ways/{countryway}/check', [CountryMoneyController::class, 'wayCheck']);
                Route::post('/ways/{countryway}/off', [CountryMoneyController::class, 'wayOff']);
                Route::post('/vendor', [CountryMoneyController::class, 'vendor']);
                Route::post('/vendor/{item}', [CountryMoneyController::class, 'vendorSay'])->whereAlpha('item')->middleware('throttle:60,1');
            });
            Route::where(['land' => '[A-Z]{2}'])->whereUuid('countrytest')->prefix('/countries/{land}/tests')->group(function (): void {
                Route::get('/', [CountryTestsController::class, 'index'])->name('country.tests');
                Route::post('/', [CountryTestsController::class, 'store'])->middleware('throttle:60,1');
                Route::post('/{countrytest}/check', [CountryTestsController::class, 'check']);
                Route::post('/{countrytest}/off', [CountryTestsController::class, 'off']);
            });
            Route::where(['land' => '[A-Z]{2}', 'step' => 'check|off'])->whereUuid(['dataplace', 'countrypack'])->prefix('/countries/{land}/cell')->group(function (): void {
                Route::get('/', [CountryCellController::class, 'index'])->name('country.cell');
                Route::post('/places', [CountryCellController::class, 'place'])->middleware('throttle:60,1');
                Route::post('/places/{dataplace}/{step}', [CountryCellController::class, 'placeStep']);
                Route::post('/packs', [CountryCellController::class, 'fetch'])->middleware('throttle:10,1');
                Route::post('/packs/{countrypack}/{step}', [CountryCellController::class, 'packStep']);
            });
            Route::post('/countries/{land}/free-days', [CountriesController::class, 'freeDay'])->where('land', '[A-Z]{2}')->middleware('throttle:30,1');
            Route::post('/countries/{land}/free-days/{freeday}/{step}', [CountriesController::class, 'freeDayStep'])->where(['land' => '[A-Z]{2}', 'step' => 'check|off'])->whereUuid('freeday');
            Route::post('/countries/{land}/{point}', [CountriesController::class, 'say'])->where('land', '[A-Z]{2}')->whereAlpha('point')->middleware('throttle:60,1');
            Route::get('/room', [HqRoomController::class, 'index'])->name('room');
            Route::post('/room', [HqRoomController::class, 'store'])->middleware('throttle:60,1');
            Route::post('/room/limit', [CostController::class, 'limit'])->middleware('throttle:60,1');
            Route::post('/room/charges', [CostController::class, 'charge'])->middleware('throttle:60,1');
            Route::post('/room/charges/{charge}/back', [CostController::class, 'takeBack'])->whereNumber('charge')->middleware('throttle:60,1');
            Route::whereUuid('cellplan')->prefix('/cell-plans')->group(function (): void {
                Route::get('/', [CellPlanController::class, 'index'])->name('cell-plans');
                Route::post('/', [CellPlanController::class, 'store'])->middleware('throttle:20,1');
                Route::post('/{cellplan}/allow', [CellPlanController::class, 'allowed'])->middleware('throttle:20,1');
                Route::post('/{cellplan}/code', [CellPlanController::class, 'again'])->middleware('throttle:20,1');
                Route::post('/{cellplan}/drop', [CellPlanController::class, 'drop']);
            });
            Route::get('/cells/{cell}/setup', [CellSetupController::class, 'show'])->where('cell', '[a-z0-9-]{2,30}')->name('cells.setup');
            Route::post('/cells/{cell}/setup', [CellSetupController::class, 'mark'])->where('cell', '[a-z0-9-]{2,30}')->middleware('throttle:60,1');
            Route::get('/second-site', [SecondSiteController::class, 'index'])->name('second-site');
            Route::post('/second-site/practice', [SecondSiteController::class, 'practised'])->middleware('throttle:20,1');
            Route::get('/cells', [CellsController::class, 'index'])->name('cells');
            Route::post('/cells', [CellsController::class, 'store'])->middleware('throttle:10,1');
            Route::post('/cells/group', [CellsController::class, 'group'])->middleware('throttle:10,1');
            Route::post('/cells/{cell}/remove', [CellsController::class, 'remove'])->where('cell', '[a-z0-9-]{2,30}');
            Route::get('/first-orders', [FirstOrdersController::class, 'index'])->name('first-orders');
            Route::post('/first-orders/{vendor}', [FirstOrdersController::class, 'trial'])->whereUuid('vendor');
            Route::get('/invoices/check', [InvoicesController::class, 'check'])->name('money');
            Route::get('/invoices/check/file', [InvoicesController::class, 'file']);
            Route::post('/invoices/{invoice}/back', [InvoicesController::class, 'giveBack'])->whereUuid('invoice');
            Route::post('/invoices/{invoice}/credit', [InvoicesController::class, 'credit'])->whereUuid('invoice');
            Route::get('/messages', [HqSettings::class, 'messages'])->name('messages');
            Route::get('/claims-live', [ClaimStartsController::class, 'index'])->name('claims-live');
            Route::post('/claims-live/limits', [ClaimStartsController::class, 'limit'])->middleware('throttle:60,1');

            foreach (['open', 'stop', 'count'] as $what) {
                Route::post("/claims-live/{centre}/{$what}", [ClaimStartsController::class, $what])->whereUuid('centre')->middleware('throttle:60,1');
            }

            Route::get('/claims-links', ClaimLinksController::class)->name('claims-links');
            Route::prefix('/switch-trial')->group(function (): void {
                Route::get('/', [SwitchTrialController::class, 'index'])->name('switch-trial');
                Route::post('/', [SwitchTrialController::class, 'run'])->middleware('throttle:20,1');
                Route::get('/{trial}/paper', [SwitchTrialController::class, 'paper'])->whereUuid('trial');
                Route::post('/certificates', [SwitchTrialController::class, 'certify']);
                Route::post('/certificates/{certificate}/stop', [SwitchTrialController::class, 'stop'])->whereUuid('certificate');
                Route::post('/aids', [SwitchTrialController::class, 'open']);
                Route::post('/aids/{aid}/stop', [SwitchTrialController::class, 'shut'])->whereUuid('aid');
            });
            Route::get('/exchange', HqExchange::class)->name('exchange');
            Route::get('/settings', [HqSettings::class, 'index'])->name('settings');
            Route::get('/integrations', [HqSettings::class, 'integrations'])->name('integrations');
            Route::get('/apps', [AppsController::class, 'index'])->name('apps');
            Route::post('/apps/contact', [AppsController::class, 'contact']);
            Route::post('/apps/{app}', [AppsController::class, 'save'])->whereIn('app', ['patient', 'care', 'delivery']);
            Route::put('/settings/connections/{kind}', [HqSettings::class, 'save'])->whereAlpha('kind');
            Route::post('/settings/connections/{kind}/test', [HqSettings::class, 'test'])->whereAlpha('kind')->middleware('throttle:10,60');
            Route::post('/settings/connections/{kind}/turn', [HqSettings::class, 'turn'])->whereAlpha('kind');
            Route::post('/settings/connections/{kind}/share', [HqSettings::class, 'share'])->whereAlpha('kind');
            Route::get('/settings/levels', [LevelsController::class, 'index'])->name('levels');
            Route::post('/settings/levels', [LevelsController::class, 'approve']);
            Route::post('/settings/levels/test', [LevelsController::class, 'test']);
            Route::post('/settings/levels/stop', [LevelsController::class, 'stop']);
            Route::whereUuid(['safetyreview', 'reviewpoint'])->prefix('/safety-review')->group(function (): void {
                Route::get('/', [SafetyReviewController::class, 'index'])->name('safety-review');
                Route::post('/', [SafetyReviewController::class, 'invite'])->middleware('throttle:20,1');
                Route::post('/points', [SafetyReviewController::class, 'found'])->middleware('throttle:60,1');
                Route::post('/points/{reviewpoint}/{step}', [SafetyReviewController::class, 'step'])->where('step', 'fixed|keep|judge')->middleware('throttle:60,1');
                Route::post('/{safetyreview}/stop', [SafetyReviewController::class, 'stop']);
            });
            Route::get('/launch', [LaunchController::class, 'index'])->name('launch');
            Route::post('/launch/checks/{check}', [LaunchController::class, 'check'])->whereAlpha('check');
            Route::post('/launch/{door}/yes', [LaunchController::class, 'yes'])->whereIn('door', ['pilot', 'web', 'apps'])->middleware('throttle:10,1');
            Route::post('/launch/{door}/stop', [LaunchController::class, 'stop'])->whereIn('door', ['pilot', 'web', 'apps'])->middleware('throttle:10,1');
            Route::get('/help', [HqHelp::class, 'index'])->name('help');
            Route::get('/help/{help}', [HqHelp::class, 'show'])->whereUuid('help')->name('help.show');
            Route::post('/help/{help}/answer', [HqHelp::class, 'answer'])->whereUuid('help');
            Route::post('/help/{help}/look', [HqHelp::class, 'askLook'])->whereUuid('help');
            Route::get('/help/looks/{look}/{area}', [HqHelp::class, 'look'])->whereUuid('look')->whereAlpha('area');
            Route::post('/help/looks/{look}/leave', [HqHelp::class, 'leave'])->whereUuid('look');
            Route::get('/store', [HqStore::class, 'index'])->name('store');
            Route::get('/store/vendors/{vendor}', [HqStore::class, 'vendor'])->whereUuid('vendor')->name('vendor');
            Route::put('/store/vendors/{vendor}/checks', [HqStore::class, 'check'])->whereUuid('vendor');
            Route::post('/store/vendors/{vendor}/answer', [HqStore::class, 'decide'])->whereUuid('vendor');
            Route::get('/store/licences/{licence}/picture', [HqStore::class, 'licencePicture'])->whereUuid('licence');
            Route::post('/store/licences/{licence}/answer', [HqStore::class, 'licence'])->whereUuid('licence');
            Route::get('/store/products/{product}', [HqStore::class, 'product'])->whereUuid('product')->name('product');
            Route::post('/store/products/{product}/answer', [HqStore::class, 'decideProduct'])->whereUuid('product');
            Route::get('/safety', [HqSafety::class, 'index'])->name('safety');
            Route::post('/safety', [HqSafety::class, 'tell'])->middleware('throttle:10,1');
            Route::post('/safety/recall', [HqSafety::class, 'recall'])->middleware('throttle:10,1');
            Route::get('/protection', [ProtectionController::class, 'index'])->name('protection');
            Route::post('/protection', [ProtectionController::class, 'write'])->middleware('throttle:10,1');
            Route::post('/protection/drills', [ProtectionController::class, 'drill'])->middleware('throttle:10,1');
            Route::post('/protection/people/{member}/end', [ProtectionController::class, 'end'])->whereUuid('member')->middleware('throttle:10,1');
            Route::post('/protection/{breach}/{step}', [ProtectionController::class, 'step'])->whereUuid('breach')->whereAlpha('step')->middleware('throttle:30,1');
            Route::get('/trends', [TrendsController::class, 'index'])->name('trends');
            Route::get('/trends/hospitals', [TrendsController::class, 'hospitals'])->name('trends.hospitals');
            Route::get('/updates', [UpdatesController::class, 'index'])->name('updates');
            Route::post('/updates/check', [UpdatesController::class, 'check'])->middleware('throttle:10,1');
            Route::where(['update' => '[a-z-]+'])->prefix('/updates/{update}')->group(function (): void {
                Route::get('/', [UpdatesController::class, 'show'])->name('update');
                Route::post('/start', [UpdatesController::class, 'start']);
                Route::post('/next', [UpdatesController::class, 'next']);
                Route::post('/pause', [UpdatesController::class, 'pause']);
                Route::post('/go-on', [UpdatesController::class, 'goOn']);
                Route::post('/back', [UpdatesController::class, 'back']);
            });
            Route::get('/late', [LateOrdersController::class, 'index'])->name('late');
            Route::whereUuid('order')->prefix('/late/{order}')->group(function (): void {
                Route::get('/', [LateOrdersController::class, 'show'])->name('late.order');
                Route::post('/note', [LateOrdersController::class, 'note']);
                Route::post('/branch', [LateOrdersController::class, 'branch']);
                Route::post('/offer', [LateOrdersController::class, 'offer'])->middleware('throttle:30,1');
            });
            Route::get('/store/disputes/{return}', [DisputesController::class, 'show'])->whereUuid('return')->name('dispute');
            Route::post('/store/disputes/{return}', [DisputesController::class, 'judge'])->whereUuid('return');
            Route::whereUuid('starterset')->prefix('/lessons')->group(function (): void {
                Route::get('/', [LessonsController::class, 'index'])->name('lessons');
                Route::post('/', [LessonsController::class, 'make'])->middleware('throttle:20,1');

                foreach (['agree', 'off'] as $what) {
                    Route::post("/{starterset}/{$what}", [LessonsController::class, $what])->middleware('throttle:60,1');
                }
            });
            Route::whereUuid('libraryitem')->prefix('/library')->group(function (): void {
                Route::get('/', [LibraryDeskController::class, 'index'])->name('library');

                foreach (['read', 'doctor', 'off'] as $what) {
                    Route::post("/{libraryitem}/{$what}", [LibraryDeskController::class, $what])->middleware('throttle:60,1');
                }
            });
            Route::get('/own-starts', [OwnStartsController::class, 'index'])->name('own-starts');
            Route::post('/own-starts/rules', [OwnStartsController::class, 'rules'])->middleware('throttle:20,1');
            Route::get('/requests', [RequestsController::class, 'index'])->name('requests');
            Route::get('/requests/{join}', [RequestsController::class, 'show'])->whereUuid('join')->name('request');
            Route::put('/requests/{join}/checks', [RequestsController::class, 'check'])->whereUuid('join');
            Route::post('/requests/{join}/approve', [RequestsController::class, 'approve'])->whereUuid('join');
            Route::post('/requests/{join}/refuse', [RequestsController::class, 'refuse'])->whereUuid('join');
        });
    });
});

Route::middleware(EnsureDemoIsOn::class)->prefix('demo')->name('demo.')->group(function (): void {
    Route::get('/pay/{reference}', [TestPayController::class, 'show'])->whereUuid('reference')->name('pay');
    Route::post('/pay/{reference}', [TestPayController::class, 'finish'])->whereUuid('reference');
    Route::get('/', [DemoController::class, 'start'])->name('start');
    Route::get('/{screen}', [DemoController::class, 'show'])->name('show');
});
