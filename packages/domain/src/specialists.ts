import type { MyResult } from './lab-results';
import data from '../specialists.json' with { type: 'json' };
import type { MyVisit } from './collect';
import type { MyTests } from './lab';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

/* ---------- Teeth ---------- */
export type Surface = keyof typeof data.teeth.surfaces;
export type ToothLook = 'problem' | 'work' | 'gone';
export const surfaces = data.teeth.surfaces;
export const finds: { key: string; title: string; look: ToothLook; surfaces: boolean; words?: boolean }[] = data.teeth.finds as never;
export const jobs: { key: string; title: string; surfaces: boolean; mouth?: boolean; words?: boolean; twice?: boolean }[] = data.teeth.jobs;
export const toothRules = { mostItems: data.teeth.mostItems, mostSteps: data.teeth.mostSteps };

export interface ToothNow { what: string; title: string; look: ToothLook; surfaces: Surface[]; words: string; mark: string }
export interface MarkLine { id: string; tooth: number; title: string; surfaces: Surface[]; words: string; by: string; day: string; gone: { by: string; day: string; why: string } | null; fromPlan: boolean }
export type PlanItemState = 'open' | 'done' | 'dropped';
export interface DentalItem { id: string; step: number; tooth: number | null; surfaces: Surface[]; job: string; title: string; words: string; service: string | null; serviceId: string | null; price: number | null; /** The price list of today says something else. */ priceNow: number | null; state: PlanItemState; done: string | null; by: string | null; why: string; twice: boolean }
export type DentalPlanState = 'draft' | 'offered' | 'yes' | 'no' | 'over' | 'ended';
export interface DentalPlan { id: string; title: string; state: DentalPlanState; total: number; missingPrices: number; until: string | null; offered: string | null; other: string; risks: string; inApp: boolean; answer: { by: string; who: string; way: 'desk' | 'app'; day: string; because: string } | null; items: DentalItem[]; made: string; by: string }
export interface SpecialPatient { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null; payer: string; inApp: boolean }
export interface HistoryLine { id: number; words: string; by: string; at: string }
export interface MouthFile { patient: SpecialPatient; teeth: Record<string, ToothNow[]>; marks: MarkLine[]; plans: DentalPlan[]; services: { id: string; name: string; price: number | null }[]; lines: HistoryLine[]; may: boolean }

const place: Record<number, string> = { 1: 'first front tooth', 2: 'second front tooth', 3: 'eye tooth', 4: 'first small back tooth', 5: 'second small back tooth', 6: 'first big back tooth', 7: 'second big back tooth', 8: 'wisdom tooth' };
const milkPlace: Record<number, string> = { ...place, 4: 'first back tooth', 5: 'second back tooth' };
const corner = ['', 'upper right', 'upper left', 'lower left', 'lower right'];
export const isMilk = (n: number): boolean => n > 50;
/** 1 to 4: seen from the patient. The right side of the patient is on the left of the screen. */
export const cornerOf = (n: number): number => { const q = Math.floor(n / 10); return q > 4 ? q - 4 : q; };
export const isTooth = (n: number): boolean => { const [q, t] = [Math.floor(n / 10), n % 10]; return Number.isInteger(n) && t >= 1 && ((q >= 1 && q <= 4 && t <= 8) || (q >= 5 && q <= 8 && t <= 5)); };
/** "36: lower left, first big back tooth". A number alone can be read wrong. */
export const toothWords = (n: number): string => `${corner[cornerOf(n)]}, ${isMilk(n) ? 'milk tooth, ' : ''}${(isMilk(n) ? milkPlace : place)[n % 10]}`;
/** The same tooth in the other two ways of writing, for letters from elsewhere. */
export function otherNumbers(n: number): { letters: string; american: string } {
    const [q, t] = [cornerOf(n), n % 10];
    const letters = `${['', 'UR', 'UL', 'LL', 'LR'][q]}${isMilk(n) ? 'ABCDE'[t - 1] : t}`;
    if (isMilk(n)) return { letters, american: 'ABCDEFGHIJKLMNOPQRST'[[0, 5 - t, 4 + t, 15 - t, 14 + t][q]!]! };
    return { letters, american: String([0, 9 - t, 8 + t, 25 - t, 24 + t][q]) };
}
/** From left to right as you look at the patient. */
export const cornerTeeth = (q: number, milk: boolean): number[] => { const row = Array.from({ length: milk ? 5 : 8 }, (_, i) => (milk ? q + 4 : q) * 10 + i + 1); return q === 1 || q === 4 ? row.reverse() : row; };
/** Children between have both. */
export const setFor = (age: number): 'milk' | 'adult' => (age < 7 ? 'milk' : 'adult');
export const planWords: Record<DentalPlanState, string> = { draft: 'Not shown yet', offered: 'Waits for a yes', yes: 'Agreed', no: 'The patient said no', over: 'The price has ended', ended: 'Closed' };
export const planArea: Record<DentalPlanState, Area> = { draft: 'setup', offered: 'day', yes: 'money', no: 'support', over: 'support', ended: 'control' };

/* ---------- Eyes ---------- */
export const eyeRules = { sphere: data.eyes.sphere, cylinder: data.eyes.cylinder, add: data.eyes.add, months: data.eyes.months, sight: data.eyes.sight };
export const lensWords = data.eyes.lenses as Record<string, string>;
export const orderWords = data.eyes.states as Record<OrderState, string>;
export type OrderState = keyof typeof data.eyes.states;
/** Powers are text with a sign, "+1.25" or "-0.50". Zero has none. So a forgotten sign cannot be saved. */
export interface EyeSaid { plain: string; sphere: string; cylinder: string; axis: string; add: string; best: string; half: string; height: string }
export interface EyeTest { id: string; day: string; by: string; reason: string; right: EyeSaid; left: EyeSaid; words: string; corrected: { why: string; by: string } | null; signed: boolean }
export interface GlassesPaper { centre: string; address: string; phone: string | null; prescriber: { name: string; qualification: string; registration: string }; patient: { name: string; birthDate: string }; tested: string; day: string; until: string; right: EyeSaid; left: EyeSaid; kind: string; lens: string; extras: string; advice: string }
export interface GlassesScript { id: string; number: number; paper: GlassesPaper; signed: 'paper' | 'service' | 'practice'; state: 'good' | 'over' | 'stopped'; why: string }
export interface GlassesOrder { id: string; scriptId: string; script: number; frame: string; from: string; state: OrderState; due: string; late: boolean; words: string; day: string }
export interface EyeFile { patient: SpecialPatient; tests: EyeTest[]; scripts: GlassesScript[]; orders: GlassesOrder[]; lines: HistoryLine[]; may: boolean; registration: { qualification: string; registration: string } | null; signer: { title: string; practice: boolean } | null; hasAddress: boolean }
export const emptyEye: EyeSaid = { plain: '', sphere: '', cylinder: '', axis: '', add: '', best: '', half: '', height: '' };

/** A real minus, always two numbers behind the point. */
export function power(text: string): string {
    if (!text) return '';
    const n = Number(text);
    return n === 0 ? '0.00' : `${n > 0 ? '+' : '−'}${Math.abs(n).toFixed(2)}`;
}
export const signed = (sign: '+' | '-' | '', size: string): string => { const n = Number(size.replace(',', '.')); return size.trim() === '' ? '' : n === 0 ? '0.00' : `${sign}${Number.isFinite(n) ? Math.abs(n).toFixed(2) : size}`; };
/** The same lens written with the other sign of the cylinder. Laboratories use both. */
export function otherForm(e: Pick<EyeSaid, 'sphere' | 'cylinder' | 'axis'>): { sphere: string; cylinder: string; axis: string } | null {
    const c = Number(e.cylinder);
    if (!e.cylinder || c === 0) return null;
    const axis = Number(e.axis);
    const text = (n: number) => (n === 0 ? '0.00' : `${n > 0 ? '+' : '-'}${Math.abs(n).toFixed(2)}`);
    return { sphere: text(Number(e.sphere) + c), cylinder: text(-c), axis: String(axis > 90 ? axis - 90 : axis + 90) };
}
/** One number for the chart: the middle strength of the lens. */
export const middle = (e: Pick<EyeSaid, 'sphere' | 'cylinder'>): number => Number(e.sphere || 0) + Number(e.cylinder || 0) / 2;

/* ---------- Therapy ---------- */
export type TherapyKind = keyof typeof data.therapy.kinds;
export type ExerciseState = keyof typeof data.therapy.states;
export const therapyKinds = data.therapy.kinds;
export const exerciseWords = data.therapy.states;
export interface Goal { problem: string; goal: string; measure: string; unit: string; start: number; target: number }
export interface Exercise { id: string; title: string; how: string; amount: string; /** 1 is Monday. Empty: each day. */ days: number[]; until: string | null }
export interface TherapySession { id: string; day: string; value: number | null; pain: number | null; words: string; by: string; gone: string | null }
export interface ExerciseTick { exercise: string; day: string; state: ExerciseState; pain: number | null; note: string; key: string; at: string }
export interface HomeDone { day: string; done: number; all: number; pain: number | null }
export interface TherapyFile {
    id: string; patient: SpecialPatient; kind: TherapyKind; title: string; state: 'on' | 'ended'; about: Goal; planned: number; stopAt: number; inApp: boolean; agreed: { by: string; because: string };
    alert: { day: string; pain: number; exercise: string } | null; ended: string; sessions: TherapySession[]; exercises: Exercise[]; home: HomeDone[]; notes: { day: string; exercise: string; state: ExerciseState; pain: number | null; note: string }[];
    services: { id: string; name: string }[]; lines: HistoryLine[]; may: boolean; since: string;
}
/** How far from the start to the goal, 0 to 100. Works in both directions: more bend, or less pain. */
export function wayDone(g: Pick<Goal, 'start' | 'target'>, now: number | null): number {
    if (now === null || g.start === g.target) return 0;
    return Math.max(0, Math.min(100, Math.round((100 * (now - g.start)) / (g.target - g.start))));
}
export const isFor = (e: Pick<Exercise, 'days' | 'until'>, day: string): boolean => (!e.until || day <= e.until) && (!e.days.length || e.days.includes(new Date(`${day}T12:00:00Z`).getUTCDay() || 7));

/* ---------- What the patient sees ---------- */
export interface MyDentalPlan { id: string; link: string; who: string; centre: string; phone: string | null; title: string; state: DentalPlanState; total: number; until: string | null; other: string; risks: string; mayAnswer: boolean; items: { id: string; step: number; what: string; words: string; price: number; done: string | null }[] }
export interface MyGlasses { id: string; who: string; centre: string; paper: GlassesPaper; signed: GlassesScript['signed']; order: { state: OrderState; due: string } | null }
export interface MyTherapy { id: string; link: string; who: string; centre: string; phone: string | null; title: string; goal: string; done: number; planned: number; stopAt: number; exercises: Exercise[]; ticks: ExerciseTick[]; stopped: boolean }
export interface MyTreatment { today: string; lateDays: number; emergency: { title: string; number: string }[]; plans: MyDentalPlan[]; glasses: MyGlasses[]; therapy: MyTherapy[]; /** Added in 2027.4. */ tests?: MyTests[]; /** Added in 2027.6. */ results?: MyResult[]; /** Added in 2027.8: somebody comes for samples. */ visits?: MyVisit[] }

/** What waits on the phone is laid over what the server knew. The last tap of a day counts. */
export function withDone(t: MyTherapy, waiting: ExerciseTick[]): MyTherapy {
    const ticks = [...t.ticks.filter((k) => !waiting.some((w) => w.exercise === k.exercise && w.day === k.day)), ...waiting];
    return { ...t, ticks, stopped: t.stopped || waiting.some((w) => w.pain !== null && w.pain >= t.stopAt) };
}
export const tickOf = (t: MyTherapy, exercise: string, day: string): ExerciseTick | undefined => t.ticks.findLast((k) => k.exercise === exercise && k.day === day);

/* ---------- The three boards ---------- */
export interface SpecialRow { id: string; patientId: string; patient: string; number: number; phone: string | null; what: string; state: string; words: string; area: Area; day: string | null }
export interface SpecialBoard { rows: SpecialRow[]; numbers: Record<string, number>; money?: number; months: { labels: string[]; a: number[]; b: number[] }; kinds: { name: string; value: number }[] }
