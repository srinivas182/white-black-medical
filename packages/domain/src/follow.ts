import { foundAs } from './local-lab';
import data from '../follow.json' with { type: 'json' };
import type { FreshReport, ImageExam, ImageState } from './imaging';
import type { QuickOrder } from './inbox';
import type { LabPlace, LabTest, SampleState } from './lab';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const followRules = data;
export interface FollowRow {
    id: string; patientId: string; patient: string; file: number; phone: string | null; title: string; due: string; /** Days. */ late: number; who: string; whoId: string; mine: boolean; by: string; source: 'hand' | 'result' | 'order';
    /** The result it is about. Null: none, or not for this person. */ workId: string | null; /** The next visit is on this day. */ booked: string | null; lines: { id: number; words: string; by: string; at: string }[];
}
export interface Person { id: string; name: string }
export interface Hand { name: string; why: string; at: string }
export interface UrgentRow { id: string; patientId: string; patient: string; test: string; /** Since it is out. */ minutes: number; holder: string; mine: boolean; hands: Hand[] }
export interface OpenTest { id: string; patientId: string; patient: string; tests: string[]; days: number; state: SampleState; ordered: string }
export interface FollowPage {
    today: string; people: Person[]; rows: FollowRow[]; /** Given to others by this person. */ given: FollowRow[]; urgent: UrgentRow[]; /** Reports about pictures that this person has not read. */ reports?: FreshReport[]; tests: OpenTest[]; numbers: { late: number; today: number; later: number; tests: number };
    weeks: { labels: string[]; inTime: number[]; late: number[] }; /** Who can be asked about urgent results, in this order. Null: not for this person. */ duty: (Person & { on: boolean; away: boolean })[] | null; minutes: number;
}
/** What can be ordered from the note, and what waits. */
export interface StoryOrders {
    tests: { labs: LabPlace[]; tests: LabTest[]; /** What this person orders most. */ often: string[]; /** Null: the centre does not have it. */ quick?: QuickOrder | null } | null; exams: ImageExam[] | null; inApp: boolean;
    waiting: { id: string; kind: 'test' | 'picture'; what: string; state: SampleState | ImageState; at: string; urgent: boolean }[]; follow: FollowRow[]; people: Person[]; me: string;
}
/** On a line of the story. */
export interface EntryResult { version: number; flag: '' | 'odd' | 'call'; call: boolean; seen: boolean; told: boolean; again: boolean }

/** The one word beside a result in the story. */
export function resultSays(r: EntryResult): { area: Area; words: string } {
    if (r.call) return { area: 'support', words: 'Cannot wait' };
    if (r.again) return { area: 'day', words: 'Looked at again' };
    if (!r.seen) return { area: 'support', words: 'Not read yet' };
    return r.told ? { area: 'money', words: 'The patient knows' } : { area: 'day', words: 'Patient not told' };
}
export type When = 'late' | 'today' | 'week' | 'later';
export const whenWords: Record<When, string> = { late: 'Late', today: 'Today', week: 'In the next 7 days', later: 'Later' };
const plus = (day: string, n: number): string => { const d = new Date(`${day}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
export const whenOf = (due: string, today: string): When => (due < today ? 'late' : due === today ? 'today' : due <= plus(today, 7) ? 'week' : 'later');
/** In four piles, the empty ones left out. */
export const piles = (rows: FollowRow[], today: string): { when: When; rows: FollowRow[] }[] => (['late', 'today', 'week', 'later'] as When[]).map((when) => ({ when, rows: rows.filter((r) => whenOf(r.due, today) === when) })).filter((p) => p.rows.length > 0);
/** Days that people choose most. */
export const quickDays = (today: string): [string, string][] => [[today, 'Today'], [plus(today, 7), 'In a week'], [plus(today, 30), 'In a month'], [plus(today, 91), 'In 3 months']];

/** The line that goes into the note, so the note says what was ordered without typing it twice. */
export const orderLine = (kind: 'tests' | 'picture', what: string[], number: number): string => `${kind === 'tests' ? 'Tests ordered' : 'Picture ordered'}: ${what.join(', ')} (order ${number})`;
export const addLine = (text: string | undefined, line: string): string => [text?.trim(), line].filter(Boolean).join('\n');
/** Often used ones first, then by name. What is picked never disappears. */
export function pickTests<T extends { id: string; name: string }>(tests: T[], often: string[], typed: string, picked: string[], alike: Record<string, string[]> = {}): T[] {
    const rank = (t: T) => { const i = often.indexOf(t.id); return i < 0 ? often.length : i; };
    return tests.filter((t) => picked.includes(t.id) || foundAs(t.name, alike[t.id] ?? [], typed) !== null).sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name));
}
