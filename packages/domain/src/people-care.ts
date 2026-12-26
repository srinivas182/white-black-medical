import data from '../people-care.json' with { type: 'json' };
import type { HistoryLine, SpecialPatient } from './specialists';

const of = <T>(x: unknown): T => x as T;

/* ---------- Counsellor ---------- */
export const helpLines = data.counsel.helpLines;
export const helpFrom = data.counsel.helpFrom;
export const contactWords: Record<string, string> = data.counsel.contacts;
export interface CounselRow { id: string; patient: string; number: number; phone: string | null; mine: boolean; with: string; next: string | null; late: boolean; plan: boolean; talks: number; last: string | null }
export interface CounselBoard { rows: CounselRow[]; numbers: { late: number; on: number; plans: number; month: number }; months: { labels: string[]; values: number[] } }
export interface TalkNote { id: string; day: string; kind: 'talk' | 'contact'; body: Record<string, string>; by: string; at: string; why: string | null; old: boolean }
export interface SafetyPlan { id: string; helps: string; agreed: string; worse: string; people: { name: string; phone: string }[]; contact: string | null; team: boolean; because: string; by: string; day: string }
export interface CounselRoomFile {
    id: string; patient: SpecialPatient; with: string; mine: boolean; state: 'on' | 'ended'; ended: string; next: string | null; late: boolean;
    notes: TalkNote[]; plan: SafetyPlan | null; doors: { id: string; name: string; until: string; closed: boolean; over: boolean }[]; looks: { name: string; at: string }[];
    team: { id: string; name: string }[]; counsellors: { id: string; name: string }[]; until: string;
}

/* ---------- Midwife ---------- */
export type Moment = 'first' | 'week' | 'six';
export type CheckItem = 'fine' | 'not' | 'skip';
export const birthWays = of<Record<string, string>>(data.births.ways);
export const birthPlaces = of<Record<string, string>>(data.births.places);
export const moments = of<{ key: Moment; title: string; from: number; until: number }[]>(data.births.moments);
export interface CheckList { items: Record<string, string>; now: Record<string, string>; soon: Record<string, string> }
export const checkLists = of<{ mother: CheckList; baby: CheckList }>({ mother: data.births.mother, baby: data.births.baby });
export const lossWords = data.births.loss;
export const birthSources = data.births.sources;
export interface BabyFile { id: string; patientId: string | null; name: string; here: boolean; sex: string; weight: number | null; length: number | null; head: number | null; apgar: (number | null)[]; died: string | null; words: string }
export interface CheckLine { id: string; who: string; moment: Moment; day: string; items: Record<string, CheckItem>; signs: string[]; words: string; by: string; gone: string | null }
export interface DueCheck { who: string; name: string; moment: Moment; title: string; from: string; until: string; state: 'done' | 'due' | 'later' | 'missed' }
export interface BirthFile { id: string; mother: SpecialPatient; day: string; time: string; place: string; way: string; weeks: number; loss: number | null; words: string; babies: BabyFile[]; checks: CheckLine[]; due: DueCheck[]; alert: { name: string; signs: string[]; now: boolean; day: string } | null; paper: string; programmes: boolean; lines: HistoryLine[]; may: boolean }

/** What was ticked needs a person at once. The list says so, not we. */
export const isNow = (who: 'mother' | 'baby', signs: string[]): boolean => signs.some((s) => s in checkLists[who].now);
export const signWords = (who: 'mother' | 'baby', sign: string): string => checkLists[who].now[sign] ?? checkLists[who].soon[sign] ?? sign;

/* ---------- Home visits ---------- */
export type RoundState = 'plan' | 'done' | 'away' | 'no' | 'off';
export type RoundNeed = 'none' | 'soon' | 'now';
export const roundTasks = of<Record<string, string>>(data.rounds.tasks);
export const roundStates = of<Record<'done' | 'away' | 'no', string>>(data.rounds.states);
export const roundNeeds = of<Record<RoundNeed, string>>(data.rounds.needs);
export interface RoundVisit { id: string; name: string; age: number; phone: string | null; address: string; why: string; careful: string; day: string; tasks: { key: string; title: string }[] }
/** What the phone keeps for one day. After `until` it is thrown away. */
export interface RoundPack { centre: { id: string; name: string; phone: string }; me: string; /** Only this person sends what this phone has kept. */ meId: string; day: string; until: string; visits: RoundVisit[]; emergency: { title: string; number: string }[] }
export interface RoundAnswer { visit: string; name: string; state: 'done' | 'away' | 'no'; tasks: Record<string, 'done' | 'not'>; words: string; need: RoundNeed }
export interface RoundRow { id: string; patientId: string; patient: string; who: string; whoId: string; day: string; state: RoundState; need: RoundNeed; seen: boolean; answer: string; words: string; address: string; why: string; careful: string; tasks: { title: string; done: 'done' | 'not' | null }[]; at: string | null; late: boolean; may: boolean }
export interface RoundBoard { rows: RoundRow[]; numbers: { need: number; today: number; done: number; late: number }; days: { labels: string[]; values: number[] }; people: { name: string; value: number }[]; team: { id: string; name: string }[]; may: boolean; today: string }

/** Not usable any more: another day, or the time is over. A clock that was turned back does not help for longer than a day. */
export const packIsOver = (p: { until: string; day: string }, now: Date): boolean => now.getTime() >= Date.parse(p.until) || now.getTime() < Date.parse(p.until) - 24 * 3_600_000;
/** Who is still to be seen, with what waits on this phone. */
export const openVisits = (p: RoundPack, waiting: { visit: string }[]): RoundVisit[] => p.visits.filter((v) => !waiting.some((w) => w.visit === v.id));
/** Something is missing before it can be kept. */
export function answerLacks(a: RoundAnswer, tasks: { key: string; title: string }[]): string | null {
    if (a.state === 'done' && tasks.some((t) => !a.tasks[t.key])) return 'Say for each task if you did it.';
    if (a.need !== 'none' && a.words.trim().length < 5) return 'Write in a few words what the clinic has to know.';
    return null;
}
