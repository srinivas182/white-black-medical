<?php

declare(strict_types=1);

namespace App\Access;

/** What a person may do inside a centre. A role that is not listed may not. */
enum Ability
{
    case ManageTeam;
    case SeeActivity;
    case ManagePrices;
    case SeePatients;
    case RegisterPatients;
    case SeeBills;
    case MakeBills;
    case ApproveDiscounts;
    case CorrectBills;
    case SetBills;
    case SeeAllDrawers;
    case SeeIncome;
    case KeepSafe;
    case AgreeToDrawers;
    case GiveMoneyBack;
    case SeeDiary;
    case BookVisits;
    case PlanDiary;
    case ReadVisitForms;
    case GiveCare;
    /** The story of a patient with the notes. */
    case ReadNotes;
    case WriteNotes;
    /** The chart of teeth and plans with a price. A dentist or a hygienist: the centre decides who does what. */
    case TreatTeeth;
    /** Eye tests, prescriptions for glasses, orders. */
    case TestEyes;
    /** Goals, sessions and exercises. */
    case GiveTherapy;
    /** Private files with an extra lock. Not even an owner opens them. */
    case Counsel;
    /** Writes down births, and looks at mother and baby. */
    case CareForBirths;
    /** Goes to homes, and sees the own list. */
    case GoRound;
    /** Writes emergency trips, and takes patients over from a crew. */
    case RideAlong;
    /** Sends somebody to a home, and answers what comes back. */
    case PlanRounds;
    /** Asks for tests of the laboratory. */
    case OrderTests;
    /** Asks the patient for name and birth date, labels and takes samples, packs a bag. */
    case TakeSamples;
    /** Says for the own laboratory that a sample is there, or refuses it. */
    case ReceiveSamples;
    /** Types what a machine shows, and checks the machine. */
    case TypeResults;
    /** Compares what somebody else typed, and lets it out. */
    case ReleaseResults;
    /** Lets the patient see a result, with own words beside it. */
    case ShowResults;
    /** Laboratories, and what their handbook says about each test. */
    /** The signature of a pathologist, for tests where the laboratory wants one. */
    case SignResults;
    case SetUpLab;
    /** Looks after the laboratory: in time, corrections, repairs with proof, and methods. */
    case KeepLab;
    /** Signs that a test is right in our program, after two systems worked side by side. */
    case SignLabTrial;
    /** One page for whoever decides when the old systems are switched off. Numbers only. */
    case SeeSwitching;
    /** Where each sample is, with the names of the tests. */
    case SeeSamples;
    /** Lists of the machines that make pictures, with names and what is pictured. */
    case SeeImages;
    /** Has things to do for patients, with a day. */
    case FollowUp;
    /** Asks the medical aid, and writes down what the patient agreed to. */
    case CheckBenefits;
    /** Repairs claims and says that one is finished. Sees codes, never notes. */
    case WorkClaims;
    /** Confirms the codes of the own patients. */
    case ConfirmCodes;
    /** Writes an example that helps colleagues with codes, and signs it. */
    case TeachCodes;
    /** How well the help with codes works, for the whole centre. */
    case SeeCodeNumbers;
    /** Asks for an X-ray or a scan. */
    case OrderImages;
    /** Gives a time at a machine, and says that somebody is here. */
    case PlanImages;
    /** Asks the questions, makes the picture, writes down the dose. With a beam or a magnet only registered people: see ImageSetup. */
    case TakeImages;
    /** After an answer that stops: go on, or not. */
    case DecideImages;
    /** Machines, kinds of pictures and questions. */
    case SetUpImages;
    /** The register that an inspector of radiation asks for. */
    case SeeImageRegister;
    /** Plans who goes to a patient for samples. Sees how many tubes, never which tests. */
    case PlanPickups;
    /** Lets an inspector in, and says who repairs what was found. */
    case KeepInspections;
    /** What inspectors see and found. */
    case SeeInspections;
    /** Asks an ambulance service for a trip. This is never the emergency number. */
    case AskAmbulances;

    /** Decides which ambulance services can be asked. */
    case KeepAmbulances;

    /** Looks after patients in the first hour of the emergency department. */
    case RunFirstHour;
    /** Writes sets and the order of a handover for the emergency department. */
    case WriteHourForms;
    /** Signs them. A doctor who did not write it. */
    case SignHourForms;
    /** Sees who comes for an operation and what these people have answered at home, and writes down what they say. */
    case PrepareOperations;
    /** Reads an answer that needs somebody, answers questions of patients, and compares a language. */
    case AnswerBeforeOperation;
    /** Writes what the hospital says about an operation: parts, questions and hours without food. */
    case WriteOperationSheets;
    /** Signs it. A doctor who did not write it. */
    case SignOperationSheets;
    /** Runs a ward: staff against need, who came, whom to ask. */
    case LeadWards;
    /** Says how much care a patient needs, and which risks stand at the bed. */
    case GradeCare;
    /** Writes the levels of care, the numbers and the risks of the hospital. */
    case WriteLeadRules;
    /** Signs them. Somebody who did not write them. */
    case SignLeadRules;
    /** Sees who goes home, listens when somebody says it back, gives the page, answers questions from home, and compares a language. */
    case SeeHomePages;
    /** Writes the page of a patient, and the sheets of the hospital. */
    case WriteHomePages;
    /** Signs them. A doctor. */
    case SignHomePages;
    /** Sees the list of operations, and what the ward has to do afterwards. */
    case SeeTheatre;
    /** Puts an operation on the list, and changes it. */
    case KeepTheatre;
    /** Talks with the patient before an operation, and writes down the yes. */
    case TakeConsent;
    /** Operates, marks, and signs the note. */
    case Operate;
    /** Reads the check aloud and writes the answers. */
    case CheckTheatre;
    /** Writes a note of an operation, for whoever operated to sign. */
    case WriteOperationNote;
    /** Writes down what an operation used, and when it began and ended. */
    case UseTheatreThings;
    /** Finds who carries which batch, and sees what stands open with vendors. */
    case FindImplants;
    /** Says that something brought by a vendor was ordered or paid. */
    case SettleTheatreThings;
    /** Says which monitor is with which patient, and types numbers by hand. */
    case ConnectMonitors;

    /** Looks before an anaesthesia, gives it and signs its record. */
    case GiveSleep;

    /** Looks after people who wake up, and takes the score. */
    case WatchWaking;
    /** Keeps the list of monitors, what their codes mean, and their keys. */
    case SetUpMonitors;
    /** Signs what the hospital counts in an operation. Never the person who wrote it. */
    case SignCounts;
    /** Puts an operation into a room at a time, with team and tools. */
    case PlanTheatre;
    /** Keeps the rooms and the tools of which there is only one. */
    case SetUpTheatre;
    /** Writes the words of a consent and the check of the hospital. */
    case WriteTheatreForms;
    /** Signs them. A doctor who did not write it. */
    case SignTheatreForms;
    /** Sees what happens with the money after an emergency. The care team writes what was done, the desk who pays. */
    case SeeAfterCare;
    /** Lets employers in and ends it, with prices. */
    case KeepEmployers;
    /** Decides if somebody is fit for work, and signs. */
    case SignFitness;
    /** Invoices to employers. */
    case BillEmployers;
    case SeeScripts;
    /** Writes and signs prescriptions. Nurses with a permit and dentists come later: the law gives each own limits. */
    case Prescribe;
    case SeeOnline;
    /** Opens the room of an online visit: chat, photos and call. */
    case HoldOnline;
    case SeeQueue;
    case ConnectScreens;
    case SeeMessages;
    case ManageConnections;
    case SetLook;
    case AgreeToMoneyChange;
    case BuyPackage;
    case AskForPackage;
    case SeeStore;
    /** Say yes to buying. A practice manager only up to the limit of the owner: see BuyDesk. */
    case ApproveBuying;
    case SetBuyLimit;
    case PayOrders;
    /** What lies on the own shelves, without names of patients. */
    case SeeShelf;
    /** Goods in, moving, counting, throwing away, pulling back a batch. */
    case KeepShelf;
    /** Prepares medicine of a prescription, and writes in the book for controlled medicines. To hand it out, an own licence is needed too: see Dispensary. */
    case Dispense;
    /** The machines of the centre. Whoever sees one can take it out of use. */
    case SeeMachines;
    /** Adds machines, asks vendors for help, signs reports, and lets a machine work again. */
    case KeepMachines;
    /** Counted groups, never names. What a report may count hangs on the other abilities too: see ReportDesk. */
    case SeeReports;
    /** Takes ways of working from other centres, and lends the own ones. No patient stands in them. */
    case UseLibrary;
    /** Reads what others have learned, and tells own lessons. No patient stands in them. */
    case UseLessons;
    /** Costs, the file of the bank and the months: see Months for the update switch. */
    case SeeFinance;
    /** Say yes to a cost that somebody else wrote. A practice manager up to the limit for buying: see Costs. */
    case ApproveCosts;
    /** What each doctor gets. Not for a practice manager: it is the pay of a colleague. */
    case SeeShares;
    /** What is agreed with a doctor. */
    case SetShares;
    /** Open a closed month again, with a reason. */
    case OpenMonths;
    /** Days off, first and last day, training and papers of the team. No pay. */
    case LookAfterPeople;
    /** Takes calls, checks who it is, books by phone. */
    case AnswerCalls;
    /** Calls back: a desk sees all, the care team only what is theirs. */
    case SeeCalls;
    /** Brings in an old list of patients, and takes it back. */
    case BringInPatients;
    case LetHqIn;
    /** Everybody who works here. */
    case ReportIncident;
    /** Incidents, unusual looks, papers that end. */
    case HandleSafety;
    /** Looks around with a list. */
    case LookAround;
    /** Who has which infection. The name of a patient only for who may see patients. */
    case SeeInfections;

    /** Writes down wards, beds and shifts. */
    case SetUpWards;
    /** How many beds are free, and who works where. No patient. */
    case SeeBeds;
    /** Who lies in which bed. */
    case SeeStays;
    /** Why somebody lies here. */
    case ReadStays;
    /** Asks for a bed for a patient, and says that somebody may go. The hospital gives these roles only to people who may decide it. */
    case AskStay;
    /** Writes down who comes on which day, and that somebody has arrived. */
    case PlanStays;
    /** Writes what a stay will cost most likely. */
    case CountStays;
    case WriteStayBills;
    /** Compares the bills of stays with the ones of the system of before. */
    case CheckBills;

    /** Works on the claim of a whole stay. Sees no code and no note, only what is there and what is missing. */
    case SeeStayClaims;
    /** Gives a bed, and moves somebody to another one. */
    /** Look who somebody is, print the band, and keep things. */
    case AdmitPeople;
    /** Write down what a medical aid said about a stay. */
    case AskPermissions;
    /** Ask for a deposit, and write down that it came. */
    case TakeDeposits;
    /** Write what a stay costs. Nobody uses it before a second person said yes. */
    case WriteStayPrices;
    case AgreeStayPrices;
    /** Decide who opens patients of which ward. */
    case SetWardAccess;
    /** Look at every "I need it now". */
    case CheckOpenings;
    /** Sends news to the family, when there is a yes. */
    case TellFamily;
    /** Writes when people may visit. */
    case SetVisits;
    case GiveBeds;
    /** Writes down that somebody has gone. */
    case EndStays;
    /** Says that a bed is clean, broken, or can be used again. */
    case CleanBeds;
    /** Plans who works on which ward. */
    case PlanWards;
    /** The page of the round: who was seen, tasks, and calls to a doctor. */
    case SeeRound;
    /** Goes on a round: orders on the ward, answers a call, signs a set. */
    case RoundWards;
    /** Writes sets of orders. A doctor signs them. */
    case WriteSets;
    /** Writes how long an answer may take, and who is next. */
    case SetCallRules;
    /** Prints the list of a ward, and types in later what stood on paper. */
    case UseWardPaper;
    /** Phone numbers for the ward, and how often it practises. */
    case SetWardPaper;
    /** Looks up colleagues in the register of the council, and writes down what stood there. */
    case KeepRegister;
    /** Fills papers that the country asks for. Some of them need a doctor. */
    case WriteLocalPapers;
    case SignLocalAsDoctor;
    /** Sees how theatre and emergency begin with real work, writes the talk of the day, and what was done. */
    case SeeStart;
    /** Writes the list, the day and the names for the beginning of theatre and emergency, and says that it begins or goes back. */
    case LeadStart;
    /** Can be named as the one who looks at it for the doctors, or for the nurses. */
    case LeadStartAsDoctor;
    case LeadStartAsNurse;
    /** Plans, begins, stops and prolongs the pilot of a ward. */
    case RunPilot;
    /** Talks each day, types the chart of the old system, and says why something is different. */
    case ComparePilot;
    /** Can be named as the one who looks at a pilot for the doctors, or for the nurses. */
    case LeadPilotAsDoctor;
    case LeadPilotAsNurse;
    /** Takes part when a failure is practised, and calls the support at any hour. */
    case SeeFailures;
    /** Writes and agrees plans for a failure, and leads a practice. */
    case LeadFailures;
    /** Where patients stop in the app, and what they ask. Sums only. */
    case SeePatientApp;
    /** Tasks by the hour, measuring on the ward, who looks after whom. */
    case NurseWards;
    /** Writes the warning score of the hospital. Another person signs, who goes on rounds. */
    case WriteScores;
    /** Needs of patients on the ward, their meals, and what they may know about the day. */
    case CareForDay;
    /** Who eats what: the list of the kitchen. */
    case SeeMeals;
    /** Reads and answers what families say. */
    case HearFamilies;
    /** The list of jobs of the hospital: places, never an illness. */
    case SeeJobs;
    /** Asks for a porter, for cleaning or for the kitchen. */
    case AskJobs;
    /** Takes jobs. The name of a patient comes only with the own job. */
    case DoJobs;
    /** Writes which jobs there are, and what can hold people back. */
    case SetUpJobs;
    /** Brings the trays. */
    case BringMeals;
    /** What holds people back from going home, and how they come home. */
    case HelpLeave;
    /** Writes meals, dishes and kinds of food. */
    case SetMeals;
    /** Medicines of a stay, and the list from home. */
    case SeeStayMedicines;
    /** Writes and signs medicines for a stay, and stops them. */
    case OrderStayMedicines;
    /** Looks at each medicine, asks, and proposes a dose. */
    case CheckStayMedicines;
    /** Writes and signs who has to be looked at first. */
    case WriteMedicineRisks;
    /** Cupboards of the wards: what lies there. */
    case SeeCupboards;
    /** Takes something for a patient, counts, receives, and is the second name. */
    case UseCupboards;
    /** Scans a band and a medicine on the ward, and tests a scanner. */
    case ScanOnWards;
    /** Devices, the size of labels, and how scanning goes. */
    case SetUpScans;
    /** Says that a box is what doctors write under another name. A second person signs it. */
    case WriteScanNames;
    /** Writes down what a patient got, refused or did not get. */
    case GiveMedicines;
    /** Sees the round: also whoever only looks. */
    case SeeMedicineRound;
    /** Writes when a medicine is late, and which ones need two people. */
    case WriteRoundRule;
    /** Fills them up from the shelf, and takes back. */
    case FillCupboards;
    /** Opens and closes them, and writes how many should lie there. */
    case SetUpCupboards;
    /** The health passport, when the patient shares it. */
    case OpenPassports;

    private const array DESK = ['centre-owner', 'practice-manager', 'receptionist'];

    private const array CARE = [
        'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'paramedic', 'dentist-and-oral-hygienist', 'optometrist',
        'allied-health-therapist', 'counsellor-psychologist-or-social-worker', 'community-health-worker',
    ];

    /** They open only people who have a stay, see WardGate::known(). */
    private const array WARD_STAFF = ['ward-doctor', 'ward-nurse'];

    private const array SAMPLES = ['doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'paramedic', 'dentist-and-oral-hygienist', 'sample-collector', 'lab-technologist', ...self::WARD_STAFF];

    private const array BED_CARE = ['doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'ward-nurse', 'ward-manager', 'ward-doctor', 'emergency-nurse-and-doctor'];

    private const array BED_WORK = ['admissions-clerk', 'bed-manager', 'case-manager', 'discharge-coordinator'];

    private const array IMAGES = ['radiographer-or-sonographer', 'radiologist'];

    /** The code of practice: a medical practitioner, or a registered health professional who has learned it. */
    private const array ASK_IMAGES = ['doctor-and-solo-gp', 'clinical-associate', 'midwife', 'dentist-and-oral-hygienist', 'ward-doctor'];

    private const array LAB = ['sample-collector', 'lab-technologist', 'pathologist', 'laboratory-quality-lead'];

    /** The module this belongs to. Null: every package has it. */
    public function module(): ?string
    {
        return match ($this) {
            self::SeeDiary, self::BookVisits, self::PlanDiary, self::ReadVisitForms => 'diary',
            self::SeeQueue, self::ConnectScreens => 'queue',
            self::SeeOnline, self::HoldOnline => 'video',
            default => null,
        };
    }

    /**
     * Works on the wards, and gives no other care here. Such a person opens nobody who has no stay.
     *
     * @param  list<string>  $roles
     */
    public static function onWardsOnly(array $roles): bool
    {
        return array_intersect($roles, self::WARD_STAFF) !== [] && array_intersect($roles, self::CARE) === [];
    }

    /** @param  list<string>  $roles */
    public function allowed(array $roles): bool
    {
        if ($this === self::ReportIncident) {
            return $roles !== [];
        }

        return array_intersect($roles, match ($this) {
            self::ManageTeam, self::SeeActivity, self::ManagePrices, self::ApproveDiscounts, self::CorrectBills, self::AgreeToDrawers, self::GiveMoneyBack, self::AgreeToMoneyChange, self::AskForPackage, self::LetHqIn, self::SeeMessages, self::PlanDiary, self::ApproveBuying, self::ApproveCosts => ['centre-owner', 'practice-manager'],
            self::SetBills, self::ManageConnections, self::SetLook, self::BuyPackage, self::SetBuyLimit, self::SetShares, self::OpenMonths => ['centre-owner'],
            self::SeeAllDrawers, self::SeeIncome, self::KeepSafe, self::PayOrders, self::SeeFinance => ['centre-owner', 'practice-manager', 'centre-finance'],
            self::SeeShares => ['centre-owner', 'centre-finance'],
            self::MakeBills, self::CheckBenefits => [...self::DESK, 'billing-and-claims'],
            self::WorkClaims => ['centre-owner', 'practice-manager', 'billing-and-claims'],
            self::SeeBills => [...self::DESK, 'billing-and-claims', 'centre-finance'],
            self::SeeDiary, self::BookVisits, self::SeeQueue, self::SeeOnline => [...self::DESK, ...self::CARE],
            // What a patient wrote about medicines and allergies is for the people who give care.
            self::ReadVisitForms, self::GiveCare => self::CARE,
            // A community health worker sees vitals and treatment, not what a doctor or counsellor thinks.
            self::Prescribe => ['doctor-and-solo-gp'],
            self::TreatTeeth => ['dentist-and-oral-hygienist'],
            self::TestEyes => ['optometrist'],
            self::GiveTherapy => ['allied-health-therapist'],
            self::Counsel => ['counsellor-psychologist-or-social-worker'],
            self::CareForBirths => ['midwife', 'nurse', 'doctor-and-solo-gp', 'clinical-associate'],
            self::PlanRounds => ['doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife'],
            self::RideAlong => ['paramedic', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife'],
            self::GoRound => ['community-health-worker', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife'],
            self::OrderTests => ['doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'dentist-and-oral-hygienist', 'ward-doctor'],
            self::TakeSamples => self::SAMPLES,
            self::ReceiveSamples => ['doctor-and-solo-gp', 'nurse', ...self::LAB],
            self::SeeSamples => [...self::SAMPLES, ...self::LAB],
            self::TypeResults => ['lab-technologist', 'doctor-and-solo-gp', 'clinical-associate', 'nurse'],
            self::ReleaseResults => ['lab-technologist', 'pathologist', 'laboratory-quality-lead', 'doctor-and-solo-gp'],
            self::SignResults => ['pathologist'],
            self::ShowResults => ['doctor-and-solo-gp', 'clinical-associate', 'dentist-and-oral-hygienist', 'ward-doctor'],
            self::TeachCodes => ['doctor-and-solo-gp'],
            self::SeeCodeNumbers => ['centre-owner', 'practice-manager'],
            self::PlanPickups => ['centre-owner', 'practice-manager', 'receptionist', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'sample-collector', 'lab-or-imaging-manager'],
            self::KeepInspections => ['centre-owner', 'practice-manager'],
            self::SeeInspections => ['centre-owner', 'practice-manager', 'quality-lead', 'laboratory-quality-lead', 'lab-or-imaging-manager'],
            self::AskAmbulances => ['centre-owner', 'practice-manager', 'receptionist', 'paramedic', ...self::BED_CARE, ...self::BED_WORK],
            self::KeepAmbulances => ['centre-owner', 'practice-manager', 'bed-manager'],
            self::RunFirstHour => ['doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'ward-nurse', 'ward-doctor', 'emergency-nurse-and-doctor'],
            self::WriteHourForms => ['doctor-and-solo-gp', 'ward-doctor', 'emergency-nurse-and-doctor', 'ward-manager', 'quality-lead'],
            // The role of the emergency department is for nurses and doctors together. Who signs needs the role of a doctor.
            self::SignHourForms => ['doctor-and-solo-gp', 'ward-doctor'],
            self::PrepareOperations, self::AnswerBeforeOperation => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse', 'ward-nurse', 'ward-manager'],
            self::WriteOperationSheets => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse', 'quality-lead'],
            self::SignOperationSheets => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist'],
            self::LeadWards => ['practice-manager', 'ward-manager'],
            self::GradeCare => self::BED_CARE,
            self::WriteLeadRules => ['practice-manager', 'ward-manager', 'quality-lead'],
            self::SignLeadRules => ['ward-manager', 'quality-lead', 'ward-doctor', 'doctor-and-solo-gp'],
            self::SeeHomePages, self::WriteHomePages => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'ward-nurse', 'ward-manager', 'discharge-coordinator'],
            self::SignHomePages => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon'],
            self::SeeTheatre => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse', 'ward-nurse', 'ward-manager'],
            self::KeepTheatre => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse'],
            self::TakeConsent, self::SignTheatreForms => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist'],
            self::Operate => ['surgeon', 'doctor-and-solo-gp'],
            self::CheckTheatre => ['doctor-and-solo-gp', 'surgeon', 'anaesthetist', 'theatre-nurse', 'theatre-manager'],
            self::WriteOperationNote => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'theatre-nurse'],
            self::UseTheatreThings => ['doctor-and-solo-gp', 'surgeon', 'anaesthetist', 'theatre-nurse', 'theatre-manager'],
            self::GiveSleep => ['doctor-and-solo-gp', 'anaesthetist'],
            self::WatchWaking => ['doctor-and-solo-gp', 'anaesthetist', 'theatre-nurse'],
            self::ConnectMonitors => ['doctor-and-solo-gp', 'surgeon', 'anaesthetist', 'theatre-nurse', 'theatre-manager'],
            self::SetUpMonitors, self::SetUpTheatre => ['theatre-manager'],
            self::SignCounts => ['doctor-and-solo-gp', 'surgeon', 'anaesthetist', 'theatre-manager'],
            self::PlanTheatre => ['doctor-and-solo-gp', 'surgeon', 'anaesthetist', 'theatre-nurse', 'theatre-manager'],
            self::FindImplants => ['doctor-and-solo-gp', 'surgeon', 'theatre-nurse', 'theatre-manager', 'hospital-pharmacist', 'stock-and-dispensary', 'quality-lead'],
            self::SettleTheatreThings => ['theatre-manager', 'stock-and-dispensary'],
            self::WriteTheatreForms => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse', 'quality-lead'],
            self::SeeAfterCare => [...self::DESK, 'billing-and-claims', 'centre-finance', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'ward-nurse', 'ward-doctor', 'emergency-nurse-and-doctor'],
            self::KeepEmployers => ['centre-owner', 'practice-manager'],
            self::SignFitness => ['doctor-and-solo-gp'],
            self::BillEmployers => ['centre-owner', 'practice-manager', 'centre-finance', 'billing-and-claims'],
            self::KeepLab => ['centre-owner', 'practice-manager', 'lab-or-imaging-manager', 'laboratory-quality-lead', 'pathologist'],
            self::SignLabTrial => ['laboratory-quality-lead', 'pathologist'],
            self::SeeSwitching => ['centre-owner', 'practice-manager'],
            self::SetUpLab => ['centre-owner', 'practice-manager', 'lab-technologist', 'lab-or-imaging-manager', 'laboratory-quality-lead'],
            self::OrderImages => self::ASK_IMAGES,
            self::PlanImages => ['centre-owner', 'practice-manager', 'receptionist', 'lab-or-imaging-manager', ...self::IMAGES],
            self::TakeImages => ['doctor-and-solo-gp', 'midwife', ...self::IMAGES],
            self::DecideImages => ['doctor-and-solo-gp', 'radiologist'],
            self::SeeImages => ['centre-owner', 'practice-manager', 'receptionist', 'nurse', 'lab-or-imaging-manager', ...self::ASK_IMAGES, ...self::IMAGES],
            self::SetUpImages => ['centre-owner', 'practice-manager', 'lab-or-imaging-manager', ...self::IMAGES],
            self::SeeImageRegister => ['centre-owner', 'practice-manager', 'lab-or-imaging-manager', ...self::IMAGES],
            self::ReadNotes, self::FollowUp, self::WriteNotes => [...array_values(array_diff(self::CARE, ['community-health-worker'])), ...self::WARD_STAFF],
            self::HoldOnline, self::SeeScripts => array_values(array_diff(self::CARE, ['community-health-worker'])),
            // Who treats in a hospital answers for the codes of a stay.
            self::ConfirmCodes => [...array_values(array_diff(self::CARE, ['community-health-worker'])), 'surgeon', 'ward-doctor', 'anaesthetist'],
            self::OpenPassports => [...self::CARE, ...self::WARD_STAFF],
            // Finance pays the orders.
            self::SeeStore => ['centre-owner', 'practice-manager', 'stock-and-dispensary', 'centre-finance', ...self::CARE],
            self::SeeShelf => ['centre-owner', 'practice-manager', 'stock-and-dispensary', ...self::CARE],
            self::KeepShelf => ['centre-owner', 'practice-manager', 'stock-and-dispensary', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'paramedic', 'dentist-and-oral-hygienist'],
            self::Dispense => ['doctor-and-solo-gp', 'nurse', 'stock-and-dispensary'],
            self::SeeMachines => ['centre-owner', 'practice-manager', 'stock-and-dispensary', 'quality-lead', ...self::CARE],
            self::KeepMachines => ['centre-owner', 'practice-manager', 'stock-and-dispensary', 'quality-lead'],
            self::UseLibrary => ['centre-owner', 'practice-manager', 'quality-lead'],
            self::UseLessons => ['centre-owner', 'practice-manager', 'quality-lead', 'ward-manager', 'laboratory-quality-lead'],
            self::SeeReports => ['centre-owner', 'practice-manager', 'centre-finance', 'quality-lead'],
            self::LookAfterPeople => ['centre-owner', 'practice-manager', 'human-resources'],
            self::AnswerCalls => [...self::DESK, 'call-centre-agent'],
            self::SeeCalls => [...self::DESK, 'call-centre-agent', ...self::CARE],
            self::BringInPatients => ['centre-owner', 'practice-manager'],
            self::HandleSafety => ['centre-owner', 'practice-manager', 'quality-lead'],
            self::LookAround => ['centre-owner', 'practice-manager', 'quality-lead', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'dentist-and-oral-hygienist'],
            // An owner or manager sees the numbers. Who is ill is for the care team and the quality lead.
            self::SeeInfections => ['quality-lead', 'doctor-and-solo-gp', 'clinical-associate', 'nurse', 'midwife', 'paramedic'],
            self::SetUpWards => ['centre-owner', 'practice-manager', 'bed-manager'],
            self::SeeBeds => [...self::DESK, ...self::BED_CARE, ...self::BED_WORK, 'community-health-worker', 'human-resources', 'theatre-manager', 'surgeon', 'theatre-nurse', 'anaesthetist', 'hospital-pharmacist', 'porter-cleaning-and-kitchen'],
            self::SeeStays => ['centre-owner', 'practice-manager', ...self::BED_CARE, ...self::BED_WORK],
            self::ReadStays => [...self::BED_CARE, 'case-manager'],
            self::AskStay => ['doctor-and-solo-gp', 'ward-doctor', 'emergency-nurse-and-doctor', 'midwife'],
            self::PlanStays => ['doctor-and-solo-gp', 'ward-doctor', 'practice-manager', 'admissions-clerk', 'bed-manager'],
            self::CountStays => ['centre-owner', 'practice-manager', 'admissions-clerk', 'case-manager'],
            self::SeeStayClaims => ['centre-owner', 'practice-manager', 'case-manager', 'billing-and-claims'],
            self::CheckBills => ['centre-owner', 'practice-manager', 'centre-finance', 'case-manager', 'billing-and-claims'],
            self::WriteStayBills => ['centre-owner', 'practice-manager', 'admissions-clerk', 'case-manager', 'billing-and-claims'],
            self::AdmitPeople => ['practice-manager', 'admissions-clerk', 'bed-manager', 'ward-manager', 'ward-nurse', 'emergency-nurse-and-doctor'],
            self::AskPermissions => ['practice-manager', 'admissions-clerk', 'case-manager'],
            self::TakeDeposits => ['centre-owner', 'practice-manager', 'admissions-clerk'],
            self::WriteStayPrices => ['centre-owner', 'practice-manager', 'centre-finance', 'case-manager'],
            self::AgreeStayPrices => ['centre-owner', 'practice-manager', 'centre-finance'],
            self::SetWardAccess => ['centre-owner', 'practice-manager'],
            self::CheckOpenings => ['centre-owner', 'practice-manager', 'ward-manager', 'quality-lead'],
            self::TellFamily => ['doctor-and-solo-gp', 'ward-doctor', 'emergency-nurse-and-doctor', 'midwife', 'nurse', 'ward-nurse', 'ward-manager'],
            self::SetVisits => ['centre-owner', 'practice-manager', 'bed-manager', 'ward-manager'],
            self::GiveBeds => ['practice-manager', 'admissions-clerk', 'bed-manager', 'ward-manager'],
            self::EndStays => ['practice-manager', 'admissions-clerk', 'bed-manager', 'ward-manager', 'ward-nurse', 'discharge-coordinator'],
            self::CleanBeds => ['porter-cleaning-and-kitchen', 'bed-manager', 'ward-manager', 'ward-nurse', 'nurse'],
            self::PlanWards => ['centre-owner', 'practice-manager', 'ward-manager', 'human-resources'],
            self::SeeRound => self::BED_CARE,
            self::RoundWards => ['doctor-and-solo-gp', 'ward-doctor'],
            self::WriteSets => ['doctor-and-solo-gp', 'ward-doctor', 'ward-manager'],
            self::SetCallRules => ['centre-owner', 'practice-manager'],
            self::UseWardPaper => self::BED_CARE,
            self::NurseWards => self::BED_CARE,
            self::CareForDay => self::BED_CARE,
            self::SeeMeals => [...self::BED_CARE, 'centre-owner', 'practice-manager', 'porter-cleaning-and-kitchen'],
            self::HearFamilies => ['centre-owner', 'practice-manager', 'quality-lead', 'ward-manager'],
            self::SeeJobs => [...self::BED_CARE, ...self::BED_WORK, 'centre-owner', 'practice-manager', 'porter-cleaning-and-kitchen', 'theatre-manager', 'theatre-nurse'],
            self::AskJobs => [...self::BED_CARE, ...self::BED_WORK, 'practice-manager', 'theatre-manager', 'theatre-nurse'],
            self::DoJobs => ['porter-cleaning-and-kitchen', 'nurse', 'ward-nurse'],
            self::SetUpJobs => ['centre-owner', 'practice-manager', 'bed-manager', 'ward-manager'],
            self::BringMeals => ['porter-cleaning-and-kitchen', 'nurse', 'ward-nurse', 'ward-manager'],
            self::HelpLeave => [...self::BED_CARE, ...self::BED_WORK, 'practice-manager'],
            self::SetMeals => ['centre-owner', 'practice-manager', 'ward-manager', 'porter-cleaning-and-kitchen'],
            self::SeeStayMedicines => [...self::BED_CARE, 'hospital-pharmacist'],
            self::OrderStayMedicines => ['doctor-and-solo-gp', 'ward-doctor'],
            self::CheckStayMedicines => ['hospital-pharmacist'],
            self::WriteMedicineRisks => ['hospital-pharmacist', 'doctor-and-solo-gp', 'ward-doctor', 'ward-manager', 'quality-lead'],
            self::SeeCupboards => [...self::BED_CARE, 'hospital-pharmacist', 'stock-and-dispensary', 'centre-owner', 'practice-manager'],
            self::UseCupboards => self::BED_CARE,
            self::ScanOnWards => [...self::BED_CARE, 'hospital-pharmacist'],
            self::SetUpScans => ['centre-owner', 'practice-manager', 'bed-manager', 'ward-manager', 'hospital-pharmacist'],
            self::WriteScanNames => ['hospital-pharmacist'],
            self::GiveMedicines => self::BED_CARE,
            self::SeeMedicineRound => [...self::BED_CARE, 'hospital-pharmacist'],
            self::WriteRoundRule => ['hospital-pharmacist', 'ward-manager'],
            self::FillCupboards => ['hospital-pharmacist', 'stock-and-dispensary'],
            self::SetUpCupboards => ['hospital-pharmacist', 'stock-and-dispensary', 'ward-manager', 'practice-manager', 'centre-owner'],
            self::WriteScores => ['doctor-and-solo-gp', 'ward-doctor', 'ward-manager', 'quality-lead'],
            self::KeepRegister => ['centre-owner', 'practice-manager', 'human-resources', 'quality-lead'],
            self::WriteLocalPapers => [...self::CARE, 'ward-nurse', 'ward-manager', 'ward-doctor', 'surgeon', 'anaesthetist'],
            self::SignLocalAsDoctor => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist'],
            self::SeeStart => [...self::BED_CARE, 'surgeon', 'anaesthetist', 'theatre-manager', 'theatre-nurse', 'centre-owner', 'practice-manager', 'quality-lead'],
            self::LeadStart => ['centre-owner', 'practice-manager', 'quality-lead', 'theatre-manager', 'ward-manager'],
            self::LeadStartAsDoctor => ['doctor-and-solo-gp', 'ward-doctor', 'surgeon', 'anaesthetist'],
            self::LeadStartAsNurse => ['nurse', 'ward-nurse', 'ward-manager', 'theatre-nurse', 'theatre-manager', 'emergency-nurse-and-doctor'],
            self::ComparePilot => self::BED_CARE,
            self::LeadPilotAsDoctor => ['doctor-and-solo-gp', 'ward-doctor'],
            self::LeadPilotAsNurse => ['ward-manager', 'ward-nurse', 'nurse', 'midwife'],
            self::SetWardPaper, self::LeadFailures, self::RunPilot, self::SeePatientApp => ['centre-owner', 'practice-manager', 'ward-manager', 'quality-lead'],
            self::SeeFailures => [...self::BED_CARE, 'centre-owner', 'practice-manager', 'quality-lead', 'bed-manager', 'receptionist'],
            self::RegisterPatients, self::ConnectScreens => self::DESK,
            self::SeePatients => [...self::DESK, ...self::CARE, 'billing-and-claims'],
        }) !== [];
    }
}
