import data from '../first-hour.json' with { type: 'json' };
import type { Sex } from './trips';

type SortColour = 'red' | 'orange' | 'yellow' | 'green' | 'blue' | 'black';
export const sortKeys = data.colours as SortColour[];
export const colourWords: Record<SortColour, string> = { red: 'Red', orange: 'Orange', yellow: 'Yellow', green: 'Green', blue: 'Blue', black: 'Black' };

export interface SortLine { key: string; colour: SortColour; /** What the hospital calls it. */ name: string; help: string; /** A doctor at the latest. Null: the hospital has written none. */ minutes: number | null; /** Look again, as long as nobody has come. */ again: number | null }
export interface SortForm { id: string; /** The most urgent one first, as the hospital wrote it. */ lines: SortLine[] }
export interface Bay { id: string; name: string; many: boolean; /** Minutes since somebody left it, and nobody has said that it is ready. */ dirty: number | null; since: string | null }
export interface GivenColour { key: string; form: string; colour: SortColour; name: string; place: number; /** From an order that does not count any more. */ old: boolean; by: string; at: string; words: string; /** Minutes left. Below zero: over. Null: no time, or a doctor is there. */ see: number | null; again: number | null }
export interface WallRow { id: string; number: number; minutes: number; bay: string | null; unknown: boolean; mustNot: boolean; late: number; colour: GivenColour | null; doctor: { name: string; at: string } | null }
export interface BoardRow extends WallRow { name: string; age: string; sex: Sex; what: string; with: string; /** Came without a name, and has one since then. */ found: string | null }
export interface PastColour { name: string; colour: SortColour; many: number; /** Had a time from the hospital, and a doctor came. */ timed: number; inTime: number; /** The middle, minutes until a doctor was there. */ middle: number | null }
export interface EmergencyBoard { at: string; form: SortForm | null; rows: BoardRow[]; bays: Bay[]; coming: number; setup: boolean; /** Own name, when this person is a doctor. */ me: string; past: { sorted: number | null; doctor: number | null; colours: PastColour[] } }
export interface Wall { at: string; form: SortForm | null; rows: WallRow[]; bays: Bay[]; coming: number }
export interface SignedForm extends SortForm { by: string; byId: string; at: string; signed: { by: string; at: string } | null }
export interface BoardSetup { me: string; can: { write: boolean; sign: boolean }; most: { colours: number; minutes: number; bays: number }; forms: SignedForm[]; bays: Bay[] }

/** Nobody has looked, or by an order that does not count any more. */
export const unsorted = (r: WallRow): boolean => r.colour === null || r.colour.old;
export const over = (r: WallRow): boolean => r.doctor === null && ((r.colour?.see ?? 0) < 0 || (r.colour?.again ?? 0) < 0);

/**
 * Without a colour first: nobody knows how ill this person is. Then the order of the hospital, then whose time is over, then who came first.
 * Without signed colours only the time counts.
 */
export function waitOrder<T extends WallRow>(rows: T[]): T[] {
    const at = (r: T): number[] => [unsorted(r) ? -1 : r.colour!.place, over(r) ? 0 : 1, -r.minutes, r.number];
    return [...rows].sort((a, b) => { const [x, y] = [at(a), at(b)]; const i = x.findIndex((v, n) => v !== y[n]); return i < 0 ? 0 : x[i]! - y[i]!; });
}

const min = (n: number) => (n < 60 ? `${n} min` : `${Math.floor(n / 60)} h${n % 60 ? ` ${n % 60} min` : ''}`);
/** One line about the time. Over is said in words, never only in red. */
export function timeWords(r: WallRow): { words: string; bad: boolean } | null {
    if (r.doctor) return { words: `A doctor is there since ${r.doctor.at.slice(11)}`, bad: false };
    const c = r.colour;
    if (!c) return null;
    if (c.see !== null && c.see < 0) return { words: `A doctor should have been there ${min(-c.see)} ago`, bad: true };
    if (c.again !== null && c.again < 0) return { words: `Look again, since ${min(-c.again)}`, bad: true };
    const all = [c.see !== null && (c.see === 0 ? 'A doctor now' : `A doctor in ${min(c.see)} at the latest`), c.again !== null && `look again in ${min(c.again)}`].filter(Boolean).join(', ');
    return all ? { words: all.charAt(0).toUpperCase() + all.slice(1), bad: false } : null;
}

export function boardTitle(b: Pick<Wall, 'rows' | 'form'>): { title: string; text: string; state: 'bad' | 'look' | 'good' } {
    const waits = b.rows.filter((r) => r.doctor === null);
    const [free, late] = [b.form ? waits.filter(unsorted).length : 0, waits.filter(over).length];
    if (b.rows.length === 0) return { title: 'Nobody is here now', text: 'The next patient stands here with one tap.', state: 'good' };
    if (!b.form) return { title: b.rows.length === 1 ? 'One patient is here' : `${b.rows.length} patients are here`, text: 'Your hospital has signed no colours yet. The list goes by time, and says nothing about how ill somebody is.', state: 'look' };
    if (free > 0) return { title: free === 1 ? 'One patient has no colour' : `${free} patients have no colour`, text: `Look at them first. Nobody has said yet how urgent it is.${late > 0 ? ` And the time of ${late === 1 ? 'one patient' : `${late} patients`} is over.` : ''}`, state: 'bad' };
    if (late > 0) return { title: late === 1 ? 'The time of one patient is over' : `The time of ${late} patients is over`, text: 'By the minutes that your doctors have signed.', state: 'bad' };
    return { title: waits.length === 0 ? 'A doctor is with everybody' : waits.length === 1 ? 'One patient waits for a doctor' : `${waits.length} patients wait for a doctor`, text: 'Everybody has a colour, and no time is over.', state: 'good' };
}

/** People who can be mixed up: without a name, or with the same one. */
export function mixUps(rows: BoardRow[]): string[] {
    const named = new Map<string, BoardRow[]>();
    for (const r of rows.filter((x) => !x.unknown)) { const k = r.name.trim().toLowerCase(); named.set(k, [...(named.get(k) ?? []), r]); }
    const list = (of: BoardRow[]) => of.map((r) => `number ${r.number}`).join(' and ');
    const unknown = rows.filter((r) => r.unknown);
    return [
        ...(unknown.length > 1 ? [`${unknown.length} people without a name are here: ${list(unknown)}. Say the number, and look at the band.`] : []),
        ...[...named.values()].filter((of) => of.length > 1).map((of) => `${of.length} people are called ${of[0]!.name}: ${list(of)}. Say the number, and ask for the birth date.`),
    ];
}
export const freeBays = (b: Pick<Wall, 'bays' | 'rows'>): number => b.bays.filter((x) => !x.many && x.dirty === null && !b.rows.some((r) => r.bay === x.id)).length;
