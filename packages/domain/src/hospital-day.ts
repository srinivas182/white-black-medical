import type { Visits } from './family-news';
import type { SpecialPatient } from './specialists';
import { t } from './words';
import book from '../wards.json' with { type: 'json' };

export type NeedKind = keyof typeof book.day.needs;
/** For the ward. */
export const needTitles = book.day.needs as Record<NeedKind, { title: string; first: boolean }>;
export const needKinds = Object.keys(needTitles) as NeedKind[];

export interface NeedLine { id: string; kind: NeedKind; words: string | null; by: string; at: string; minutes: number; coming: { at: string; by: string | null } | null; /** Without a name: taken back by the patient. */ done: { at: string; by: string | null } | null }
export interface QuestionLine { id: string; words: string; by: string; at: string; answer: { /** Null: talked about at the bed. */ words: string | null; by: string; at: string } | null }
export interface DayLine { id: string; words: string; day: string; /** About this time. */ at: string | null; state: 'next' | 'late' | 'done' }
export interface MealDish { id: string; name: string; words: string; /** The same word stands in the allergies. */ same: string[] }
export interface MealRow { meal: string; name: string; day: string; at: string; ends: string; open: boolean; choice: { dish: string | null; name: string | null; /** Chosen by the patient. */ mine: boolean; fits: boolean } | null; dishes: MealDish[] }
export interface MyDayRow {
    id: string; link: string; who: string; self: boolean; centre: string; today: string; at: string; lines: DayLine[]; nurse: string | null; /** Has written a note about today. */ doctor: string | null; visits: Visits | null;
    /** False: nothing by mouth. */ eats: boolean; kind: string | null; allergies: string[]; meals: MealRow[]; needs: NeedLine[]; questions: QuestionLine[];
}
export interface MyDayPage { rows: MyDayRow[] }

export interface DayPerson { id: string; name: string; place: string | null; ward: string; nurse: { id: string; name: string } | null; questions: number; eats: boolean; /** Has chosen the next meal, or may not eat. */ chosen: boolean }
export interface DayBoard { at: string; me: string; elsewhere: number; next: { id: string; name: string; day: string; at: string } | null; menu: boolean; people: DayPerson[]; needs: (NeedLine & { stay: string })[]; middle: number | null; chart: { labels: string[]; asked: number[] }; can: { round: boolean; menu: boolean } }
export interface AllergyNote { words: string; from: 'home' | 'visit' | 'script'; day: string }
export interface StayDayPage {
    id: string; open: boolean; patient: SpecialPatient; place: string | null; days: string[]; me: string; lines: (DayLine & { by: string; off: boolean })[]; tasks: { id: string; words: string; at: string | null }[];
    rule: { eats: boolean; kind: string | null; words: string | null; by: string; at: string } | null; kinds: { id: string; name: string }[]; allergies: AllergyNote[]; meals: MealRow[]; needs: NeedLine[]; questions: QuestionLine[]; can: { round: boolean };
}
export type TrayState = 'dish' | 'no' | 'nothing' | 'unfit' | 'open';
export interface Tray { id: string; name: string; born: string; ward: string; place: string | null; state: TrayState; dish: string | null; kind: string | null; words: string | null; allergies: AllergyNote[]; same: string[]; /** Changed after the kitchen began. */ late: boolean }
export interface KitchenList { at: string; days: string[]; day: string; meal: string | null; ends: string | null; over: boolean; meals: { id: string; name: string; at: string }[]; rows: Tray[]; can: { menu: boolean } }
export interface FoodMenu { kinds: { id: string; name: string }[]; meals: { id: string; name: string; at: string; until: string; before: boolean }[]; dishes: { id: string; name: string; words: string; meals: string[]; kinds: string[]; days: number[] }[] }

/** In the language of the patient. */
export const needWords = (k: NeedKind): string => ({ worse: t`I feel worse`, pain: t`I have pain`, toilet: t`Help to the toilet`, water: t`Water`, warm: t`A blanket`, talk: t`I want to talk to somebody` })[k];
/** With these the phone is not enough. */
export const bellFirst = (k: NeedKind): boolean => needTitles[k].first;

export function needState(n: NeedLine): string {
    if (n.done) return n.done.by ? t`Done` : t`Taken back`;
    return n.coming ? (n.coming.by ? t`${n.coming.by} comes` : t`Somebody comes`) : t`The ward sees it`;
}
export function lineTime(l: Pick<DayLine, 'at' | 'state'>): string {
    if (l.state === 'done') return t`Done`;
    if (l.at === null) return t`Some time in the day`;
    return l.state === 'late' ? t`It takes a little longer than ${l.at}` : t`About ${l.at}`;
}
export function mealState(m: MealRow, eats: boolean): string {
    if (!eats) return t`You may not eat or drink right now`;
    if (m.choice && !m.choice.fits) return t`Please choose again`;
    if (m.choice) return m.choice.dish === null ? t`You do not want to eat` : m.choice.name ?? '';
    return m.open ? (m.dishes.length ? t`Not chosen yet` : t`The kitchen decides`) : t`Not chosen. Ask your nurse`;
}
/** Until when, with the day only when it is another one. */
export const endsAt = (m: Pick<MealRow, 'ends'>, today: string): string => m.ends.slice(0, 10) === today ? t`Choose until ${m.ends.slice(11)}` : t`Choose until tomorrow, ${m.ends.slice(11)}`;
/** What comes next stands first, what is done last. */
export const sortLines = <T extends DayLine>(lines: T[]): T[] => [...lines.filter((l) => l.state !== 'done'), ...lines.filter((l) => l.state === 'done')];
export function dayHead(r: MyDayRow): { title: string; text: string } {
    const next = r.lines.find((l) => l.state !== 'done' && l.day === r.today);
    const open = r.needs.filter((n) => !n.done).length;
    const title = next ? next.words : t`Nothing is planned for now`;
    const text = next ? lineTime(next) : t`The ward writes here what comes next.`;
    return { title, text: open === 0 ? text : `${text}${/[.?!]$/.test(text) ? '' : '.'} ${open === 1 ? t`One wish is on its way.` : t`${open} wishes are on their way.`}` };
}

/** Pain and "I feel worse" first, then what nobody has answered, then the oldest. */
export const needOrder = <T extends NeedLine>(needs: T[]): T[] => needs.filter((n) => !n.done).sort((a, b) => Number(bellFirst(b.kind)) - Number(bellFirst(a.kind)) || Number(a.coming !== null) - Number(b.coming !== null) || b.minutes - a.minutes);
export function boardHead(needs: NeedLine[], questions: number): { title: string; text: string } {
    const open = needOrder(needs);
    const first = open.filter((n) => bellFirst(n.kind) && !n.coming).length;
    const text = questions === 0 ? 'No question waits for the round.' : `${questions} ${questions === 1 ? 'question waits' : 'questions wait'} for the round.`;
    if (first > 0) return { title: first === 1 ? 'One patient has pain or feels worse' : `${first} patients have pain or feel worse`, text: `Go there first. ${text}` };
    if (open.length > 0) return { title: open.length === 1 ? 'One patient needs something' : `${open.length} wishes are open`, text };
    return { title: 'Nobody needs anything now', text };
}

export const trayWords: Record<TrayState, string> = { dish: '', no: 'Does not want to eat', nothing: 'NOTHING TO EAT OR DRINK', unfit: 'Does not fit any more. Call the ward', open: 'Nobody has chosen. Call the ward' };
export const fromWords: Record<AllergyNote['from'], string> = { home: 'written at home', visit: 'form of a visit', script: 'on a prescription' };
/** "None" never stands here: it could mean that nobody has asked. */
export const allergyText = (a: AllergyNote[]): string => a.length === 0 ? 'Nobody wrote anything down' : a.map((x) => x.words).join('; ');
/** How many of each dish, and how many trays need a call first. */
export function kitchenCounts(rows: Tray[]): { dishes: { name: string; many: number }[]; trays: number; calls: number; allergies: number } {
    const names = [...new Set(rows.filter((r) => r.state === 'dish').map((r) => r.dish!))].sort();
    return { dishes: names.map((name) => ({ name, many: rows.filter((r) => r.state === 'dish' && r.dish === name).length })), trays: rows.filter((r) => r.state === 'dish').length, calls: rows.filter((r) => r.state === 'open' || r.state === 'unfit').length, allergies: rows.filter((r) => r.state !== 'nothing' && r.allergies.length > 0).length };
}
/** Bed by bed inside a ward, "bed 2" before "bed 10". */
export const byWard = (rows: Tray[]): [string, Tray[]][] => [...new Set(rows.map((r) => r.ward))].sort().map((w) => [w || 'No ward yet', rows.filter((r) => r.ward === w)]);
