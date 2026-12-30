import data from '../close-care.json' with { type: 'json' };
import type { Values } from './vitals';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type LineKind = keyof typeof data.kinds;
export type WishTopic = keyof typeof data.wishes;
export const closeRules = data.rules;
export const everyWords = data.every as Record<string, string>;
export const lineKinds = data.kinds as Record<LineKind, string>;
export const wishTopics = data.wishes as Record<WishTopic, string>;

export interface SheetLine { key: string; title: string; kind: LineKind; unit: string }
export interface LastStepLine { key: string; words: string; who: string; paper: boolean }
export interface CareSheet<B> { id: string; name: string; body: B; replaces: string | null; by: string; byId: string; at: string; signed: { by: string; at: string } | null }
export interface CareSheetsPage<B> { me: string; can: { write: boolean; sign: boolean }; sheets: CareSheet<B>[] }
export type HourSheetBody = { every: number; lines: SheetLine[] };
export type LastSheetBody = { steps: LastStepLine[] };

export interface HourRow { id: string; name: string; place: string | null; sheet: string; every: number; last: string | null; /** Hours of the last 12 that are over and have no line. */ missing: number; /** The time that runs now has no line yet. */ due: boolean }
export interface HourBoard { at: string; rows: HourRow[]; sheets: number; waits: number; lastDays: boolean; chart: { labels: string[]; done: number[]; none: number[] } }
export interface HourSlot { at: string; now: boolean; line: { id: string; values: Record<string, string>; note: string; by: string; written: string; late: boolean } | null; before: { values: Record<string, string>; note: string; by: string; why: string }[]; measured: { at: string; by: string; values: Values }[] }
export interface HourChart { id: string; name: string; every: number; lines: SheetLine[]; began: string; by: string; ended: string | null; /** The newest first. */ slots: HourSlot[] }
export interface Decision { id: number; words: string; talked: string; until: string; by: string; byId: string; at: string; second: { by: string; at: string } | null; state: 'waits' | 'counts' | 'over' | 'off'; off: { by: string; at: string; why: string } | null }
export type ShortDecision = Pick<Decision, 'state' | 'words' | 'until'>;
interface Person { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null }
export interface StayHoursPage { id: string; patient: Person; place: string | null; open: boolean; now: string; can: { round: boolean }; lastDays: boolean; decision: ShortDecision | null; sheets: { id: string; name: string; every: number; lines: string[] }[]; chart: HourChart | null }
export interface StayWordsPage { id: string; patient: Person; place: string | null; open: boolean; died: boolean; me: string; today: string; can: { round: boolean }; wishes: Partial<Record<WishTopic, { words: string; said: string; by: string; at: string }[]>>; decisions: Decision[] }
export interface Stamp { by: string; on: string; words: string }
export interface LastRow { id: string; name: string; number: number; day: string; time: boolean; next: string | null; open: number; hand: boolean; ready: boolean }
export interface LastBoard { rows: LastRow[]; signed: boolean }
export interface StayLastPage {
    id: string; patient: Person; ended: string; now: string; time: (Stamp & { at: string; doctor: string }) | null; steps: (LastStepLine & { state: 'open' | 'done' | 'skip'; stamp: Stamp | null })[]; notes: Stamp[]; hand: (Stamp & { to: string; company: string; second: string }) | null;
    wishes: Partial<Record<WishTopic, string>>; /** Things of this person that the hospital still keeps. */ things: number; admission: string | null; team: { id: string; name: string }[];
}

/** 0.1 + 0.2 stays 0.3. */
const sum = (all: string[]) => Math.round(all.reduce((n, v) => n + Number(v) * 100, 0)) / 100;

/** What went in and came out in the last 24 hours. It adds only what was written, and says how many hours are missing. */
export function balance(c: Pick<HourChart, 'lines' | 'slots' | 'every'>): { in: number; out: number; more: number; missing: number; unit: string; mixed: boolean } | null {
    const of = (kind: LineKind) => c.lines.filter((l) => l.kind === kind);
    const lines = [...of('in'), ...of('out')];
    if (lines.length === 0) return null;
    const slots = c.slots.slice(0, Math.round(1440 / c.every));
    const add = (kind: LineKind) => sum(of(kind).flatMap((l) => slots.map((s) => s.line?.values[l.key]).filter((v): v is string => v !== undefined)));
    const [i, o] = [add('in'), add('out')];
    const units = new Set(lines.map((l) => l.unit.trim().toLowerCase()));
    return { in: i, out: o, more: sum([String(i), String(-o)]), missing: slots.filter((s) => !s.line && !s.now).length, unit: lines[0]!.unit, mixed: units.size > 1 };
}

/** One line over the time, the oldest first. Hours without a number are left out, never drawn as zero. */
export function hourTrend(c: Pick<HourChart, 'slots'>, key: string): { labels: string[]; values: number[] } {
    const good = c.slots.filter((s) => s.line?.values[key] !== undefined).slice(0, 24).reverse();
    return { labels: good.map((s, i) => (good.findIndex((x) => x.at.slice(11) === s.at.slice(11)) === i ? s.at.slice(11) : `${s.at.slice(8, 10)}. ${s.at.slice(11)}`)), values: good.map((s) => Number(s.line!.values[key])) };
}

export const hourOrder = (rows: HourRow[]): HourRow[] => [...rows].sort((a, b) => b.missing - a.missing || Number(b.due) - Number(a.due) || (a.place ?? '').localeCompare(b.place ?? '', undefined, { numeric: true }));

export function hourHead(b: Pick<HourBoard, 'rows' | 'sheets'>): { state: 'good' | 'look'; title: string; text: string } {
    const missing = b.rows.filter((r) => r.missing > 0).length;
    const due = b.rows.filter((r) => r.due).length;
    if (missing > 0) return { state: 'look', title: missing === 1 ? 'One person has an hour without a line' : `${missing} people have hours without a line`, text: 'Write what you know. What nobody knows any more stays empty.' };
    if (due > 0) return { state: 'look', title: due === 1 ? 'One line is open now' : `${due} lines are open now`, text: 'For the time that runs now.' };
    if (b.rows.length === 0) return { state: 'good', title: 'Nobody is written by the hour', text: b.sheets === 0 ? 'First your hospital writes a sheet, and a doctor signs it.' : 'Open a person and choose a sheet of your hospital.' };
    return { state: 'good', title: 'Every hour has a line', text: 'It says only that somebody wrote. Look at the person.' };
}

const decisions: Record<Decision['state'], { area: Area; title: string }> = { waits: { area: 'day', title: 'Does not count yet. A second doctor has to agree' }, counts: { area: 'control', title: 'A decision counts' }, over: { area: 'store', title: 'The day to look at it again is over. Ask a doctor now' }, off: { area: 'setup', title: 'Does not count any more' } };
export const decisionWords = (state: Decision['state']) => decisions[state];

/** Quiet, and one thing at a time. */
export function lastNext(r: LastRow): string {
    if (!r.time) return 'Write the time';
    if (r.next) return r.next;
    return r.hand ? 'Everything is written down' : 'Nobody has taken over yet';
}
