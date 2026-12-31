<?php

declare(strict_types=1);

use App\Exchange\ExchangeRules;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\BillsController;
use App\Http\Controllers\Api\BuyingController;
use App\Http\Controllers\Api\CallHookController;
use App\Http\Controllers\Api\CareController;
use App\Http\Controllers\Api\CellHookController;
use App\Http\Controllers\Api\CentreController;
use App\Http\Controllers\Api\CentreHelpController;
use App\Http\Controllers\Api\CentrePassportController;
use App\Http\Controllers\Api\CrewController;
use App\Http\Controllers\Api\DiaryController;
use App\Http\Controllers\Api\DrawersController;
use App\Http\Controllers\Api\FhirController;
use App\Http\Controllers\Api\HelpController;
use App\Http\Controllers\Api\LookAroundController;
use App\Http\Controllers\Api\MachineDoorController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MonitorDoorController;
use App\Http\Controllers\Api\NotesController;
use App\Http\Controllers\Api\PassportController;
use App\Http\Controllers\Api\PatientsController;
use App\Http\Controllers\Api\PaymentHookController;
use App\Http\Controllers\Api\PrivacyController;
use App\Http\Controllers\Api\QueueController;
use App\Http\Controllers\Api\SafetyController;
use App\Http\Controllers\Api\SecondStepController;
use App\Http\Controllers\Api\ShareController;
use App\Http\Controllers\Api\SignInController;
use App\Http\Controllers\Api\SiteHookController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\VisitsController;
use App\Http\Controllers\Api\WhatsAppHookController;
use App\Http\Controllers\Centre\BenchController;
use App\Http\Controllers\Centre\ChecksController;
use App\Http\Controllers\Centre\CollectController;
use App\Http\Controllers\Centre\FollowController;
use App\Http\Controllers\Centre\HospitalDayController as CentreHospitalDay;
use App\Http\Controllers\Centre\HoursController;
use App\Http\Controllers\Centre\ImagingController;
use App\Http\Controllers\Centre\InboxController;
use App\Http\Controllers\Centre\LabController;
use App\Http\Controllers\Centre\LettersController;
use App\Http\Controllers\Centre\MachinesController;
use App\Http\Controllers\Centre\MedicineRoundController;
use App\Http\Controllers\Centre\NoteHelpController;
use App\Http\Controllers\Centre\ProgrammesController;
use App\Http\Controllers\Centre\QualityController;
use App\Http\Controllers\Centre\ReadingController;
use App\Http\Controllers\Centre\RepeatsController;
use App\Http\Controllers\Centre\RoomController as CentreRooms;
use App\Http\Controllers\Centre\RoundsController;
use App\Http\Controllers\Centre\ScriptsController;
use App\Http\Controllers\Centre\ShelfController;
use App\Http\Controllers\Centre\StayMedicinesController as CentreStayMedicines;
use App\Http\Controllers\Centre\TalksController;
use App\Http\Controllers\Centre\TripsController;
use App\Http\Controllers\Centre\VisitPackagesController;
use App\Http\Controllers\Centre\WardRoundController;
use App\Http\Controllers\Centre\WardScanController;
use App\Http\Controllers\Centre\WardShiftController;
use App\Http\Controllers\Centre\WardStockController;
use App\Http\Controllers\Centre\WaysController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Patient\CardController;
use App\Http\Controllers\Patient\FamilyNewsController;
use App\Http\Controllers\Patient\GoingHomeController;
use App\Http\Controllers\Patient\HomeCareController;
use App\Http\Controllers\Patient\HospitalDayController;
use App\Http\Controllers\Patient\ImplantsController;
use App\Http\Controllers\Patient\MoneyController;
use App\Http\Controllers\Patient\MyHospitalController;
use App\Http\Controllers\Patient\OperationController;
use App\Http\Controllers\Patient\PackagesController as MyPackagesController;
use App\Http\Controllers\Patient\ResultsController;
use App\Http\Controllers\Patient\RoomController as PatientRoomAnswers;
use App\Http\Controllers\Patient\SaysController;
use App\Http\Controllers\Patient\ScriptsController as MyScriptsController;
use App\Http\Controllers\Patient\StayController;
use App\Http\Controllers\Patient\StayMedicinesController;
use App\Http\Controllers\Patient\SystemsController;
use App\Http\Controllers\Patient\TreatmentController;
use App\Http\Controllers\Patient\WorkPapersController;
use App\Http\Controllers\SharedPassportController;
use App\Http\Middleware\CountForUpdates;
use App\Http\Middleware\EnterCentreByAddress;
use App\Http\Middleware\EnterCrew;
use App\Http\Middleware\KnowTheApp;
use App\Http\Middleware\KnowTheCell;
use App\Http\Middleware\KnowThePerson;
use App\Http\Middleware\KnowTheSite;
use App\Http\Middleware\OwnWard;
use App\Http\Middleware\RequireSecondStepOnPhone;
use Illuminate\Support\Facades\Route;

/*
 | For the phone apps. Old app versions stay in use for months, so v1 is only added to, never changed.
 | A breaking change becomes v2.
 */
// Other computer systems, each with a key of its own. No session, no cookie, no person.
Route::prefix('fhir/r4/{place}')->name('api.fhir.')->whereUuid('place')->group(function (): void {
    Route::get('/metadata', [FhirController::class, 'abilities'])->middleware('throttle:60,1');
    Route::get('/.well-known/smart-configuration', [FhirController::class, 'smart'])->middleware('throttle:60,1');
    Route::post('/token', [FhirController::class, 'token'])->middleware('throttle:exchange-key');
    Route::get('/{type}/{id?}', [FhirController::class, 'read'])->whereIn('type', array_keys(ExchangeRules::TYPES))->where('id', '[A-Za-z0-9\\-]{1,64}')->middleware('throttle:exchange')->name('read');
});

// Monitors of a theatre, each with a key of its own. They only put numbers in, and get nothing back.
Route::post('monitors/{place}/say', [MonitorDoorController::class, 'say'])->whereUuid('place')->middleware('throttle:monitor')->name('api.monitors');

// Machines of a laboratory, each with a key of its own. They only put something in, and get nothing back.
Route::prefix('machines/{place}')->name('api.machines.')->whereUuid('place')->middleware('throttle:lab-machine')->group(function (): void {
    Route::post('/say', [MachineDoorController::class, 'say']);
    Route::post('/beat', [MachineDoorController::class, 'beat']);
});

Route::prefix('v1')->name('api.')->middleware(KnowTheApp::class)->group(function (): void {
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/words', [LanguageController::class, 'list']);
        Route::get('/words/{lang}', [LanguageController::class, 'texts'])->whereAlpha('lang');
    });

    Route::middleware('throttle:sign-in')->group(function (): void {
        Route::post('/look-around', LookAroundController::class)->middleware('throttle:10,1');
        Route::post('/sign-in', [SignInController::class, 'send']);
        Route::post('/sign-in/code', [SignInController::class, 'check']);
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::delete('/session', [SignInController::class, 'signOut']);
        Route::get('/me/door', [PassportController::class, 'door']);
        Route::post('/me/door', [PassportController::class, 'open'])->middleware('throttle:sign-in');
        Route::post('/me/door/code', [PassportController::class, 'code'])->middleware('throttle:connect');

        // For everybody with an account, staff too. Nothing here is about health, and deleting asks the birth date itself.
        Route::put('/me/language', [LanguageController::class, 'chooseInApp'])->middleware('throttle:connect');
        Route::get('/me/account', [AccountController::class, 'show']);
        Route::put('/me/push', [AccountController::class, 'keepPhone'])->middleware('throttle:treatment');
        Route::delete('/me/push', [AccountController::class, 'dropPhone']);
        Route::post('/me/push/test', [AccountController::class, 'sample'])->middleware('throttle:connect');
        Route::get('/me/push/{note}', [AccountController::class, 'open'])->whereUuid('note');
        Route::post('/me/leave', [AccountController::class, 'leave'])->middleware('throttle:connect');
        Route::delete('/me/leave', [AccountController::class, 'stay']);

        Route::middleware(KnowThePerson::class)->group(function (): void {
            Route::get('/me/people', [MeController::class, 'people']);
            Route::post('/me/people', [MeController::class, 'add']);
            Route::put('/me/people/{person}', [MeController::class, 'correct'])->whereUuid('person');
            Route::get('/me/care', [HomeCareController::class, 'careInApp']);
            Route::whereUuid('person')->prefix('/me/emergency')->middleware('throttle:treatment')->group(function (): void {
                Route::get('/', [CardController::class, 'index']);
                Route::put('/{person}', [CardController::class, 'store']);
                Route::post('/{person}/number', [CardController::class, 'number']);
                Route::delete('/{person}', [CardController::class, 'off']);
            });
            Route::whereUuid(['link', 'bill'])->prefix('/me/money')->middleware('throttle:treatment')->group(function (): void {
                Route::get('/', [MoneyController::class, 'index']);
                Route::get('/{link}/{bill}', [MoneyController::class, 'show']);
                Route::post('/{link}/{bill}/ask', [MoneyController::class, 'ask']);
                Route::post('/{link}/{bill}/pay', [MoneyController::class, 'pay']);
                Route::post('/{link}/{bill}/papers', [MoneyController::class, 'papers']);
                Route::post('/{link}/plans/{payplan}', [MoneyController::class, 'plan'])->whereUuid('payplan');
            });
            Route::get('/me/pictures/{link}/{image}', [ResultsController::class, 'picture'])->whereUuid(['link', 'image'])->middleware('throttle:treatment');
            Route::whereUuid(['link', 'work'])->prefix('/me/results')->middleware('throttle:treatment')->group(function (): void {
                Route::get('/', [ResultsController::class, 'index']);
                Route::get('/{link}/{work}', [ResultsController::class, 'show']);
                Route::get('/{link}/{work}/voice', [ResultsController::class, 'voice']);
                Route::post('/{link}/{work}/ask', [ResultsController::class, 'ask']);
                Route::post('/{link}/{work}/clear', [ResultsController::class, 'clear']);
                Route::post('/{link}/{work}/stuck', [ResultsController::class, 'stuck']);
            });
            Route::whereUuid(['link', 'plan', 'pickup'])->prefix('/me/treatment')->middleware('throttle:treatment')->group(function (): void {
                Route::post('/{link}/visits/{pickup}', [TreatmentController::class, 'wish']);
                Route::get('/', [TreatmentController::class, 'list']);
                Route::post('/{link}/plans/{plan}', [TreatmentController::class, 'answer']);
                Route::post('/{link}/therapy/{plan}', [TreatmentController::class, 'tick']);
            });
            Route::whereUuid('help')->prefix('/me/home')->group(function (): void {
                Route::get('/', [HomeCareController::class, 'list']);
                Route::post('/', [HomeCareController::class, 'store'])->middleware('throttle:home');
                Route::put('/{help}', [HomeCareController::class, 'update']);
                Route::post('/{help}/yes', [HomeCareController::class, 'yes']);
                Route::post('/{help}/no', [HomeCareController::class, 'no']);
                Route::post('/{help}/stop', [HomeCareController::class, 'stop']);
                Route::post('/{help}/ticks', [HomeCareController::class, 'tick']);
            });
            Route::get('/me/packages', [MyPackagesController::class, 'list']);
            Route::whereUuid(['link', 'offer', 'package'])->prefix('/me/packages/{link}')->group(function (): void {
                Route::post('/buy/{offer}', [MyPackagesController::class, 'buyInApp']);
                Route::post('/{package}/pay', [MyPackagesController::class, 'payInApp']);
                Route::post('/{package}/back', [MyPackagesController::class, 'backInApp']);
            });
            Route::get('/me/visits', [VisitsController::class, 'index']);
            Route::get('/me/book', [VisitsController::class, 'places']);
            Route::get('/me/book/{centre}', [VisitsController::class, 'form'])->whereUuid('centre');
            Route::post('/me/book/{centre}', [VisitsController::class, 'store'])->whereUuid('centre')->middleware('throttle:own-visits');
            Route::post('/me/connect', [VisitsController::class, 'connect'])->middleware('throttle:connect');
            Route::whereUuid(['link', 'id'])->prefix('/me/visits/{link}/{id}')->group(function (): void {
                Route::get('/', [VisitsController::class, 'show']);
                Route::put('/', [VisitsController::class, 'update'])->middleware('throttle:own-visits');
                Route::post('/cancel', [VisitsController::class, 'cancel']);
                Route::put('/form', [VisitsController::class, 'fill']);
                Route::post('/arrive', [VisitsController::class, 'arrive'])->middleware('throttle:connect');
                Route::whereUuid('line')->prefix('/online')->middleware('throttle:room')->group(function (): void {
                    Route::get('/now', [PatientRoomAnswers::class, 'now']);
                    Route::post('/agree', [PatientRoomAnswers::class, 'agree']);
                    Route::post('/lines', [PatientRoomAnswers::class, 'say']);
                    Route::get('/lines/{line}', [PatientRoomAnswers::class, 'picture']);
                    Route::post('/interpreter', [PatientRoomAnswers::class, 'interpreter']);
                    Route::post('/interpreter/end', [PatientRoomAnswers::class, 'endInterpreter']);
                    Route::post('/ticket', [PatientRoomAnswers::class, 'ticket']);
                    Route::post('/dropped', [PatientRoomAnswers::class, 'dropped']);
                    Route::post('/notes', [PatientRoomAnswers::class, 'notes'])->withoutMiddleware('throttle:room')->middleware('throttle:call-notes');
                    Route::post('/door', [PatientRoomAnswers::class, 'door']);
                });
            });
            Route::get('/me/privacy', [PrivacyController::class, 'index']);
            Route::post('/me/privacy/answers', [PrivacyController::class, 'answer']);
            Route::delete('/me/privacy/phones/{phone}', [PrivacyController::class, 'endPhone'])->whereNumber('phone');
            Route::post('/me/privacy/sign-out-everywhere', [PrivacyController::class, 'endAll']);
            Route::whereUuid(['link', 'coming', 'sheet'])->prefix('/me/stay')->middleware('throttle:treatment')->group(function (): void {
                Route::get('/', [StayController::class, 'index']);
                Route::get('/all', [MyHospitalController::class, 'index']);
                Route::get('/family', [FamilyNewsController::class, 'index']);
                Route::get('/medicines', [StayMedicinesController::class, 'index']);
                Route::get('/day', [HospitalDayController::class, 'index']);
                Route::get('/implants', [ImplantsController::class, 'index']);
                Route::get('/home', [GoingHomeController::class, 'index']);
                Route::whereUuid('homepaper')->prefix('/{link}/home/{homepaper}')->group(function (): void {
                    Route::post('/said', [GoingHomeController::class, 'said']);
                    Route::post('/read', [GoingHomeController::class, 'read']);
                    Route::post('/ask', [GoingHomeController::class, 'ask']);
                    Route::post('/after', [GoingHomeController::class, 'after']);
                    Route::post('/doctors/{nextdoor}/{answer}', [GoingHomeController::class, 'doctor'])->whereUuid('nextdoor')->whereIn('answer', ['yes', 'no', 'stop']);
                });
                Route::get('/operation', [OperationController::class, 'index']);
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
                Route::get('/', [WorkPapersController::class, 'index']);
                Route::post('/{link}/{fitness}/yes', [WorkPapersController::class, 'yes']);
                Route::post('/{link}/{fitness}/stop', [WorkPapersController::class, 'stop']);
            });
            Route::whereUuid(['link', 'system'])->prefix('/me/systems')->middleware('throttle:treatment')->group(function (): void {
                Route::get('/', [SystemsController::class, 'index']);
                Route::post('/{link}/{system}/yes', [SystemsController::class, 'yes']);
                Route::post('/{link}/{system}/stop', [SystemsController::class, 'stop']);
            });
            Route::get('/me/share', [ShareController::class, 'index']);
            Route::post('/me/share', [ShareController::class, 'store'])->middleware('throttle:share');
            Route::post('/me/share/{share}/no', [ShareController::class, 'no'])->whereUuid('share');
            Route::post('/me/share/{share}/stop', [ShareController::class, 'stop'])->whereUuid('share');
            Route::get('/me/says', [SaysController::class, 'index']);
            Route::post('/me/says', [SaysController::class, 'store'])->middleware('throttle:help');
            Route::get('/me/help', [HelpController::class, 'index']);
            Route::post('/me/help', [HelpController::class, 'store'])->middleware('throttle:help');
            Route::get('/me/help/{help}', [HelpController::class, 'show'])->whereUuid('help');
            Route::post('/me/help/{help}', [HelpController::class, 'reply'])->whereUuid('help')->middleware('throttle:help');
            Route::post('/me/help/{help}/done', [HelpController::class, 'finish'])->whereUuid('help');
            Route::get('/me/scripts', [MyScriptsController::class, 'list']);
            Route::whereUuid(['link', 'script'])->prefix('/me/scripts/{link}/{script}')->middleware('throttle:20,1')->group(function (): void {
                Route::post('/ask', [MyScriptsController::class, 'ask']);
                Route::post('/off', [MyScriptsController::class, 'off']);
                Route::post('/receiver', [MyScriptsController::class, 'receiver']);
            });
            Route::get('/me/passport', [PassportController::class, 'index']);
            Route::post('/me/passport/records', [PassportController::class, 'store']);
            Route::post('/me/passport/records/{record}/stop', [PassportController::class, 'stop'])->whereUuid('record');
            Route::delete('/me/passport/records/{record}', [PassportController::class, 'destroy'])->whereUuid('record');
            Route::post('/me/passport/papers', [PassportController::class, 'paper'])->middleware('throttle:papers');
            Route::get('/me/passport/papers/{paper}', [PassportController::class, 'picture'])->whereUuid('paper');
            Route::delete('/me/passport/papers/{paper}', [PassportController::class, 'removePaper'])->whereUuid('paper');
        });

        // The delivery app. No second step: these people see no patients, no prices and no accounts.
        Route::get('/crew', [CrewController::class, 'places']);
        Route::middleware(CountForUpdates::class)->prefix('crew/{crew}')->whereUuid(['crew', 'order', 'stop', 'job'])->name('crew.')->group(function (): void {
            Route::get('/home', [CrewController::class, 'home'])->middleware(EnterCrew::class)->name('home');
            Route::middleware(EnterCrew::class.':warehouse')->group(function (): void {
                Route::get('/picks', [CrewController::class, 'picks'])->name('pick');
                Route::post('/picks/{order}', [CrewController::class, 'pick'])->name('pick.open');
                Route::post('/picks/{order}/scan', [CrewController::class, 'scan'])->name('pick.scan');
                Route::post('/picks/{order}/short', [CrewController::class, 'short'])->name('pick.short');
                Route::post('/picks/{order}/pack', [CrewController::class, 'pack'])->name('pick.pack');
                Route::post('/picks/{order}/again', [CrewController::class, 'again'])->name('pick.again');
            });
            Route::middleware(EnterCrew::class.':driver')->group(function (): void {
                Route::get('/route', [CrewController::class, 'route'])->name('route');
                Route::put('/route', [CrewController::class, 'sort'])->name('sort');
                Route::post('/route/load', [CrewController::class, 'load'])->name('load');
                Route::post('/route/leave', [CrewController::class, 'leave'])->name('leave');
                Route::post('/stops/{stop}/unload', [CrewController::class, 'unload'])->name('unload');
                Route::post('/stops/{stop}/done', [CrewController::class, 'handOver'])->name('done');
                Route::post('/stops/{stop}/back', [CrewController::class, 'bringBack'])->name('back');
            });
            Route::middleware(EnterCrew::class.':technician')->group(function (): void {
                Route::get('/jobs', [CrewController::class, 'jobs'])->name('jobs');
                Route::post('/jobs/{job}/done', [CrewController::class, 'finish'])->name('job');
                Route::post('/service/{job}/done', [CrewController::class, 'finishService'])->name('service');
            });
            // Goods and loan machines, for drivers and technicians.
            Route::get('/errands', [CrewController::class, 'errands'])->middleware(EnterCrew::class)->name('errands');
            Route::post('/errands/{job}/done', [CrewController::class, 'finishErrand'])->middleware(EnterCrew::class)->name('errand');
        });
        Route::get('/places', [MeController::class, 'places']);
        Route::get('/second-step', [SecondStepController::class, 'show']);
        Route::post('/second-step', [SecondStepController::class, 'check']);
        Route::post('/second-step/set-up', [SecondStepController::class, 'setUp']);

        // Outside the centre on purpose: see SharedPassportController.
        Route::get('/centres/{centre}/patients/{patient}/story', [SharedPassportController::class, 'storyInApp'])->whereUuid(['centre', 'patient'])->middleware(RequireSecondStepOnPhone::class);
        Route::middleware(RequireSecondStepOnPhone::class)->prefix('centres/{centre}/patients/{patient}/passport')->whereUuid(['centre', 'patient', 'paper'])->group(function (): void {
            Route::get('/', [SharedPassportController::class, 'showInApp']);
            Route::get('/papers/{paper}', [SharedPassportController::class, 'paperInApp']);
        });

        Route::middleware([CountForUpdates::class, RequireSecondStepOnPhone::class, EnterCentreByAddress::class, OwnWard::class])->prefix('centres/{centre}')->whereUuid('centre')->name('centre.')->group(function (): void {
            Route::post('/arrive', [CentreController::class, 'home'])->name('arrive');
            Route::get('/home', [CentreController::class, 'home'])->name('home');
            Route::get('/prices', [CentreController::class, 'prices'])->name('prices');
            Route::get('/diary', [DiaryController::class, 'day']);
            Route::get('/patients/{patient}/visit', [DiaryController::class, 'form'])->whereUuid('patient');
            Route::post('/patients/{patient}/visit', [DiaryController::class, 'store'])->whereUuid('patient');
            Route::get('/visits/{visit}', [DiaryController::class, 'show'])->whereUuid('visit');
            Route::put('/visits/{visit}', [DiaryController::class, 'update'])->whereUuid('visit');
            Route::post('/visits/{visit}/step', [DiaryController::class, 'step'])->whereUuid('visit');
            Route::post('/visits/{visit}/cancel', [DiaryController::class, 'cancel'])->whereUuid('visit');
            Route::get('/steps', [WaysController::class, 'boardInApp']);
            Route::get('/trips', [TripsController::class, 'index']);
            Route::post('/trips', [TripsController::class, 'write'])->middleware('throttle:180,1');
            Route::post('/trips/{trip}/card', [TripsController::class, 'card'])->whereUuid('trip')->middleware('throttle:20,1');
            Route::post('/trips/{trip}/code', [TripsController::class, 'code'])->whereUuid('trip')->middleware('throttle:20,1');
            Route::get('/round', [RoundsController::class, 'pack']);
            Route::post('/round/{round}', [RoundsController::class, 'answer'])->whereUuid('round');
            Route::get('/ward-round', [WardRoundController::class, 'index']);
            Route::get('/ward-shift', [WardShiftController::class, 'index']);
            Route::get('/ward-medicine-round', [MedicineRoundController::class, 'index']);
            Route::get('/ward-scan', [WardScanController::class, 'index']);
            Route::post('/ward-scan', [WardScanController::class, 'scan'])->middleware('throttle:240,1');
            Route::whereUuid(['cupboard', 'stocktrip'])->whereNumber('stockmove')->prefix('/ward-cupboards')->group(function (): void {
                Route::get('/', [WardStockController::class, 'index']);
                Route::get('/{cupboard}', [WardStockController::class, 'show']);
                Route::post('/{cupboard}/count', [WardStockController::class, 'count']);
                Route::post('/trips/{stocktrip}/receive', [WardStockController::class, 'receive']);
                Route::post('/lines/{stockmove}/second', [WardStockController::class, 'second']);
            });
            Route::get('/ward-medicines', [CentreStayMedicines::class, 'index']);
            Route::get('/patient-day', [CentreHospitalDay::class, 'index']);
            Route::post('/ward-round/calls/{wardcall}/{step}', [WardRoundController::class, 'step'])->whereUuid('wardcall')->where('step', 'coming|said|pass|here|off');
            Route::whereUuid(['stay', 'wardtask'])->prefix('/stays/{stay}')->group(function (): void {
                Route::get('/round', [WardRoundController::class, 'stay']);
                Route::get('/give', [MedicineRoundController::class, 'stay']);
                Route::post('/give', [MedicineRoundController::class, 'write'])->middleware('throttle:120,1');
                Route::post('/give/{medicinegive}/{step}', [MedicineRoundController::class, 'step'])->whereUuid('medicinegive')->where('step', 'second|done|undo');
                Route::get('/items', [WardStockController::class, 'stay']);
                Route::post('/items', [WardStockController::class, 'take'])->middleware('throttle:120,1');
                Route::post('/items/{stockuse}/undo', [WardStockController::class, 'undo'])->whereUuid('stockuse');
                Route::get('/medicines', [CentreStayMedicines::class, 'stay']);
                Route::post('/medicines/{staymedicine}/talks', [CentreStayMedicines::class, 'say'])->whereUuid('staymedicine');
                Route::post('/medicines/talks/{medicinetalk}/{end}', [CentreStayMedicines::class, 'answer'])->whereUuid('medicinetalk')->where('end', 'said|no|back');
                Route::get('/day', [CentreHospitalDay::class, 'stay']);
                Route::post('/day/needs/{patientneed}/{step}', [CentreHospitalDay::class, 'need'])->whereUuid('patientneed')->where('step', 'coming|done');
                Route::post('/day/questions/{roundquestion}', [CentreHospitalDay::class, 'reply'])->whereUuid('roundquestion');
                Route::get('/chart', [WardShiftController::class, 'chart']);
                Route::post('/vitals', [WardShiftController::class, 'measure'])->middleware('throttle:60,1');
                Route::post('/tasks/{wardtask}/later', [WardShiftController::class, 'later']);
                Route::post('/care/{kind}', [WardShiftController::class, 'care'])->where('kind', 'take|give|leave');
                Route::post('/tasks/{wardtask}/{end}', [WardRoundController::class, 'task'])->where('end', 'done|off');
                Route::post('/calls', [WardRoundController::class, 'call'])->middleware('throttle:60,1');
            });
            Route::get('/programmes', [ProgrammesController::class, 'list']);
            Route::post('/programmes/{plan}/call', [ProgrammesController::class, 'callInApp'])->whereUuid('plan');
            Route::whereUuid(['follow', 'patient'])->prefix('/follow-ups')->group(function (): void {
                Route::get('/', [FollowController::class, 'index']);
                Route::post('/patients/{patient}', [FollowController::class, 'store']);

                foreach (['done' => 'finish', 'move' => 'move', 'hand' => 'hand'] as $path => $what) {
                    Route::post("/{follow}/{$path}", [FollowController::class, $what]);
                }
            });
            Route::post('/imaging/patients/{patient}', [ImagingController::class, 'order'])->whereUuid('patient');
            Route::post('/imaging/orders/{image}/seen', [ReadingController::class, 'seen'])->whereUuid('image');
            Route::get('/collect', [CollectController::class, 'today']);
            Route::post('/collect/{pickup}', [CollectController::class, 'step'])->whereUuid('pickup');
            Route::whereUuid('work')->prefix('/results')->group(function (): void {
                Route::get('/', [InboxController::class, 'index']);
                Route::get('/{work}', [InboxController::class, 'look']);

                foreach (['answer', 'called', 'told'] as $what) {
                    Route::post("/{work}/{$what}", [LettersController::class, $what]);
                }
            });
            Route::whereUuid(['patient', 'sample', 'work'])->prefix('/tests')->group(function (): void {
                Route::post('/patients/{patient}', [LabController::class, 'order']);
                Route::post('/results/{work}/seen', [BenchController::class, 'seen']);
                Route::get('/', [LabController::class, 'list']);
                Route::get('/take/{patient}', [LabController::class, 'takeInApp']);
                Route::post('/take/{patient}', [LabController::class, 'checkInApp']);
                Route::post('/samples/{sample}/taken', [LabController::class, 'takenInApp']);
                Route::post('/bags', [LabController::class, 'packInApp']);
            });
            Route::get('/machines', [MachinesController::class, 'list']);
            Route::post('/machines/{machine}/out', [MachinesController::class, 'stopInApp'])->whereUuid('machine');
            Route::whereUuid(['give', 'pull', 'person'])->whereNumber('move')->prefix('/shelf')->group(function (): void {
                Route::get('/', [ShelfController::class, 'boardInApp']);
                Route::post('/book/{move}/second', [ShelfController::class, 'secondInApp']);
                Route::post('/ready/{give}/out', [ShelfController::class, 'handOutInApp']);
                Route::post('/ready/{give}/stop', [ShelfController::class, 'stopGiveInApp']);
                Route::get('/pulls/{pull}', [ShelfController::class, 'pullInApp']);
                Route::post('/pulls/{pull}/tell', [ShelfController::class, 'tellInApp'])->middleware('throttle:10,1');
                Route::post('/pulls/{pull}/people/{person}', [ShelfController::class, 'reachedInApp']);
            });
            Route::get('/talks', [TalksController::class, 'boardInApp']);
            Route::get('/patients/{patient}/ask', [TalksController::class, 'formInApp'])->whereUuid('patient');
            Route::post('/patients/{patient}/ask', [TalksController::class, 'storeInApp'])->whereUuid('patient')->middleware('throttle:30,1');
            Route::whereUuid('talk')->prefix('/talks/{talk}')->group(function (): void {
                Route::get('/', [TalksController::class, 'showInApp']);
                Route::post('/lines', [TalksController::class, 'sayInApp']);
                Route::post('/advice', [TalksController::class, 'adviseInApp']);
                Route::post('/decline', [TalksController::class, 'declineInApp']);
                Route::post('/finish', [TalksController::class, 'finishInApp']);
            });
            Route::whereUuid('visit')->where(['step' => '[a-z0-9-]{1,40}'])->prefix('/visits/{visit}/steps')->group(function (): void {
                Route::get('/', [WaysController::class, 'visitInApp']);
                Route::post('/{step}/done', [WaysController::class, 'finishInApp']);
                Route::post('/{step}/skip', [WaysController::class, 'skipInApp']);
                Route::post('/{step}/back', [WaysController::class, 'backInApp']);
            });
            Route::get('/scripts', [ScriptsController::class, 'list']);
            Route::get('/repeats', [RepeatsController::class, 'list']);
            Route::post('/repeats/{again}', [RepeatsController::class, 'answer'])->whereUuid('again');
            Route::put('/scripts/me', [ScriptsController::class, 'register']);
            Route::get('/scripts/{script}', [ScriptsController::class, 'read'])->whereUuid('script');
            Route::post('/scripts/{script}/stop', [ScriptsController::class, 'stop'])->whereUuid('script');
            Route::post('/scripts/questions/{question}', [ScriptsController::class, 'answer'])->whereUuid('question');
            Route::whereUuid('patient')->prefix('/patients/{patient}/scripts')->group(function (): void {
                Route::get('/form', [ScriptsController::class, 'form']);
                Route::post('/check', [ScriptsController::class, 'check'])->middleware('throttle:60,1')->name('scripts.check');
                Route::post('/', [ScriptsController::class, 'store'])->middleware('throttle:20,1');
            });
            Route::get('/online', [CentreRooms::class, 'list']);
            Route::post('/online/now', [HoursController::class, 'nowInApp'])->middleware('throttle:30,1');
            Route::post('/visits/{visit}/package', [VisitPackagesController::class, 'takeInApp'])->whereUuid('visit');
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
            Route::get('/queue', [QueueController::class, 'index']);
            Route::post('/queue/{place}/call', [QueueController::class, 'call'])->whereUuid('place');
            Route::post('/queue/{place}/again', [QueueController::class, 'again'])->whereUuid('place');
            Route::post('/queue/{place}/not-there', [QueueController::class, 'notThere'])->whereUuid('place');
            Route::put('/queue/{place}/urgency', [QueueController::class, 'urgency'])->whereUuid('place');
            Route::post('/patients/{patient}/walk-in', [QueueController::class, 'store'])->whereUuid('patient');
            Route::post('/patients/{patient}/check', [PatientsController::class, 'check'])->whereUuid('patient');
            Route::post('/patients/{patient}/code', [PatientsController::class, 'code'])->whereUuid('patient')->middleware('throttle:30,1');
            Route::whereUuid(['patient', 'help', 'note'])->prefix('/patients/{patient}')->group(function (): void {
                Route::post('/note-help', [NoteHelpController::class, 'start'])->middleware('throttle:note-help');
                Route::get('/note-help/{help}', [NoteHelpController::class, 'show']);
                Route::post('/note-help/{help}/take', [NoteHelpController::class, 'take']);
                Route::delete('/note-help/{help}', [NoteHelpController::class, 'destroy']);
                Route::post('/notes/{note}/check', [NoteHelpController::class, 'answerInApp']);
            });
            Route::put('/patients/{patient}/note/draft', [NotesController::class, 'draft'])->whereUuid('patient');
            Route::post('/patients/{patient}/notes', [NotesController::class, 'store'])->whereUuid('patient');
            Route::post('/patients/{patient}/notes/{note}/correct', [NotesController::class, 'correct'])->whereUuid(['patient', 'note']);
            Route::put('/patients/{patient}/notes/{note}/open', [NotesController::class, 'open'])->whereUuid(['patient', 'note']);
            Route::post('/patients/{patient}/passport/ask', [CentrePassportController::class, 'ask'])->whereUuid('patient')->middleware('throttle:share');
            Route::post('/patients/{patient}/passport/open', [CentrePassportController::class, 'open'])->whereUuid('patient')->middleware('throttle:share');
            Route::get('/patients/{patient}/care', [CareController::class, 'index'])->whereUuid('patient');
            Route::post('/patients/{patient}/vitals', [CareController::class, 'measure'])->whereUuid('patient');
            Route::post('/patients/{patient}/vitals/{set}/correct', [CareController::class, 'correct'])->whereUuid(['patient', 'set']);
            Route::post('/patients/{patient}/treatments', [CareController::class, 'treat'])->whereUuid('patient');
            Route::put('/patients/{patient}/urgency', [CareController::class, 'urgency'])->whereUuid('patient');
            Route::get('/help', [CentreHelpController::class, 'index']);
            Route::post('/help', [CentreHelpController::class, 'store'])->middleware('throttle:help');
            Route::get('/help/{help}', [CentreHelpController::class, 'show'])->whereUuid('help');
            Route::post('/help/{help}', [CentreHelpController::class, 'reply'])->whereUuid('help')->middleware('throttle:help');
            Route::post('/help/{help}/done', [CentreHelpController::class, 'finish'])->whereUuid('help');
            Route::get('/safety', [SafetyController::class, 'index']);
            Route::whereUuid(['list', 'task', 'policy', 'edition', 'mark'])->prefix('/checks')->group(function (): void {
                Route::get('/', [ChecksController::class, 'pack']);
                Route::post('/lists/{list}/rounds', [QualityController::class, 'round'])->middleware('throttle:60,1');
                Route::post('/tasks/{task}/done', [QualityController::class, 'taskDone']);
                Route::get('/policies/{policy}', [ChecksController::class, 'policyInApp']);
                Route::post('/versions/{edition}/read', [ChecksController::class, 'read']);
            });
            Route::post('/safety/report', [SafetyController::class, 'store'])->middleware('throttle:30,1');
            Route::get('/safety/notices/{notice}', [SafetyController::class, 'notice'])->whereUuid('notice');
            Route::post('/safety/notices/{notice}', [SafetyController::class, 'answer'])->whereUuid('notice');
            Route::get('/store', [StoreController::class, 'index']);
            Route::get('/store/{product}', [StoreController::class, 'show'])->whereUuid('product');
            Route::get('/store/basket', [BuyingController::class, 'basket']);
            Route::put('/store/basket', [BuyingController::class, 'put']);
            Route::post('/store/basket', [BuyingController::class, 'ask'])->middleware('throttle:30,1');
            Route::get('/store/requests/{buy}', [BuyingController::class, 'show'])->whereUuid('buy');
            Route::post('/store/requests/{buy}/yes', [BuyingController::class, 'yes'])->whereUuid('buy');
            Route::post('/store/requests/{buy}/no', [BuyingController::class, 'no'])->whereUuid('buy');
            Route::get('/store/orders', [BuyingController::class, 'orders']);
            Route::get('/store/orders/{order}', [BuyingController::class, 'follow'])->whereUuid('order');
            Route::post('/store/orders/{order}/cancel', [BuyingController::class, 'cancel'])->whereUuid('order');
            Route::post('/store/orders/{order}/offers/{offer}/yes', [BuyingController::class, 'takeOffer'])->whereUuid(['order', 'offer']);
            Route::post('/store/orders/{order}/offers/{offer}/no', [BuyingController::class, 'refuseOffer'])->whereUuid(['order', 'offer']);
            Route::post('/store/orders/{order}/received', [BuyingController::class, 'received'])->whereUuid('order');
            Route::post('/store/orders/{order}/not-here', [BuyingController::class, 'notHere'])->whereUuid('order');
            Route::post('/store/orders/{order}/machines/{job}/sign', [BuyingController::class, 'sign'])->whereUuid(['order', 'job']);
            Route::get('/income', [CentreController::class, 'income']);
            Route::get('/cash', [DrawersController::class, 'index']);
            Route::post('/cash', [DrawersController::class, 'start']);
            Route::get('/cash/{drawer}', [DrawersController::class, 'show'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/moves', [DrawersController::class, 'move'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/counts', [DrawersController::class, 'count'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/reason', [DrawersController::class, 'explain'])->whereUuid('drawer');
            Route::post('/cash/{drawer}/answer', [DrawersController::class, 'answer'])->whereUuid('drawer');
            Route::get('/bills', [BillsController::class, 'index']);
            Route::get('/patients/{patient}/bill', [BillsController::class, 'form'])->whereUuid('patient');
            Route::post('/patients/{patient}/bill', [BillsController::class, 'store'])->whereUuid('patient');
            Route::get('/bills/{bill}', [BillsController::class, 'show'])->whereUuid('bill');
            Route::post('/bills/{bill}/payments', [BillsController::class, 'pay'])->whereUuid('bill');
            Route::post('/bills/{bill}/send', [BillsController::class, 'send'])->whereUuid('bill');
            Route::post('/bills/{bill}/pay-link', [BillsController::class, 'payLink'])->whereUuid('bill');
            Route::post('/refunds/{refund}', [BillsController::class, 'answerRefund'])->whereUuid('refund');
            Route::post('/discounts/{discount}', [BillsController::class, 'decide'])->whereUuid('discount');
            Route::post('/patients/find', [PatientsController::class, 'find']);
            Route::post('/patients', [PatientsController::class, 'store']);
            Route::get('/patients/{patient}', [PatientsController::class, 'show'])->whereUuid('patient');
            Route::put('/patients/{patient}', [PatientsController::class, 'update'])->whereUuid('patient');
        });
    });
});

// Called by Meta, not by our apps. The signature is checked inside.
Route::get('/hooks/whatsapp/{place}/{hook}', [WhatsAppHookController::class, 'hello'])->where('place', 'hq|[0-9a-f-]{36}')->whereUuid('hook')->name('hooks.whatsapp');
Route::post('/hooks/whatsapp/{place}/{hook}', [WhatsAppHookController::class, 'hear'])->where('place', 'hq|[0-9a-f-]{36}')->whereUuid('hook')->middleware('throttle:600,1');

// The other cells: each minute a sign of life, and "does this phone work with you?". The signature is checked at the door.
Route::middleware([KnowTheSite::class, 'throttle:600,1'])->prefix('site')->name('site.')->group(function (): void {
    Route::post('/hear', [SiteHookController::class, 'hear']);
    Route::post('/stop', [SiteHookController::class, 'stop']);
});
// A new server that has no secret yet asks with the code of its plan.
Route::post('/cells/plan', [CellHookController::class, 'plan'])->middleware('throttle:10,1')->name('cells.plan');
Route::middleware([KnowTheCell::class, 'throttle:600,1'])->prefix('cells')->name('cells.')->group(function (): void {
    Route::post('/beat', [CellHookController::class, 'beat'])->name('beat');
    Route::post('/works', [CellHookController::class, 'works'])->name('works');
    Route::post('/country', [CellHookController::class, 'country'])->name('country');
});

// Called by the phone service of a centre, for a missed call. The signature is checked inside.
Route::post('/hooks/calls/{centre}/{hook}', CallHookController::class)->whereUuid(['centre', 'hook'])->middleware('throttle:600,1')->name('hooks.calls');
// Called by the payment service of a centre. The signature is checked inside.
Route::post('/hooks/payments/{centre}/{hook}', PaymentHookController::class)->whereUuid(['centre', 'hook'])->middleware('throttle:600,1')->name('hooks.payments');
