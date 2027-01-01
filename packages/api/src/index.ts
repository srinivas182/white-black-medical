import type { HospitalTime, MyHospitalPage } from '@bwm/domain/hospital-app';
import type { Hard, MySaysPage, SayAbout } from '@bwm/domain/family-says';
import type { MyImplantPage } from '@bwm/domain/theatre-stock';
import type { MyHomePage } from '@bwm/domain/going-home';
import type { MyOperationPage } from '@bwm/domain/before-operation';
import { setLand } from '@bwm/domain/place';
import type { AskRow, AskStart } from '@bwm/domain/repeat';
import type { MyWork } from '@bwm/domain/employers';
import type { DayBoard, MyDayPage, NeedKind } from '@bwm/domain/hospital-day';
import type { GiveKind, GiveSheet, GivingBoard } from '@bwm/domain/medicine-round';
import type { Scan, ScanHome } from '@bwm/domain/ward-scan';
import type { Cupboard, CupboardBoard, StayItems } from '@bwm/domain/ward-stock';
import type { MedicineBoard, MedicineSheet, MyMedicinePage, TalkKind } from '@bwm/domain/stay-medicines';
import type { MyFamilyPage, NewsTopic } from '@bwm/domain/family-news';
import type { MyStayPage, StayAbout, StayHealth } from '@bwm/domain/stay-ahead';
import type { MySystems } from '@bwm/domain/exchange';
import type { CollectDay, PickupStep } from '@bwm/domain/collect';
import type { ExerciseTick, MyTreatment } from '@bwm/domain/specialists';
import type { Help, HelpWay, WaitingCheck } from '@bwm/domain/ai-note';
import type { FreeNow, MyNow, MyOffer, MyPackage, VisitPackage } from '@bwm/domain/package';
import type { CardReason, MyCards, NewCard, NewLine, TripPack, TripPage } from '@bwm/domain/trips';
import type { Costs, MyBill, MyBills, VisitCosts } from '@bwm/domain/patient-money';
import type { MyScript, PrescribePage, Prescriber, ScriptFile, ScriptItem, ScriptWarning, ScriptsPage, StopKey } from '@bwm/domain/script';
import type { CrewHome, CrewPlace, DrivingDay, Errand, MachineJob, PickFile, PickRow, WorkJob } from '@bwm/domain/delivery';
import type { RoundAnswer, RoundPack } from '@bwm/domain/people-care';
import type { LabBoard, TakePage } from '@bwm/domain/lab';
import type { MachineBoard } from '@bwm/domain/machines';
import type { HomePage, Tick } from '@bwm/domain/home-care';
import type { MyPlan, PlanBoard } from '@bwm/domain/programmes';
import type { BasketPage, Delivery, OrderFile, OrdersPage, PayWayKey, RequestFile } from '@bwm/domain/order';
import type { PolicyPage, WalkPack } from '@bwm/domain/checks';
import type { HarmKey, IncidentKind, IncidentRow, NoticeFile, NoticeRow } from '@bwm/domain/safety';
import type { CareRoom, EndsAs, KnowsBy, MyRoom, OnlinePage, UsedWay, Want } from '@bwm/domain/room';
import type { ShopPage, ShopProduct, ShopSort } from '@bwm/domain/shop';
import type { MyPicture } from '@bwm/domain/imaging';
import type { MyResultPage, MyResults } from '@bwm/domain/plain';
import type { FollowPage } from '@bwm/domain/follow';
import type { CallStep, RoundBoard, StayRound } from '@bwm/domain/ward-round';
import type { InboxLook, InboxPage } from '@bwm/domain/inbox';
import type { HelpPage } from '@bwm/domain/help';
import type { KnownBy, NewShare, SharedPassport, SharePage, ShareReason } from '@bwm/domain/share';
import type { NoteBody, StoryPage } from '@bwm/domain/note';
import type { PassportPage } from '@bwm/domain/passport';
import type { MeasureKey, TreatmentLine, VitalSet } from '@bwm/domain/vitals';
import type { ShiftBoard, StayChartPage } from '@bwm/domain/ward-nurse';
import type { DrawerState } from '@bwm/domain/drawer';
import type { Urgency } from '@bwm/domain/queue';
import type { Health, VisitState } from '@bwm/domain/visit';
import type { TalkBoard, TalkFile, TalkForm } from '@bwm/domain/talk';
import type { BoardRow, VisitWay, WayShort } from '@bwm/domain/way';
/** Talks to /api/v1. Used by all phone apps, no React in here. */
import type { PullFile, ShelfBoard } from '@bwm/domain/shelf';
import type { BillState, PayWay, RefundState } from '@bwm/domain/bill';

export interface Message { kind: 'done' | 'stopped' | 'failed'; title: string; text: string }
export interface Ordered { order?: { number: number }; doubts?: string[] }
export type Relation = 'self' | 'child' | 'parent' | 'partner' | 'other';
export interface Person { id: string; name: string; first_name: string; last_name: string; birth_date: string; age: number; relation: Relation }
export interface NewPerson { first_name: string; last_name: string; birth_date: string; relation: Relation }
export type Answer = 'yes' | 'no' | 'open';
export interface Privacy {
    questions: { key: string; title: string; text: string; no: string }[];
    people: { id: string; name: string; otherAdult: boolean; answers: Record<string, Answer> }[];
    phones: { id: number; name: string; last: string; here: boolean }[];
    history: { id: number; text: string; at: string }[];
}
export interface Place { id: string; name: string; package: string }
export interface ActivityLine { id: number; actor: string; action: string; details: Record<string, string>; at: string }
/** What a centre chose for itself. The logo is a path on our server: use picture(). */
export interface OwnLook { colour: string | null; logo: string | null }
export interface CentreHome {
    look?: OwnLook;
    centre: { name: string; package: string };
    me: { id: string; name: string; roles: string[] };
    can: { /** The round and calls on the wards. */ round?: boolean; /** Tasks by the hour on the wards. */ wardShift?: boolean; /** What patients need and ask. */ patientDay?: boolean; /** Medicines of a stay. */ stayMedicines?: boolean; /** Cupboards of the wards. */ cupboards?: boolean; /** Scans bands and boxes on a ward. */ wardScan?: boolean; /** What is given when, and what was given. */ medicineRound?: boolean; /** Where samples are. */ samples?: boolean;  team: boolean; activity: boolean; patients: boolean; register: boolean; bills: boolean; makeBills: boolean; diary: boolean; book: boolean; queue?: boolean; online?: boolean; scripts?: boolean; prescribe?: boolean; income?: boolean; care?: boolean; notes?: boolean; store?: boolean };
    /** Keys of new functions that this centre has now. */ new?: string[];
    /** Questions of colleagues, and answers to mine. */ talks?: number | null;
    /** What waits on the own shelf. */ shelf?: number | null;
    /** Tasks, lessons, walks and policies that wait. Null: not here. */ quality?: number | null;
    /** Machines that need somebody. Null: not here. */ machines?: number | null; /** Patients of a care programme who are late. Null: not here. */ overdue?: number | null; /** Work of single professions. */ special?: { rounds?: number | null; trips?: number | null }; /** Samples that are refused, lost or late. Null: not here. */ lab?: number | null; /** Things to do for patients today. Null: not here. */ follow?: number | null; /** Results, questions and patients who wait for this person. Left out: not here. */ results?: number; /** Calls from the wards that wait for this doctor. Null: not here. */ wardCalls?: number | null; /** Tasks of my people on the ward that are late. Null: not here. */ wardLate?: number | null; /** Medicines to look at, or questions of the pharmacist to me. */ medicinesWait?: number; /** To receive, or to look at as the second person. */ cupboardsWait?: number; /** Times of the medicine round that have come, and second looks. */ roundWaits?: number;
    /** Null for roles without the diary. */
    visitsToday: number | null;
    team: { active: number; invited: number };
    roles: { name: string; value: number }[];
    patients: number;
    /** What waits for this person under Safety. */ safety?: number;
    /** Questions of pharmacies. */ asks?: number;
    /** Patients who ask for the next prescription. Null: not here. */ repeats?: number | null;
    /** Patients in the online waiting room. */ online?: number;
    /** Notes that this person began and did not sign. */ drafts?: { patient: string; name: string; at: string }[]; /** Notes that a doctor has to sign, or that a doctor sent back. */ checks?: WaitingCheck[];
    hasPrices: boolean;
    hasAddress: boolean;
    week: { labels: string[]; values: number[] } | null;
    latest: ActivityLine[];
}
export interface PricedService { id: string; name: string; kind: string; minutes: number; cash: number | null; medicalAid: number | null }

export interface PatientLine { id: string; number: number; name: string; birthDate: string; age: number; payer: 'cash' | 'medical_aid'; phone: string | null; /** Nobody at the desk has seen who it is. */ unchecked?: boolean }
export interface MedicalAid { scheme: string; plan: string; member: string; dependant: string }
export interface PatientFile extends PatientLine {
    firstName: string; lastName: string; sex: 'female' | 'male' | 'other'; idKind: string; idNumber: string | null;
    medicalAid: MedicalAid | null; messages: 'yes' | 'no' | 'stop' | null; since: string; /** The patient sees all visits in the app. */ app?: boolean; looks: ActivityLine[];
}
export interface PatientNumbers { all: number; week: number; medicalAid: number; noId: number; seconds: number | null; days: { labels: string[]; values: number[] } }
export interface NewPatient {
    first_name: string; last_name: string; birth_date: string; sex: string; id_kind: string; id_number: string; phone: string; payer: string;
    scheme: string; plan: string; member: string; dependant: string; /** May we send reminders? */ messages?: string; seconds?: number; /** Shown as a possible double, and somebody else. */ not_same?: string[];
}
export interface Double { id: string; number: number; name: string; birthDate: string; why: string; sure: boolean }

export type Payer = 'cash' | 'medical_aid';
export interface BillLine { id: string; number: number; day: string; patient: string; patientId: string; total: number; open: number; state: BillState }
export interface BillFile extends BillLine {
    payer: Payer; vat: number; discount: number;
    details: { centre: string; doctor: string | null; discountReason: string; madeBy: string };
    lines: { id: number; name: string; quantity: number; price: number; amount: number }[];
    payments: { id: string; number: number; way: PayWay; amount: number; day: string; by: string; undoes: boolean }[];
    online: { possible: boolean; /** Somebody has opened the page to pay. */ waits: boolean; refunds: { id: string; amount: number; reason: string; state: RefundState; note: string | null }[] };
    creditNote: { id: string; number: number; reason: string; amount?: number; whole?: boolean } | null; /** Visits paid ahead with this bill. */ package?: string | null;
}
export interface BillsToday {
    bills: BillLine[]; mayApprove: boolean;
    waiting: { id: string; patient: string; asker: string; discount: string; reason: string; total: number }[];
    refunds: { id: string; amount: number; reason: string; asker: string; bill: string; number: number; patient: string }[];
    numbers: { billedToday: number; receivedToday: number; open: number; openCount: number; ways: { name: string; value: number }[]; days: { labels: string[]; values: number[] } };
}
export interface BillForm {
    patient: { id: string; name: string; number: number; payer: Payer; medicalAid: string | null };
    doctors: { id: string; name: string }[];
    services: { id: string; name: string; prices: Record<Payer, Record<string, number | null>> }[];
    freeDiscount: number; addressAbove: number | null;
}
export interface NewBill { key: string; payer: Payer; doctor: string; lines: { service: string; quantity: number }[]; discount: string; reason: string; bill_to: string; /** The total on the screen, in cents. */ expected: number; /** The visit this bill is for. */ visit?: string }

export interface VisitLine { id: string; patient: string; patientId: string; person: string; personId: string; service: string; room: string | null; day: string; time: string; until: string; minutes: number; state: VisitState; since: string | null; /** Booked by the patient. */ online?: boolean; /** The patient stays at home. */ video?: boolean; /** Nobody at the desk has seen who it is. */ unchecked?: boolean }
export type VisitStep = Exclude<VisitState, 'cancelled'>;
export interface VisitFile extends VisitLine { serviceId: string; roomId: string | null; reason: string | null; cancelledBecause: string | null; phone: string | null; arrivedAt: string | null; insideAt: string | null; doneAt: string | null; bill: string | null; next: VisitStep[] }
export interface DiaryDay {
    day: string; today: string; hasHours: boolean; people: { id: string; name: string }[]; visits: VisitLine[];
    week: { day: string; name: string; number: string; count: number }[];
    numbers: { visits: number; waiting: number; /** Minutes from arriving to going in. */ wait: number | null; done: number; missed: number; free: number };
    full: { name: string; value: number }[];
}
export interface VisitForm {
    patient: { id: string; name: string; number: number }; people: { id: string; name: string }[]; services: { id: string; name: string; minutes: number }[]; rooms: { id: string; name: string }[];
    hasHours: boolean; service: string | null; person: string | null; days: { day: string; name: string; number: string; free: number }[]; times: Record<string, { time: string; people: string[] }[]>;
}
export interface DrawerLine { id: string; person: string; state: DrawerState; float: number; openedDay: string; openedAt: string; day: string | null; total: number | null; /** Below zero: too little. Null until it is counted. */ difference: number | null; reason: string | null }
export interface DrawersToday {
    mine: DrawerLine | null; mayStart: boolean; lastFloat: number; all: boolean; waiting: (DrawerLine & { mayAnswer: boolean })[]; open: DrawerLine[]; history: DrawerLine[];
    numbers: { open: number; waiting: number; toSafe: number; closed: number; right: number; difference: number };
    days: { labels: string[]; values: number[] }; people: { name: string; value: number; note: string }[];
}
export interface DrawerFile extends DrawerLine {
    /** The notes and coins of the country, in cents. */ pieces: number[]; note: string | null; byItself: boolean; decidedBy: string | null; may: { count: boolean; /** Small: a reason is enough. */ finish?: boolean; move: boolean; answer: boolean };
    moves: { id: string; amount: number; reason: string; time: string }[];
    counted: null | { cash: number; expected: number; total: number; toSafe: number; ways: { name: string; value: number }[]; counts: { id: string; total: number; difference: number; by: string; time: string }[] };
}
export interface NewVisit { key: string; service: string; person: string; day: string; time: string; room?: string; reason?: string; /** Needed when a visit is moved. */ why?: string }

export interface QueueLine { id: string; visit: string; number: number; patient: string; patientId: string; unchecked: boolean; person: string; personId: string; /** Whoever is free first may call. */ anyone: boolean; service: string; booked: string | null }
export interface QueueInside extends QueueLine { inside: number; planned: number }
export interface QueueNow {
    waiting: (QueueLine & { waited: number; urgency: Urgency; because: string | null; skipped: number; byPatient: boolean; about: number })[];
    rooms: { id: string; name: string; who: QueueInside | null }[]; elsewhere: QueueInside[]; code: string;
    numbers: { waiting: number; longest: number; urgent: number; average: number | null; seen: number; walkIns: number };
    hours: { labels: string[]; came: number[]; waited: number[] }; people: { id: string; name: string }[]; services: { id: string; name: string; minutes: number }[];
}
export interface Income {
    period: 'day' | 'week' | 'month'; before: string; from: string; to: string;
    received: Compared; billed: Compared; visits: Compared;
    ways: { name: string; value: number }[]; doctors: { name: string; value: number }[]; services: { name: string; value: number }[];
    line: { labels: string[]; now: number[]; before: number[] | null };
    open: { total: number; count: number; ages: { name: string; value: number; note: string }[]; payers: { name: string; value: number }[]; oldest: { id: string; number: number; patient: string; day: string; days: number; open: number }[] };
}
export interface Compared { now: number; before: number; /** Null: nothing to compare with. */ percent: number | null }
export interface WalkIn { key: string; service: string; person: string; urgency: Urgency; because: string }
export interface IdCheck { id: { kind: string; number: string } | null; maybe: Double[] }

/** A visit of the family, in the patient app. */
export interface MyVisit { id: string; link: string; centre: string; centreId: string; who: string; whoId: string; staff: string; service: string; day: string; time: string; minutes: number; state: VisitState; ahead: boolean; /** Seen from home. */ video?: boolean }
export interface MyVisitFile extends MyVisit { /** The likely cost, and what was shown when booking. */ cost?: VisitCosts | null; /** The bill of this visit. */ bill?: string | null; staffId: string; serviceId: string; phone: string; town: string; checked: boolean; mayChange: boolean; changeHours: number; mayFill: boolean; health: Health | null; /** From the passport, to start the form with. */ own?: { medicines: string; allergies: string } | null; checkIn?: 'now' | 'early' | 'late' | 'desk' | null; queue?: { number: number; ahead: number; minutes: number; called: boolean; where: string | null } | null; emergency: { title: string; number: string }[] }
export interface MyVisits { next: MyVisit[]; before: MyVisit[]; links: { id: string; centre: string; person: string; checked: boolean }[]; /** Visits paid ahead, or to buy. */ ahead?: boolean }
export interface NewRecord { who: string; kind: 'medicine' | 'allergy'; name: string; how?: string; since?: string; from?: string; what?: string }
export interface CarePage {
    patient: { id: string; name: string; number: number; age: number; birthDate: string; unchecked: boolean; asksPregnancy: boolean };
    visit: { id: string; state: VisitState; /** The bill is made already. */ billed: boolean } | null; told: Health | null; place: { id: string; number: number; urgency: Urgency; because: string | null } | null;
    sets: VitalSet[]; treatments: TreatmentLine[]; services: { id: string; name: string }[]; levels: { on: boolean; /** Tried out on a test system, no doctor said yes. */ test?: boolean; words: Record<string, string>; fromAge: number; source: string };
}
/** Values as they were typed: 36,8 and 36.8 both work. */
export type NewVitals = Partial<Record<MeasureKey | 'awake' | 'air' | 'pregnant' | 'note' | 'time' | 'why', string>> & { key: string; sure?: boolean; taken_out?: boolean };
export interface NewTreatment { key: string; service?: string; what: string; items: { name: string; count: string; batch: string }[] }
export interface BookingPlace { id: string; name: string; town: string; logo?: string | null; /** A doctor takes patients this minute. */ now?: boolean }
export interface MyBooking {
    centre: BookingPlace & { phone: string; look?: OwnLook }; family: { id: string; name: string; /** Never been here. */ first: boolean }[]; services: { id: string; name: string; minutes: number }[]; people: { id: string; name: string }[];
    service: string | null; staff: string | null; days: { day: string; name: string; number: string; free: number }[]; times: Record<string, { time: string; people: string[] }[]>; last: string;
    medicalAids: string[]; emergency: { title: string; number: string }[]; changeHours: number; /** Doctors who take a patient this minute. */ now?: FreeNow[]; /** The likely cost. Null or left out: this centre does not show it. */ costs?: Costs | null;
}
export interface MyWish { staff: string; /** Left out for a visit that starts now. */ day?: string; time?: string; now?: boolean; service?: string; key?: string; who?: string; reason?: string; sex?: string; id_kind?: string; id_number?: string; payer?: string; scheme?: string; member?: string; dependant?: string; /** May the centre send reminders? */ messages?: string }

/** Something the server or the network said no to, already in words for the screen. */
export class ApiError extends Error {
    constructor(
        readonly status: number,
        readonly shown: Message,
        readonly fields: Record<string, string> = {},
        readonly code?: string,
        /** Patients who may be the same person. */
        readonly doubles: Double[] = [],
    ) {
        super(shown.text);
    }

    get signedOut(): boolean { return this.status === 401; }
    /** This phone has to type the birth date first. */
    get needsBirthDate(): boolean { return this.code === 'birth_date'; }
    /** The app is older than HQ allows. */
    get tooOld(): boolean { return this.code === 'update'; }
    get needsSecondStep(): boolean { return this.code === 'second_step'; }
}

const failed = (title: string, text: string): Message => ({ kind: 'failed', title, text });

export interface StoreLinks { ios: string; android: string }
export interface NoticeGroup { key: string; title: string; about: string; always: boolean }
export type AppName = 'patient' | 'care';
export interface MyAccountPage {
    notices: { ready: boolean; on: boolean; off: string[]; quiet: boolean; groups: NoticeGroup[] };
    /** on: erased on this day. why: not possible yet, in words. born: asks the birth date. */
    leave: { on: string | null; why: string | null; born: boolean; days: number };
    pages: { privacy: string; support: string };
}

export interface LanguageList { choices: { key: string; title: string }[]; /** A test system: texts that nobody has checked are shown too. */ test: boolean }
export interface ApiOptions { address: string; token: () => string | null; /** Milliseconds before a slow call is given up. */ patience?: number; send?: typeof fetch; /** Name and version, such as patient/1.2.0. */ app?: string; onOld?: (store: StoreLinks) => void }

const helpAt = (centre?: string): string => (centre ? `/centres/${centre}/help` : '/me/help');

export function createApi({ address, token, patience = 15_000, send = fetch, app, onOld }: ApiOptions) {
    async function call<T>(method: 'GET' | 'POST' | 'PUT' | 'DELETE', path: string, body?: object, wait = patience): Promise<T> {
        const key = token();
        const stop = new AbortController();
        const timer = setTimeout(() => stop.abort(), wait);
        let response: Response;
        try {
            response = await send(`${address}/api/v1${path}`, {
                method,
                signal: stop.signal,
                // A file goes as it is: the phone writes the border between the parts itself.
                headers: { Accept: 'application/json', ...(body && !(body instanceof FormData) && { 'Content-Type': 'application/json' }), ...(key && { Authorization: `Bearer ${key}` }), ...(app && { 'X-App': app }) },
                body: body instanceof FormData ? body : body && JSON.stringify(body),
            });
        } catch {
            throw new ApiError(0, failed('No connection', 'Nothing is lost. Check your internet and try again.'));
        } finally {
            clearTimeout(timer);
        }

        // Which country the server is in: then money and days are written that way.
        setLand(response.headers?.get('X-Country'));
        if (response.status === 204) return undefined as T;
        const data = (await response.json().catch(() => null)) as { message?: Message | string; errors?: Record<string, string[]>; code?: string; doubles?: Double[]; store?: StoreLinks } | null;
        if (response.ok && data) return data as T;

        if (response.status === 422 && data?.errors) {
            const fields = Object.fromEntries(Object.entries(data.errors).map(([k, v]) => [k, v[0] ?? '']));
            throw new ApiError(422, { kind: 'stopped', title: 'Check one thing', text: Object.values(fields)[0] ?? '' }, fields);
        }
        if (response.status === 426 && data?.store) onOld?.(data.store);
        if (response.status === 401) throw new ApiError(401, { kind: 'stopped', title: 'Sign in again', text: 'Your sign-in on this phone has ended.' });
        if (response.status === 429) throw new ApiError(429, { kind: 'stopped', title: 'One moment', text: 'That was very often. Try again in a minute.' });
        if (data?.message && typeof data.message === 'object') throw new ApiError(response.status, data.message, {}, data.code, data.doubles);
        throw new ApiError(response.status, failed('Something went wrong on our side', 'Nothing is lost. Try again in a minute.'));
    }

    return {
        /** Only paths of ours, so an answer can never make the phone load a picture from somewhere else. */
        picture: (path: string) => (path.startsWith('/looks/') || path.startsWith('/shop/photos/') ? `${address}${path}` : undefined),
        sendCode: (phone: string, language?: string) => call<{ sentTo: string; minutes: number; testCode: string | null; /** Only on a test system. Added in 2027.7. */ needsPassword?: boolean }>('POST', '/sign-in', { phone, ...(language && { language }) }),
        checkCode: (phone: string, code: string, device: string, language?: string, password?: string) => call<{ token: string; /** Added in 2027.6. */ language?: string }>('POST', '/sign-in/code', { phone, code, device, ...(language && { language }), ...(password && { password }) }),
        /** The languages that are ready, English first. Empty: nothing to choose. */
        languages: () => call<LanguageList>('GET', '/words'),
        /** English to the other language. */
        words: (lang: string) => call<{ lang: string; version: string; texts: Record<string, string> }>('GET', `/words/${lang}`),
        chooseLanguage: (language: string) => call<{ language: string }>('PUT', '/me/language', { language }),
        /** Only on the system for looking around. It makes a small centre first, so it takes a moment. */
        lookAround: (which: 'patient' | 'care' | 'delivery') => call<{ token: string }>('POST', '/look-around', { app: which }, 60_000),
        signOut: () => call<void>('DELETE', '/session'),
        people: () => call<{ /** Everything about a hospital is on one page. Null or missing: the single buttons stay. */ hospital?: { now: HospitalTime | null; open: number; answers: number } | null; /** Answers to what somebody told a centre. Null: nobody asks. */ says?: number | null; /** Somebody is in hospital, and can read what it costs. */ stayNow?: boolean; /** People who may be told while somebody is in hospital. Null: nobody is. */ inside?: number | null; /** Open wishes while somebody is in hospital. Null: nobody is. */ hospitalDay?: number | null; /** Medicine lists of a stay that can be read. */ medicineLists?: number; /** Before an operation: how many have something open. Null: none planned. */ operation?: number | null; /** Pages for home that nobody has read. Null: there is none. */ goingHome?: number | null; /** Things in the body. Null: none. */ implants?: number | null; /** Stays that are not prepared. Null: none planned. */ stay?: number | null; /** Emergency cards that were made. Null: not here yet. */ cards?: number | null; /** Bills that wait. Null: this person has none. */ money?: number | null; /** New results, or answers. Null: this person has none. */ results?: number | null; people: Person[]; asked?: number; /** Own lines and papers in the passport. */ records?: number }>('GET', '/me/people'),
        addPerson: (person: NewPerson) => call<{ people: Person[] }>('POST', '/me/people', person),
        correctPerson: (id: string, person: NewPerson) => call<{ people: Person[] }>('PUT', `/me/people/${id}`, person),
        /** Pages of ours that open without a sign-in. */
        page: (path: '/privacy' | '/support') => `${address}${path}`,
        account: (app: AppName) => call<MyAccountPage>('GET', `/me/account?app=${app}`),
        /** address: only when notifications are turned on. */
        keepPush: (push: { app: AppName; address?: string; off: string[]; quiet: boolean }) => call<MyAccountPage>('PUT', '/me/push', push),
        dropPush: (app: AppName) => call<MyAccountPage>('DELETE', `/me/push?app=${app}`),
        testPush: () => call<{ sent: boolean }>('POST', '/me/push/test', {}),
        whereTo: (note: string) => call<{ open: string }>('GET', `/me/push/${encodeURIComponent(note)}`),
        leave: (born: string | null, sure: boolean) => call<{ days: number }>('POST', '/me/leave', { born, sure }),
        stay: (app: AppName) => call<MyAccountPage>('DELETE', `/me/leave?app=${app}`),
        privacy: () => call<Privacy>('GET', '/me/privacy'),
        answer: (person: string, purpose: string, answer: boolean, asked: boolean) => call<Privacy>('POST', '/me/privacy/answers', { person, purpose, answer, asked }),
        endPhone: (id: number) => call<Privacy>('DELETE', `/me/privacy/phones/${id}`),
        endAllOthers: () => call<Privacy>('POST', '/me/privacy/sign-out-everywhere', {}),
        myVisits: () => call<MyVisits>('GET', '/me/visits'),
        bookingPlaces: (find: string) => call<{ places: BookingPlace[]; mine: BookingPlace[] }>('GET', `/me/book?find=${encodeURIComponent(find)}`),
        myBooking: (centre: string, wish: { service?: string; staff?: string; day?: string; visit?: string }) => call<MyBooking>('GET', `/me/book/${centre}?${Object.entries(wish).filter(([, v]) => v).map(([k, v]) => `${k}=${v}`).join('&')}`),
        bookMine: (centre: string, wish: MyWish) => call<{ link: string; id: string }>('POST', `/me/book/${centre}`, wish),
        myVisit: (link: string, id: string) => call<{ visit: MyVisitFile }>('GET', `/me/visits/${link}/${id}`),
        moveMine: (link: string, id: string, wish: MyWish) => call<{ visit: MyVisitFile }>('PUT', `/me/visits/${link}/${id}`, wish),
        cancelMine: (link: string, id: string, why: string) => call<{ visit: MyVisitFile }>('POST', `/me/visits/${link}/${id}/cancel`, { why }),
        arriveMine: (link: string, id: string, code: string) => call<{ visit: MyVisitFile }>('POST', `/me/visits/${link}/${id}/arrive`, { code }),
        tellBefore: (link: string, id: string, health: Health) => call<{ visit: MyVisitFile }>('PUT', `/me/visits/${link}/${id}/form`, health),
        door: () => call<{ open: boolean; /** Asks for the own birth date, else for one of the family. */ own: boolean }>('GET', '/me/door'),
        openDoor: (birthDate: string) => call<{ open: boolean; own: boolean }>('POST', '/me/door', { birth_date: birthDate }),
        /** The 8 numbers of the desk, when the birth date was typed wrong. */
        doorCode: (code: string) => call<{ open: boolean; own: boolean }>('POST', '/me/door/code', { code }),
        passport: (who?: string) => call<PassportPage>('GET', `/me/passport${who ? `?who=${who}` : ''}`),
        addRecord: (record: NewRecord) => call<PassportPage>('POST', '/me/passport/records', record),
        stopMedicine: (id: string, who: string, stopped: boolean) => call<PassportPage>('POST', `/me/passport/records/${id}/stop`, { who, stopped }),
        removeRecord: (id: string, who: string) => call<PassportPage>('DELETE', `/me/passport/records/${id}`, { who }),
        /** The form holds who, kind, title, day and picture. A photo on a slow line needs more time. */
        /** Prescriptions, with the code for the pharmacy. */
        /** What comes next in a care programme. */
        myCare: () => call<{ plans: MyPlan[] }>('GET', '/me/care'),
        /** Plans with a price, glasses and exercises. */
        myTreatment: () => call<{ mine: MyTreatment }>('GET', '/me/treatment'),
        /** Results in plain words. Opening one is what the doctor sees as "opened". */
        myCards: () => call<{ mine: MyCards }>('GET', '/me/emergency'),
        saveCard: (person: string, card: NewCard) => call<{ mine: MyCards }>('PUT', `/me/emergency/${person}`, card),
        newCardNumber: (person: string) => call<{ mine: MyCards }>('POST', `/me/emergency/${person}/number`, {}),
        deleteCard: (person: string) => call<{ mine: MyCards }>('DELETE', `/me/emergency/${person}`),
        myMoney: () => call<{ mine: MyBills }>('GET', '/me/money'),
        /** Yes or no to paying in parts. Added in 2027.9. */
        answerPayPlan: (link: string, plan: string, yes: boolean) => call<{ mine: MyBills }>('POST', `/me/money/${link}/plans/${plan}`, { yes }),
        myBill: (link: string, bill: string) => call<{ page: { bill: MyBill } }>('GET', `/me/money/${link}/${bill}`),
        askBill: (link: string, bill: string, words: string, key: string) => call<{ page: { bill: MyBill } }>('POST', `/me/money/${link}/${bill}/ask`, { words, key }),
        /** Yes or no to papers about health for the medical aid. */
        answerPapers: (link: string, bill: string, ask: string, yes: boolean) => call<{ page: { bill: MyBill } }>('POST', `/me/money/${link}/${bill}/papers`, { ask, yes }),
        /** The page to pay on. The money goes straight to the centre. */
        payBill: (link: string, bill: string) => call<{ address: string }>('POST', `/me/money/${link}/${bill}/pay`, {}),
        myResults: () => call<{ mine: MyResults }>('GET', '/me/results'),
        myResult: (link: string, id: string) => call<{ page: MyResultPage }>('GET', `/me/results/${link}/${id}`),
        myPicture: (link: string, id: string) => call<{ page: { picture: MyPicture } }>('GET', `/me/pictures/${link}/${id}`),
        askResult: (link: string, id: string, words: string, key: string) => call<{ page: MyResultPage }>('POST', `/me/results/${link}/${id}/ask`, { words, key }),
        stuckResult: (link: string, id: string, text: string, why: string) => call<{ page: MyResultPage }>('POST', `/me/results/${link}/${id}/stuck`, { text, why }),
        clearResult: (link: string, id: string) => call<{ page: MyResultPage }>('POST', `/me/results/${link}/${id}/clear`, {}),
        /** Where the voice of the doctor is, with the key of this phone. A player loads it itself, so nothing is written to the phone by us. */
        voiceOf: (link: string, id: string) => ({ uri: `${address}/api/v1/me/results/${link}/${id}/voice`, headers: { Accept: 'audio/*', ...(token() && { Authorization: `Bearer ${token()}` }), ...(app && { 'X-App': app }) } as Record<string, string> }),
        wishVisit: (link: string, visit: string, words: string) => call<{ mine: MyTreatment }>('POST', `/me/treatment/${link}/visits/${visit}`, { words }),
        answerPlan: (link: string, plan: string, yes: boolean, total: number) => call<{ mine: MyTreatment }>('POST', `/me/treatment/${link}/plans/${plan}`, { yes, total }),
        tickExercise: (link: string, plan: string, tick: ExerciseTick) => call<{ mine: MyTreatment }>('POST', `/me/treatment/${link}/therapy/${plan}`, { ...tick }),
        /** Lists for who helps at home: the ones I gave, and the ones I got. */
        homeCare: () => call<{ home: HomePage }>('GET', '/me/home'),
        answerHome: (id: string, yes: boolean) => call<{ home: HomePage }>('POST', `/me/home/${id}/${yes ? 'yes' : 'no'}`, {}),
        stopHome: (id: string) => call<{ home: HomePage }>('POST', `/me/home/${id}/stop`, {}),
        tickHome: (id: string, tick: Tick) => call<{ home: HomePage }>('POST', `/me/home/${id}/ticks`, { ...tick }),
        myPackages: () => call<{ mine: MyPackage[]; offers: MyOffer[] }>('GET', '/me/packages'),
        /** page: where to pay. Null: at the desk. */
        buyPackage: (link: string, offer: string, said: { expected: number; key: string; agree: boolean }) => call<{ page: string | null }>('POST', `/me/packages/${link}/buy/${offer}`, said),
        payPackage: (link: string, id: string) => call<{ page: string | null }>('POST', `/me/packages/${link}/${id}/pay`, {}),
        packageBack: (link: string, id: string) => call<{ mine: MyPackage[]; offers: MyOffer[] }>('POST', `/me/packages/${link}/${id}/back`, {}),
        myScripts: () => call<{ scripts: MyScript[] }>('GET', '/me/scripts'),
        askAgain: (link: string, script: string, said: { lines: number[]; changed: boolean; words: string; key: string }) => call<{ scripts: MyScript[] }>('POST', `/me/scripts/${link}/${script}/ask`, said),
        askBack: (link: string, script: string) => call<{ scripts: MyScript[] }>('POST', `/me/scripts/${link}/${script}/off`),
        whoTakes: (link: string, script: string, name: string) => call<{ scripts: MyScript[] }>('POST', `/me/scripts/${link}/${script}/receiver`, { name }),
        repeats: (centre: string) => call<{ asks: AskRow[]; mayWrite: boolean }>('GET', `/centres/${centre}/repeats`),
        answerRepeat: (centre: string, ask: string, to: 'no' | 'come', words: string) => call<{ asks: AskRow[]; mayWrite: boolean }>('POST', `/centres/${centre}/repeats/${ask}`, { to, words }),
        scripts: (centre: string) => call<ScriptsPage>('GET', `/centres/${centre}/scripts`),
        script: (centre: string, id: string) => call<{ file: ScriptFile; mayWrite: boolean }>('GET', `/centres/${centre}/scripts/${id}`),
        scriptForm: (centre: string, patient: string, ask = '') => call<{ form: PrescribePage; start: AskStart | null }>('GET', `/centres/${centre}/patients/${patient}/scripts/form${ask && `?ask=${ask}`}`),
        saveMyNumbers: (centre: string, me: Omit<Prescriber, 'name'>) => call<{ message: Message }>('PUT', `/centres/${centre}/scripts/me`, me),
        checkScript: (centre: string, patient: string, asked: { items: { name: string; strength: string }[]; allergies: string; takes: string }) => call<{ warnings: ScriptWarning[]; checker: string | null }>('POST', `/centres/${centre}/patients/${patient}/scripts/check`, asked),
        /** Signing asks an outside service, so it may take longer. */
        signScript: (centre: string, patient: string, script: { items: ScriptItem[]; allergies: string; takes: string; address: string; way: 'service' | 'paper'; pin: string; reasons: Record<string, string>; key: string; ask?: string }) => call<{ signed: string | null; warnings: ScriptWarning[]; message: Message }>('POST', `/centres/${centre}/patients/${patient}/scripts`, script, 60_000),
        stopScript: (centre: string, id: string, because: StopKey) => call<{ message: Message }>('POST', `/centres/${centre}/scripts/${id}/stop`, { because }),
        answerPharmacy: (centre: string, question: string, words: string) => call<{ message: Message }>('POST', `/centres/${centre}/scripts/questions/${question}`, { words }),
        /** The online visit, on the side of the patient. */
        myRoom: (link: string, id: string) => call<{ room: MyRoom }>('GET', `/me/visits/${link}/${id}/online/now`),
        letInterpreterIn: (link: string, id: string, yes: boolean) => call<{ room: MyRoom }>('POST', `/me/visits/${link}/${id}/online/interpreter`, { yes }),
        endMyInterpreter: (link: string, id: string) => call<{ room: MyRoom; message?: Message }>('POST', `/me/visits/${link}/${id}/online/interpreter/end`, {}),
        agreeOnline: (link: string, id: string, said: { version: number; agree: boolean; want: Want | ''; place: string; reach: string }) => call<{ room: MyRoom }>('POST', `/me/visits/${link}/${id}/online/agree`, said),
        sayMine: (link: string, id: string, form: FormData) => call<{ room: MyRoom }>('POST', `/me/visits/${link}/${id}/online/lines`, form, 90_000),
        photoMine: (link: string, id: string, line: string) => call<{ picture: string }>('GET', `/me/visits/${link}/${id}/online/lines/${line}`, undefined, 45_000),
        /** A link for the browser of the phone. It works once, for two minutes. */
        myCall: (link: string, id: string) => call<{ link: string }>('POST', `/me/visits/${link}/${id}/online/door`, {}),
        onlineVisits: (centre: string) => call<OnlinePage & { mayHold: boolean }>('GET', `/centres/${centre}/online`),
        room: (centre: string, visit: string) => call<{ room: CareRoom }>('GET', `/centres/${centre}/visits/${visit}/online/now`),
        letIn: (centre: string, visit: string) => call<{ room: CareRoom }>('POST', `/centres/${centre}/visits/${visit}/online/admit`, {}),
        sendOnlineLink: (centre: string, visit: string) => call<{ message: Message }>('POST', `/centres/${centre}/visits/${visit}/online/invite`, {}),
        say: (centre: string, visit: string, form: FormData) => call<{ room: CareRoom }>('POST', `/centres/${centre}/visits/${visit}/online/lines`, form, 90_000),
        roomPhoto: (centre: string, visit: string, line: string) => call<{ picture: string }>('GET', `/centres/${centre}/visits/${visit}/online/lines/${line}`, undefined, 45_000),
        roomCall: (centre: string, visit: string) => call<{ link: string }>('POST', `/centres/${centre}/visits/${visit}/online/door`, {}),
        endOnline: (centre: string, visit: string, end: { ended: EndsAs | ''; known: KnowsBy | null; used: UsedWay | null }) => call<{ room: CareRoom; message: Message }>('POST', `/centres/${centre}/visits/${visit}/online/finish`, end),
        addPaper: (form: FormData) => call<PassportPage>('POST', '/me/passport/papers', form, 90_000),
        paper: (id: string) => call<{ picture: string }>('GET', `/me/passport/papers/${id}`, undefined, 45_000),
        removePaper: (id: string, who: string) => call<PassportPage>('DELETE', `/me/passport/papers/${id}`, { who }),
        connectFile: (who: string, code: string) => call<{ centre: string; /** What the centre writes shows too. */ all?: boolean }>('POST', '/me/connect', { who, code }),
        /** Papers about work. The person reads first, then the employer may. */
        myHospital: () => call<MyHospitalPage>('GET', '/me/stay/all'),
        stays: () => call<MyStayPage>('GET', '/me/stay'),
        stayForm: (link: string, stay: string, said: StayHealth & StayAbout) => call<MyStayPage>('POST', `/me/stay/${link}/${stay}/form`, said),
        stayAnswer: (link: string, stay: string, paper: string, yes: boolean) => call<MyStayPage>('POST', `/me/stay/${link}/${stay}/papers/${paper}`, { yes }),
        stayPacked: (link: string, stay: string, things: string[]) => call<MyStayPage>('POST', `/me/stay/${link}/${stay}/packed`, { things }),
        myStayMedicines: () => call<MyMedicinePage>('GET', '/me/stay/medicines'),
        implants: () => call<MyImplantPage>('GET', '/me/stay/implants'),
        myGoingHome: () => call<MyHomePage>('GET', '/me/stay/home'),
        homeAfter: (link: string, paper: string, said: { rule: string; answers: Record<string, string>; words: string; key: string }) => call<MyHomePage>('POST', `/me/stay/${link}/home/${paper}/after`, said),
        homeDoctor: (link: string, paper: string, door: string, answer: 'yes' | 'no' | 'stop') => call<MyHomePage>('POST', `/me/stay/${link}/home/${paper}/doctors/${door}/${answer}`),
        homeSay: (link: string, paper: string, step: 'said' | 'read' | 'ask', said: Record<string, unknown> & { key: string }) => call<MyHomePage>('POST', `/me/stay/${link}/home/${paper}/${step}`, said),
        myOperation: () => call<MyOperationPage>('GET', '/me/stay/operation'),
        operationSay: (link: string, operation: string, step: 'answers' | 'times' | 'read' | 'ask' | 'no' | 'again', said: Record<string, unknown> & { sheet: string; key: string }) => call<MyOperationPage>('POST', `/me/stay/${link}/operation/${operation}/${step}`, said),
        says: () => call<MySaysPage>('GET', '/me/says'),
        sayTell: (said: { link: string; about: SayAbout; hard: Hard; words: string; named: boolean; key: string }) => call<MySaysPage>('POST', '/me/says', said),
        hospitalDay: () => call<MyDayPage>('GET', '/me/stay/day'),
        dayNeed: (link: string, stay: string, said: { kind: NeedKind; words: string; key: string }) => call<MyDayPage>('POST', `/me/stay/${link}/day/${stay}/needs`, said),
        dayNeedBack: (link: string, stay: string, need: string) => call<MyDayPage>('POST', `/me/stay/${link}/day/${stay}/needs/${need}/back`, {}),
        dayAsk: (link: string, stay: string, said: { words: string; key: string }) => call<MyDayPage>('POST', `/me/stay/${link}/day/${stay}/questions`, said),
        dayUnask: (link: string, stay: string, question: string) => call<MyDayPage>('POST', `/me/stay/${link}/day/${stay}/questions/${question}/back`, {}),
        dayMeal: (link: string, stay: string, said: { day: string; meal: string; dish: string | null; key: string }) => call<MyDayPage>('POST', `/me/stay/${link}/day/${stay}/meals`, said),
        familyNews: () => call<MyFamilyPage>('GET', '/me/stay/family'),
        familyAdd: (link: string, said: { for: string; name: string; phone: string; who: string; topics: NewsTopic[] }) => call<MyFamilyPage>('POST', `/me/stay/${link}/family`, said),
        familyChange: (link: string, person: string, topics: NewsTopic[]) => call<MyFamilyPage>('POST', `/me/stay/${link}/family/${person}`, { topics }),
        familyStop: (link: string, person: string) => call<MyFamilyPage>('POST', `/me/stay/${link}/family/${person}/stop`, {}),
        familyCode: (link: string, person: string) => call<MyFamilyPage>('POST', `/me/stay/${link}/family/${person}/code`, {}),
        work: () => call<MyWork>('GET', '/me/work'),
        workYes: (link: string, paper: string) => call<MyWork>('POST', `/me/work/${link}/${paper}/yes`, {}),
        workStop: (link: string, paper: string) => call<MyWork>('POST', `/me/work/${link}/${paper}/stop`, {}),
        /** Other computer systems that want to read about the patient. */
        systems: () => call<MySystems>('GET', '/me/systems'),
        systemYes: (link: string, system: string, kinds: string[]) => call<MySystems>('POST', `/me/systems/${link}/${system}/yes`, { kinds }),
        systemStop: (link: string, system: string) => call<MySystems>('POST', `/me/systems/${link}/${system}/stop`, {}),
        shares: () => call<SharePage>('GET', '/me/share'),
        /** The code comes back once, only here. */
        share: (share: NewShare) => call<SharePage & { code: string }>('POST', '/me/share', share),
        shareNo: (id: string) => call<SharePage>('POST', `/me/share/${id}/no`, {}),
        shareStop: (id: string) => call<SharePage>('POST', `/me/share/${id}/stop`, {}),
        /** The own story of a patient, with what is shared. For people who write notes. */
        story: (centre: string, patient: string) => call<StoryPage>('GET', `/centres/${centre}/patients/${patient}/story`),
        keepNote: (centre: string, patient: string, body: NoteBody) => call<{ ok: true }>('PUT', `/centres/${centre}/patients/${patient}/note/draft`, { body }),
        signNote: (centre: string, patient: string, note: { key: string; body: NoteBody; closed: boolean; open: boolean; /** The draft that went into it. */ help?: string; /** Who signs too, for a clinical associate. */ doctor?: string; question?: string; urgent?: boolean }) => call<{ ok: true }>('POST', `/centres/${centre}/patients/${patient}/notes`, note),
        startNoteHelp: (centre: string, patient: string, said: { way: HelpWay; yes: string; words: string; key: string }) => call<{ help: Help }>('POST', `/centres/${centre}/patients/${patient}/note-help`, said),
        noteHelp: (centre: string, patient: string, id: string) => call<{ help: Help }>('GET', `/centres/${centre}/patients/${patient}/note-help/${id}`),
        takeNoteHelp: (centre: string, patient: string, id: string, lines: number[]) => call<{ body: NoteBody }>('POST', `/centres/${centre}/patients/${patient}/note-help/${id}/take`, { lines }),
        dropNoteHelp: (centre: string, patient: string, id: string) => call<{ ok: true }>('DELETE', `/centres/${centre}/patients/${patient}/note-help/${id}`),
        checkNote: (centre: string, patient: string, note: string, agree: boolean, words: string) => call<{ agreed: boolean }>('POST', `/centres/${centre}/patients/${patient}/notes/${note}/check`, { agree, words }),
        openNote: (centre: string, patient: string, id: string, open: boolean) => call<{ open: boolean }>('PUT', `/centres/${centre}/patients/${patient}/notes/${id}/open`, { open }),
        sharedPassport: (centre: string, patient: string) => call<SharedPassport>('GET', `/centres/${centre}/patients/${patient}/passport`),
        askPassport: (centre: string, patient: string, reason: ShareReason) => call<{ ok: true }>('POST', `/centres/${centre}/patients/${patient}/passport/ask`, { reason }),
        openPassport: (centre: string, patient: string, code: string, known: KnownBy | '') => call<{ ok: true }>('POST', `/centres/${centre}/patients/${patient}/passport/open`, { code, known }),
        sharedPaper: (centre: string, patient: string, id: string) => call<{ picture: string }>('GET', `/centres/${centre}/patients/${patient}/passport/papers/${id}`, undefined, 45_000),
        /** With a centre: the questions of this centre. Without: the own ones of a patient. */
        help: (centre?: string, id?: string) => call<HelpPage>('GET', `${helpAt(centre)}${id ? `/${id}` : ''}`),
        askHelp: (centre: string | undefined, topic: string, words: string, urgent: boolean) => call<HelpPage>('POST', helpAt(centre), { topic, words, urgent }),
        replyHelp: (centre: string | undefined, id: string, words: string) => call<HelpPage>('POST', `${helpAt(centre)}/${id}`, { words }),
        finishHelp: (centre: string | undefined, id: string) => call<HelpPage>('POST', `${helpAt(centre)}/${id}/done`, {}),
        places: () => call<{ places: Place[]; /** Centres where the invitation has ended. */ ended: string[] }>('GET', '/places'),
        secondStep: () => call<{ setup: { secret: string; address: string } | null; /** There is a password, so it is asked before an app is connected. Added in 2027.7. */ needsPassword?: boolean }>('GET', '/second-step'),
        setUpSecondStep: (code: string, password?: string) => call<{ recoveryCodes: string[] }>('POST', '/second-step/set-up', { code, password }),
        checkSecondStep: (code: string) => call<{ ok: true }>('POST', '/second-step', { code }),
        arrive: (centre: string) => call<CentreHome>('POST', `/centres/${centre}/arrive`, {}),
        home: (centre: string) => call<CentreHome>('GET', `/centres/${centre}/home`),
        findPatients: (centre: string, find: string) => call<{ patients: PatientLine[]; numbers: PatientNumbers; medicalAids: string[] }>('POST', `/centres/${centre}/patients/find`, { find }),
        patient: (centre: string, id: string) => call<{ patient: PatientFile; check?: IdCheck | null }>('GET', `/centres/${centre}/patients/${id}`),
        registerPatient: (centre: string, patient: NewPatient) => call<{ patient: PatientFile }>('POST', `/centres/${centre}/patients`, patient),
        correctPatient: (centre: string, id: string, patient: NewPatient) => call<{ patient: PatientFile }>('PUT', `/centres/${centre}/patients/${id}`, patient),
        checkPatient: (centre: string, id: string, answer: { same?: string; id_seen: boolean }) => call<{ /** The file that stays. */ file: string }>('POST', `/centres/${centre}/patients/${id}/check`, answer),
        appCode: (centre: string, id: string) => call<{ code: string }>('POST', `/centres/${centre}/patients/${id}/code`, {}),
        queue: (centre: string) => call<QueueNow>('GET', `/centres/${centre}/queue`),
        callPlace: (centre: string, place: string, room: string | null) => call<QueueNow>('POST', `/centres/${centre}/queue/${place}/call`, { room }),
        callAgain: (centre: string, place: string) => call<QueueNow>('POST', `/centres/${centre}/queue/${place}/again`, {}),
        notThere: (centre: string, place: string) => call<QueueNow>('POST', `/centres/${centre}/queue/${place}/not-there`, {}),
        setUrgent: (centre: string, place: string, urgency: Urgency, because: string) => call<QueueNow>('PUT', `/centres/${centre}/queue/${place}/urgency`, { urgency, because }),
        walkIn: (centre: string, patient: string, walkIn: WalkIn) => call<{ number: number }>('POST', `/centres/${centre}/patients/${patient}/walk-in`, walkIn),
        bills: (centre: string) => call<BillsToday>('GET', `/centres/${centre}/bills`),
        billForm: (centre: string, patient: string) => call<BillForm>('GET', `/centres/${centre}/patients/${patient}/bill`),
        makeBill: (centre: string, patient: string, bill: NewBill) => call<{ bill: string | null; waiting: boolean }>('POST', `/centres/${centre}/patients/${patient}/bill`, bill),
        bill: (centre: string, id: string) => call<{ bill: BillFile; mayReceive: boolean }>('GET', `/centres/${centre}/bills/${id}`),
        pay: (centre: string, bill: string, payment: { key: string; way: PayWay | ''; amount: string }) => call<{ bill: BillFile; mayReceive: boolean }>('POST', `/centres/${centre}/bills/${bill}/payments`, payment),
        sendBill: (centre: string, bill: string) => call<{ sent: true }>('POST', `/centres/${centre}/bills/${bill}/send`, {}),
        payLink: (centre: string, bill: string) => call<{ address: string; /** The code to scan, as SVG. */ picture: string }>('POST', `/centres/${centre}/bills/${bill}/pay-link`, {}),
        answerRefund: (centre: string, id: string, yes: boolean) => call<{ answered: true }>('POST', `/centres/${centre}/refunds/${id}`, { yes }),
        answerDiscount: (centre: string, id: string, yes: boolean) => call<{ bill: string | null }>('POST', `/centres/${centre}/discounts/${id}`, { yes }),
        diary: (centre: string, day?: string) => call<DiaryDay>('GET', `/centres/${centre}/diary${day ? `?day=${day}` : ''}`),
        visitForm: (centre: string, patient: string, wish: { service?: string; person?: string; day?: string; visit?: string }) => call<VisitForm>('GET', `/centres/${centre}/patients/${patient}/visit?${Object.entries(wish).filter(([, v]) => v).map(([k, v]) => `${k}=${v}`).join('&')}`),
        bookVisit: (centre: string, patient: string, visit: NewVisit) => call<{ visit: VisitFile }>('POST', `/centres/${centre}/patients/${patient}/visit`, visit),
        visit: (centre: string, id: string) => call<{ visit: VisitFile; form?: { filled: boolean; health: Health | null }; steps?: WayShort | null; package?: VisitPackage | null; mayTake?: boolean }>('GET', `/centres/${centre}/visits/${id}`),
        /** Who is here now, and whose turn it is. */
        onTheWay: (centre: string) => call<{ rows: BoardRow[] }>('GET', `/centres/${centre}/steps`),
        /** Care programmes: who is due and who is late. */
        programmes: (centre: string) => call<{ board: PlanBoard }>('GET', `/centres/${centre}/programmes`),
        calledPlan: (centre: string, id: string, result: string, words: string) => call<{ board: PlanBoard }>('POST', `/centres/${centre}/programmes/${id}/call`, { result, words }),
        /** Samples: who gives one, what is on the way, and what went wrong. */
        /** Home visits of today, for a phone without internet. */
        trips: (centre: string) => call<{ pack: TripPack }>('GET', `/centres/${centre}/trips`),
        /** One tap or many. Each counts once. */
        writeTrip: (centre: string, said: { key: string; started: string; lines: NewLine[] }) => call<{ trip: TripPage; refused: { key: string; why: string }[] }>('POST', `/centres/${centre}/trips`, said),
        openCard: (centre: string, trip: string, said: { code: string; reason: CardReason }) => call<{ trip: TripPage }>('POST', `/centres/${centre}/trips/${trip}/card`, said),
        tripCode: (centre: string, trip: string) => call<{ code: { address: string; picture: string } }>('POST', `/centres/${centre}/trips/${trip}/code`, {}),
        round: (centre: string) => call<{ pack: RoundPack }>('GET', `/centres/${centre}/round`),
        answerRound: (centre: string, visit: string, said: Omit<RoundAnswer, 'visit' | 'name'> & { key: string; at: string }) => call<{ ok: boolean }>('POST', `/centres/${centre}/round/${visit}`, said),
        labBoard: (centre: string) => call<{ board: LabBoard }>('GET', `/centres/${centre}/tests`),
        /** Ordered from the note. "doubts": there was the same one a short time ago, send it again with sure. */
        orderTests: (centre: string, patient: string, said: { key: string; tests: string[]; reason: string; urgent: boolean; by: string | null; who: string; sure: boolean; talked: boolean }) => call<Ordered>('POST', `/centres/${centre}/tests/patients/${patient}`, said),
        orderPicture: (centre: string, patient: string, said: { key: string; exam: string; side: string | null; reason: string; urgent: boolean; sure: boolean }) => call<Ordered>('POST', `/centres/${centre}/imaging/patients/${patient}`, said),
        readReport: (centre: string, order: string, version: number, words: string) => call<{ seen: boolean }>('POST', `/centres/${centre}/imaging/orders/${order}/seen`, { version, words }),
        readResult: (centre: string, work: string, version: number, words: string) => call<{ seen: boolean }>('POST', `/centres/${centre}/tests/results/${work}/seen`, { seen: version, words }),
        resultInbox: (centre: string) => call<{ page: InboxPage }>('GET', `/centres/${centre}/results`),
        /** Opens one result. The server writes down who looked. */
        lookResult: (centre: string, work: string) => call<{ look: InboxLook }>('GET', `/centres/${centre}/results/${work}`),
        tellResult: (centre: string, work: string, step: 'answer' | 'called' | 'told', said: { words: string; way?: 'app' | 'phone'; key?: string }) => call<{ message: Message }>('POST', `/centres/${centre}/results/${work}/${step}`, said),
        wardRound: (centre: string) => call<{ page: RoundBoard }>('GET', `/centres/${centre}/ward-round`),
        stayRound: (centre: string, stay: string) => call<{ page: StayRound }>('GET', `/centres/${centre}/stays/${stay}/round`),
        callDoctor: (centre: string, stay: string, said: { doctor: string; urgency: string; what: string; now: string; ask: string; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/calls`, said),
        callStep: (centre: string, id: string, step: CallStep, said: { words?: string; to?: string }) => call<{ message: Message }>('POST', `/centres/${centre}/ward-round/calls/${id}/${step}`, said),
        medicineRound: (centre: string) => call<{ page: GivingBoard }>('GET', `/centres/${centre}/ward-medicine-round`),
        giving: (centre: string, stay: string) => call<{ page: GiveSheet }>('GET', `/centres/${centre}/stays/${stay}/give`),
        give: (centre: string, stay: string, said: { medicine: string; due: string | null; kind: GiveKind; why?: string | null; words?: string; amount?: string; at?: string | null; reasons?: Record<string, string>; band?: string | null; box?: string | null; cupboard?: string | null; stock?: string | null; pieces?: string | null; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/give`, said),
        giveStep: (centre: string, stay: string, id: string, step: 'second' | 'done' | 'undo', said?: { alone?: string; words?: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/give/${id}/${step}`, said ?? {}),
        wardScan: (centre: string) => call<{ page: ScanHome }>('GET', `/centres/${centre}/ward-scan`),
        scanOnWard: (centre: string, said: { code: string; stay?: string | null; cupboard?: string | null; key: string }) => call<{ scan: Scan }>('POST', `/centres/${centre}/ward-scan`, said),
        cupboards: (centre: string) => call<{ page: CupboardBoard }>('GET', `/centres/${centre}/ward-cupboards`),
        cupboard: (centre: string, id: string) => call<{ page: Cupboard }>('GET', `/centres/${centre}/ward-cupboards/${id}`),
        cupboardCount: (centre: string, id: string, said: { key: string; lines: Record<string, { found: string; why?: string }> }) => call<{ message: Message }>('POST', `/centres/${centre}/ward-cupboards/${id}/count`, said),
        cupboardReceive: (centre: string, trip: string, received: string, words: string) => call<{ message: Message }>('POST', `/centres/${centre}/ward-cupboards/trips/${trip}/receive`, { received, words }),
        cupboardSecond: (centre: string, line: number) => call<{ message: Message }>('POST', `/centres/${centre}/ward-cupboards/lines/${line}/second`),
        stayItems: (centre: string, stay: string) => call<{ page: StayItems }>('GET', `/centres/${centre}/stays/${stay}/items`),
        takeItems: (centre: string, stay: string, said: { cupboard: string; lines: { stock: string; amount: number }[]; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/items`, said),
        undoItem: (centre: string, stay: string, use: string, words: string) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/items/${use}/undo`, { words }),
        wardMedicines: (centre: string) => call<{ page: MedicineBoard }>('GET', `/centres/${centre}/ward-medicines`),
        stayMedicines: (centre: string, stay: string) => call<{ page: MedicineSheet }>('GET', `/centres/${centre}/stays/${stay}/medicines`),
        medicineTalk: (centre: string, stay: string, medicine: string, said: { kind: TalkKind; words?: string; source?: string; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/medicines/${medicine}/talks`, said),
        medicineAnswer: (centre: string, stay: string, talk: string, end: 'said' | 'no' | 'back', words?: string) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/medicines/talks/${talk}/${end}`, { words }),
        patientDay: (centre: string) => call<{ page: DayBoard }>('GET', `/centres/${centre}/patient-day`),
        patientNeed: (centre: string, stay: string, need: string, step: 'coming' | 'done') => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/day/needs/${need}/${step}`, {}),
        roundAnswer: (centre: string, stay: string, question: string, said: { words?: string; talked?: boolean }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/day/questions/${question}`, said),
        wardShift: (centre: string) => call<{ page: ShiftBoard }>('GET', `/centres/${centre}/ward-shift`),
        stayChart: (centre: string, stay: string) => call<{ page: StayChartPage }>('GET', `/centres/${centre}/stays/${stay}/chart`),
        stayVitals: (centre: string, stay: string, vitals: NewVitals) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/vitals`, vitals),
        wardTaskLater: (centre: string, stay: string, task: string, said: { words: string; at: string; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/tasks/${task}/later`, said),
        wardCare: (centre: string, stay: string, kind: 'take' | 'give' | 'leave', said: { to?: string; words?: string; key: string }) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/care/${kind}`, said),
        wardTask: (centre: string, stay: string, task: string, end: 'done' | 'off', words?: string) => call<{ message: Message }>('POST', `/centres/${centre}/stays/${stay}/tasks/${task}/${end}`, words ? { words } : {}),
        followUps: (centre: string) => call<{ page: FollowPage }>('GET', `/centres/${centre}/follow-ups`),
        remember: (centre: string, patient: string, said: { title: string; who: string; due: string; key: string }) => call<{ follow: { id: string } }>('POST', `/centres/${centre}/follow-ups/patients/${patient}`, said),
        followStep: (centre: string, id: string, step: 'done' | 'move' | 'hand', said: { words?: string; due?: string; who?: string }) => call<{ message: Message }>('POST', `/centres/${centre}/follow-ups/${id}/${step}`, said),
        labTake: (centre: string, patient: string) => call<{ page: TakePage }>('GET', `/centres/${centre}/tests/take/${patient}`),
        labCheck: (centre: string, patient: string, said: { born: string; name: boolean; samples: string[]; /** How the person was known. Since 2027.6. */ way?: string }) => call<{ fits: boolean; page: TakePage }>('POST', `/centres/${centre}/tests/take/${patient}`, said),
        labTaken: (centre: string, sample: string, code: string, sticker: boolean) => call<{ page: TakePage }>('POST', `/centres/${centre}/tests/samples/${sample}/taken`, { code, sticker }),
        labPack: (centre: string, bag: { key: string; samples: string[]; carrier: string; /** There at the latest in so many hours. */ hours: number; /** What the thermometer shows, or why nobody measured. */ degrees?: string | null; no_temp?: string | null }) => call<{ code: string; /** For the outside of the bag. */ carry?: string; board: LabBoard }>('POST', `/centres/${centre}/tests/bags`, bag),
        /** Visits for samples: mine, of today. */
        collectToday: (centre: string) => call<{ page: CollectDay }>('GET', `/centres/${centre}/collect`),
        collectStep: (centre: string, visit: string, to: PickupStep, why = '') => call<{ page: CollectDay }>('POST', `/centres/${centre}/collect/${visit}`, { to, why }),
        /** The machines of the centre. Everybody can stop one. */
        machines: (centre: string) => call<{ board: MachineBoard }>('GET', `/centres/${centre}/machines`),
        stopMachine: (centre: string, id: string, why: string, words: string) => call<{ board: MachineBoard }>('POST', `/centres/${centre}/machines/${id}/out`, { why, words }),
        /** The own shelf: a second look, a second name, and a batch that is pulled back. */
        shelf: (centre: string) => call<{ board: ShelfBoard; licence: boolean }>('GET', `/centres/${centre}/shelf`),
        shelfStep: (centre: string, path: string, said: Record<string, unknown>) => call<{ board: ShelfBoard; licence: boolean }>('POST', `/centres/${centre}/shelf/${path}`, said),
        pull: (centre: string, id: string) => call<{ pull: PullFile }>('GET', `/centres/${centre}/shelf/pulls/${id}`),
        pullStep: (centre: string, id: string, path: string, said: Record<string, unknown>) => call<{ pull: PullFile }>('POST', `/centres/${centre}/shelf/pulls/${id}/${path}`, said),
        /** Ask another doctor. */
        talks: (centre: string) => call<{ board: TalkBoard }>('GET', `/centres/${centre}/talks`),
        talkForm: (centre: string, patient: string) => call<{ form: TalkForm }>('GET', `/centres/${centre}/patients/${patient}/ask`),
        askTalk: (centre: string, patient: string, said: { key: string; kind: 'team'; person: string; question: string; urgent: boolean }) => call<{ talk: string }>('POST', `/centres/${centre}/patients/${patient}/ask`, said),
        talk: (centre: string, id: string) => call<{ talk: TalkFile }>('GET', `/centres/${centre}/talks/${id}`),
        talkStep: (centre: string, id: string, what: 'lines' | 'advice' | 'decline' | 'finish', said: Record<string, unknown>) => call<{ talk: TalkFile }>('POST', `/centres/${centre}/talks/${id}/${what}`, said),
        visitSteps: (centre: string, id: string) => call<{ way: VisitWay }>('GET', `/centres/${centre}/visits/${id}/steps`),
        /** With a photo it takes longer on a slow line. */
        doStep: (centre: string, id: string, step: string, form: FormData) => call<{ way: VisitWay }>('POST', `/centres/${centre}/visits/${id}/steps/${step}/done`, form, 90_000),
        leaveStep: (centre: string, id: string, step: string, what: 'skip' | 'back', said: { key: string; why: string }) => call<{ way: VisitWay }>('POST', `/centres/${centre}/visits/${id}/steps/${step}/${what}`, said),
        /** The patient has paid ahead: no bill is needed. */
        takeFromPackage: (centre: string, id: string) => call<{ package: VisitPackage | null }>('POST', `/centres/${centre}/visits/${id}/package`, {}),
        /** 0 minutes: stop. */
        availableNow: (centre: string, minutes: number, service: string) => call<{ now: MyNow | null }>('POST', `/centres/${centre}/online/now`, { minutes, service: service || null }),
        moveVisit: (centre: string, id: string, visit: NewVisit) => call<{ visit: VisitFile }>('PUT', `/centres/${centre}/visits/${id}`, visit),
        stepVisit: (centre: string, id: string, to: VisitStep) => call<{ visit: VisitFile }>('POST', `/centres/${centre}/visits/${id}/step`, { to }),
        cancelVisit: (centre: string, id: string, reason: string) => call<{ visit: VisitFile }>('POST', `/centres/${centre}/visits/${id}/cancel`, { reason }),
        care: (centre: string, patient: string) => call<CarePage>('GET', `/centres/${centre}/patients/${patient}/care`),
        measure: (centre: string, patient: string, vitals: NewVitals, corrects?: string) => call<CarePage>('POST', `/centres/${centre}/patients/${patient}/vitals${corrects ? `/${corrects}/correct` : ''}`, vitals),
        treat: (centre: string, patient: string, treatment: NewTreatment) => call<CarePage & { /** What to know about the bill. */ words: string }>('POST', `/centres/${centre}/patients/${patient}/treatments`, treatment),
        setUrgentHere: (centre: string, patient: string, urgency: Urgency, because: string) => call<CarePage>('PUT', `/centres/${centre}/patients/${patient}/urgency`, { urgency, because }),
        store: (centre: string, ask: { find?: string; group?: string; here?: boolean; sort?: ShopSort; page?: number }) => call<ShopPage>('GET', `/centres/${centre}/store?${Object.entries({ ...ask, here: ask.here ? 1 : '' }).filter(([, v]) => v !== '' && v !== undefined).map(([k, v]) => `${k}=${encodeURIComponent(String(v))}`).join('&')}`),
        product: (centre: string, id: string) => call<{ product: ShopProduct }>('GET', `/centres/${centre}/store/${id}`),
        /** Walks, own tasks and policies to read. Added in 2027.9. */
        checks: (centre: string) => call<{ pack: WalkPack }>('GET', `/centres/${centre}/checks`),
        sendWalk: (centre: string, list: string, form: FormData) => call<{ good: number; seen: number }>('POST', `/centres/${centre}/checks/lists/${list}/rounds`, form, 90_000),
        taskDone: (centre: string, id: string, form: FormData) => call<{ pack: WalkPack }>('POST', `/centres/${centre}/checks/tasks/${id}/done`, form, 90_000),
        policy: (centre: string, id: string) => call<{ policy: PolicyPage }>('GET', `/centres/${centre}/checks/policies/${id}`),
        readPolicy: (centre: string, version: string) => call<{ pack: WalkPack }>('POST', `/centres/${centre}/checks/versions/${version}/read`, { understood: true }),
        safety: (centre: string) => call<{ notices: NoticeRow[]; mine: IncidentRow[]; waiting: number }>('GET', `/centres/${centre}/safety`),
        reportIncident: (centre: string, report: { kind: IncidentKind | ''; harm: HarmKey | ''; words: string; place: string; day: string; patient: string | null; named: boolean }) => call<{ number: number }>('POST', `/centres/${centre}/safety/report`, report),
        notice: (centre: string, id: string) => call<{ notice: NoticeFile }>('GET', `/centres/${centre}/safety/notices/${id}`),
        answerNotice: (centre: string, id: string, found: number | null) => call<{ notice: NoticeFile }>('POST', `/centres/${centre}/safety/notices/${id}`, { found }),
        basket: (centre: string) => call<{ basket: BasketPage }>('GET', `/centres/${centre}/store/basket`),
        /** Zero takes it out. */
        putInBasket: (centre: string, product: string, amount: number) => call<{ basket: BasketPage }>('PUT', `/centres/${centre}/store/basket`, { product, amount }),
        askToBuy: (centre: string, ask: Delivery & { why: string }) => call<{ request: RequestFile }>('POST', `/centres/${centre}/store/basket`, ask),
        buyRequest: (centre: string, id: string) => call<{ request: RequestFile }>('GET', `/centres/${centre}/store/requests/${id}`),
        approveBuying: (centre: string, id: string, yes: { /** What is on the screen, in cents. */ total: number; ways: Record<string, PayWayKey>; amounts: Record<string, number> }) => call<{ request: RequestFile }>('POST', `/centres/${centre}/store/requests/${id}/yes`, yes),
        refuseBuying: (centre: string, id: string, reason: string) => call<{ request: RequestFile }>('POST', `/centres/${centre}/store/requests/${id}/no`, { reason }),
        orders: (centre: string) => call<OrdersPage>('GET', `/centres/${centre}/store/orders`),
        order: (centre: string, id: string) => call<{ order: OrderFile }>('GET', `/centres/${centre}/store/orders/${id}`),
        cancelOrder: (centre: string, id: string, reason: string) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/cancel`, { reason }),
        /** Another vendor for a late order. The answer to a yes is the new order. */
        takeOffer: (centre: string, id: string, offer: string, yes: { total: number; way: PayWayKey | ''; understood: boolean }) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/offers/${offer}/yes`, yes),
        refuseOffer: (centre: string, id: string, offer: string, reason: string) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/offers/${offer}/no`, { reason }),
        notHere: (centre: string, id: string) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/not-here`, {}),
        signMachine: (centre: string, id: string, machine: string) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/machines/${machine}/sign`, {}),
        // The delivery app
        crewPlaces: () => call<{ places: CrewPlace[]; ended: string[] }>('GET', '/crew'),
        crewHome: (crew: string) => call<CrewHome>('GET', `/crew/${crew}/home`),
        picks: (crew: string) => call<{ orders: PickRow[] }>('GET', `/crew/${crew}/picks`),
        pick: (crew: string, order: string) => call<{ pick: PickFile }>('POST', `/crew/${crew}/picks/${order}`, {}),
        pickStep: (crew: string, order: string, step: 'scan' | 'short' | 'pack' | 'again', said: object) => call<{ pick: PickFile }>('POST', `/crew/${crew}/picks/${order}/${step}`, said),
        drivingDay: (crew: string) => call<{ route: DrivingDay }>('GET', `/crew/${crew}/route`),
        loadBox: (crew: string, label: string, degrees: string | null) => call<{ route: DrivingDay }>('POST', `/crew/${crew}/route/load`, { label, degrees }),
        unloadBox: (crew: string, stop: string) => call<{ route: DrivingDay }>('POST', `/crew/${crew}/stops/${stop}/unload`, {}),
        sortStops: (crew: string, stops: string[]) => call<{ route: DrivingDay }>('PUT', `/crew/${crew}/route`, { stops }),
        /** Each centre gets its code now. */
        leaveNow: (crew: string) => call<{ left: number; stay: string[]; route: DrivingDay }>('POST', `/crew/${crew}/route/leave`, {}),
        machineJobs: (crew: string) => call<{ jobs: MachineJob[]; work?: WorkJob[] }>('GET', `/crew/${crew}/jobs`),
        errands: (crew: string) => call<{ errands: Errand[] }>('GET', `/crew/${crew}/errands`),
        /** A step at the door or at a machine. It has a key, so it can be sent again. A photo on a slow line needs more time. */
        crewStep: (crew: string, path: string, form: FormData) => call<{ route?: DrivingDay; jobs?: MachineJob[]; work?: WorkJob[]; errands?: Errand[] }>('POST', `/crew/${crew}/${path}`, form, 45_000),
        receiveOrder: (centre: string, id: string) => call<{ order: OrderFile }>('POST', `/centres/${centre}/store/orders/${id}/received`, {}),
        income: (centre: string, period: Income['period']) => call<Income>('GET', `/centres/${centre}/income?period=${period}`),
        drawers: (centre: string) => call<DrawersToday>('GET', `/centres/${centre}/cash`),
        startDrawer: (centre: string, amount: string) => call<{ drawer: DrawerFile }>('POST', `/centres/${centre}/cash`, { amount }),
        drawer: (centre: string, id: string) => call<{ drawer: DrawerFile }>('GET', `/centres/${centre}/cash/${id}`),
        moveCash: (centre: string, id: string, move: { key: string; amount: string; out: boolean; reason: string }) => call<{ drawer: DrawerFile }>('POST', `/centres/${centre}/cash/${id}/moves`, move),
        countDrawer: (centre: string, id: string, count: { key: string; pieces: Record<string, number> }) => call<{ drawer: DrawerFile }>('POST', `/centres/${centre}/cash/${id}/counts`, count),
        explainDrawer: (centre: string, id: string, reason: string) => call<{ drawer: DrawerFile }>('POST', `/centres/${centre}/cash/${id}/reason`, { reason }),
        answerDrawer: (centre: string, id: string, yes: boolean, note: string) => call<{ drawer: DrawerFile }>('POST', `/centres/${centre}/cash/${id}/answer`, { yes, note }),
        prices: (centre: string) => call<{ services: PricedService[] }>('GET', `/centres/${centre}/prices`),
    };
}
export type Api = ReturnType<typeof createApi>;
