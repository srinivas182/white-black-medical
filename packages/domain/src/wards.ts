import type { LateLine } from './ward-paper';
import book from '../wards.json' with { type: 'json' };
import type { LiveBoard, Mark, StayFind } from './bed-board.ts';
import type { SpecialPatient } from './specialists.ts';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type BedState = keyof typeof book.states;
export type StayWay = keyof typeof book.ways;
export const bedStates = book.states;
export const stayWays = book.ways;
export const namesMinutes = book.namesMinutes;

export interface WardCan { setup: boolean; names: boolean; ask: boolean; give: boolean; end: boolean; clean: boolean; plan: boolean; /** Looks at who opened what. */ check?: boolean; /** Sees the round and the calls. */ round?: boolean; /** Works with medical aids, or counts costs. */ cases?: boolean; /** Lists on paper, and typing them in later. */ paper?: boolean }
export interface BedBox {
    id: string; name: string; state: BedState | 'taken'; words: string; /** Since when it is dirty or broken. */ minutes: number | null;
    /** Null: empty, or not for this person. */ stay: { id: string; number: number; ready: boolean; days: number; /** Null: names are hidden. */ name: string | null } | null;
}
export interface WardBox { id: string; name: string; kind: string; onDuty: { name: string; leads: boolean }[]; beds: BedBox[] }
export interface BedBoard {
    wards: WardBox[]; names: boolean; counts: { all: number; free: number; taken: number; cleaning: number; shut: number }; asked: { id: string; number: number; minutes: number; ward: string | null; name: string | null }[];
    days: { labels: string[]; beds: number[]; came: number[]; went: number[] }; can: WardCan; /** Null: the live board is off. */ live: LiveBoard | null;
}
export interface AskPage { people: { id: string; name: string; number: number; born: string; service: string; doctor: string; state: 'arrived' | 'inside' | 'done'; since: string }[]; wards: { id: string; name: string }[] }
export interface StayPage {
    id: string; number: number; state: 'asked' | 'in' | 'gone' | 'no'; patient: SpecialPatient; /** Null: not for this person. */ why: string | null; wish: string | null; place: string | null; since: string | null; days: number | null; ready: boolean; /** What was prepared at home. */ coming: string | null; /** Null: taking people in is not turned on. */ admission: { band: 'yes' | 'unknown' | 'none'; things: number; held: number } | null;
    /** The stay ended with it. */
    died: boolean;
    lines: { what: string; at: string; by: string; words: string }[]; free: { ward: string; beds: { id: string; name: string }[] }[]; can: WardCan; files: boolean; /** Null: the live board is off. */ find: StayFind | null; /** News for the family is turned on. */ family: boolean; /** Typed in later, after a time without network. */ paper?: LateLine[]; /** Goes home, or went: not somebody who has died. */ goes?: boolean;
}
export interface ShiftRow { id: string; name: string; starts: string; ends: string; active: boolean }
export interface WardSetupPage { wards: { id: string; name: string; kind: string; active: boolean; beds: { id: string; name: string; state: BedState; marks: string[] }[]; needs: Record<string, number> }[]; shifts: ShiftRow[]; most: number; /** Null: the live board is off. */ marks: Mark[] | null; aim: number | null; can: WardCan }
export interface WardPlanPage {
    ward: { id: string; name: string } | null; wards: { id: string; name: string }[]; shifts: ShiftRow[]; missing: number; before: string; after: string; can: WardCan; team: { id: string; name: string }[];
    days: { day: string; today: boolean; past: boolean; shifts: { shift: string; people: { id: string; name: string; leads: boolean; mine: boolean; over: boolean; /** A day off that came after the plan. */ away: boolean }[]; /** Null: the hospital has not said it. */ need: number | null; missing: number }[] }[];
    mine: { ward: string; from: string; until: string; leads: boolean }[];
}

export const bedArea = (s: BedState | 'taken'): Area => ({ open: 'money', taken: 'centres', cleaning: 'day', repair: 'store', closed: 'control' } as const)[s];
export const bedWords = (s: BedState | 'taken'): string => (s === 'taken' ? 'Taken' : book.states[s].title);
/** "7 beds are free". What cannot wait comes first. */
export function bedHead(b: Pick<BedBoard, 'counts' | 'asked'>): { title: string; text: string } {
    const { all, free, taken, cleaning } = b.counts;
    if (all === 0) return { title: 'No beds yet', text: 'Write down your wards and beds first.' };
    const left = `${free} ${free === 1 ? 'bed is' : 'beds are'} free`;
    if (b.asked.length > 0) return { title: `${b.asked.length} ${b.asked.length === 1 ? 'person waits' : 'people wait'} for a bed`, text: free === 0 ? `No bed is free${cleaning > 0 ? `, and ${cleaning} ${cleaning === 1 ? 'has' : 'have'} to be cleaned` : ''}.` : `${left}.` };
    return { title: free === 0 ? 'No bed is free' : left, text: `${taken} of ${all} are taken${cleaning > 0 ? `, ${cleaning} to clean` : ''}.` };
}
/** "since 25 min", "since 3 h". */
export const sinceWords = (minutes: number): string => (minutes < 1 ? 'just now' : minutes < 60 ? `since ${minutes} min` : minutes < 2880 ? `since ${Math.floor(minutes / 60)} h` : `since ${Math.floor(minutes / 1440)} days`);
export const dayWords = (days: number): string => (days === 0 ? 'since today' : days === 1 ? '1 day' : `${days} days`);
/** Ends on the next morning. */
export const overnight = (s: Pick<ShiftRow, 'starts' | 'ends'>): boolean => s.ends <= s.starts;
export const shiftWords = (s: ShiftRow): string => `${s.starts} to ${s.ends}${overnight(s) ? ', next day' : ''}`;
