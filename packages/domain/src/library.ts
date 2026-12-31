type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
import type { Shelf } from './lessons';
export type Kind = 'way' | 'list' | 'report' | 'lesson';
export type Says = 'yes' | 'partly' | 'no';
export interface Line { text: string; note: string }
/** Null: fewer centres than we show, so nobody can guess who it was. */
export interface Answers { taken: number | null; answers: number | null; yes: number; partly: number; no: number }
export interface Item { id: string; kind: Kind; title: string; about: string; lines: Line[]; medical: boolean; doctor: { name: string; on: string } | null; out: string | null }
export interface ShelfItem extends Item { says: Answers; /** We have sent it. */ own: boolean; taken: string | null; said: Says | null }
export type SentState = 'waits' | 'doctor' | 'out' | 'no' | 'off';
export interface LibraryPage {
    least: number; kinds: Kind[]; mine: { kind: Kind; id: string; title: string }[]; items: ShelfItem[]; /** Taken out after we had made a copy. */ gone: { id: string; title: string; why: string; on: string | null }[];
    /** Lessons and starter sets. Null: not switched on here. */ more: Shelf | null;
    sent: { id: string; kind: Kind; title: string; state: SentState; why: string | null; on: string | null; says: Answers }[];
}
export interface BeforePage { kind: Kind; id: string; title: string; lines: Line[]; /** Mark of what was read. */ seen: string; care: boolean }
export interface DeskItem extends Item { state: SentState; centre: string; sent: string; days: number; /** Own words for people who give care: a doctor has to read it. */ care: boolean; readBy: string | null; mine: boolean; why: string | null }
export interface LibraryDesk {
    /** The page with the report and the starter sets. */ lessons: boolean; least: number; today: string; waits: DeskItem[]; out: (DeskItem & { says: Answers })[]; numbers: { out: number; centres: number; taken: number };
    weeks: { labels: string[]; sent: number[]; taken: number[] };
}

export const kinds: Record<Kind, { one: string; many: string; words: string; area: Area }> = {
    way: { one: 'Steps of a visit', many: 'Steps of a visit', words: 'Who does what, from the arrival to going home', area: 'day' }, list: { one: 'List for looking around', many: 'Lists for looking around', words: 'What to check in a room, and how often', area: 'control' }, report: { one: 'Report', many: 'Reports', words: 'A question to your own numbers', area: 'centres' },
    lesson: { one: 'Lesson', many: 'Lessons', words: 'What somebody changed, and what was different after', area: 'support' },
};
export const saysWords: Record<Says, string> = { yes: 'It helps', partly: 'It helps a little', no: 'It does not help' };
export const sentSays: Record<SentState, [string, Area]> = { waits: ['We read it', 'day'], doctor: ['A doctor reads it', 'day'], out: ['Others can take it', 'money'], no: ['Not this one', 'support'], off: ['Not offered now', 'setup'] };

/** One sentence about the answers. Small numbers stay hidden. */
export function answersSay(a: Answers, least: number): string {
    if (a.answers === null) return a.taken === null ? `Fewer than ${least} centres use it` : `${a.taken} centres use it. Too few answers yet`;
    return `${a.yes} of ${a.answers} centres say it helps`;
}
export const goodShare = (a: Answers): number | null => (a.answers ? Math.round((100 * a.yes) / a.answers) : null);

export type Order = 'title' | 'helps' | 'new';
export function shelf(items: ShelfItem[], kind: Kind | 'all', typed: string, order: Order): ShelfItem[] {
    const want = typed.trim().toLowerCase();
    const fits = items.filter((i) => (kind === 'all' || i.kind === kind) && (want === '' || [i.title, i.about, ...i.lines.map((l) => l.text)].some((w) => w.toLowerCase().includes(want))));
    return fits.sort((a, b) => (order === 'helps' ? (goodShare(b.says) ?? -1) - (goodShare(a.says) ?? -1) : order === 'new' ? (b.out ?? '').localeCompare(a.out ?? '') : 0) || a.title.localeCompare(b.title));
}
