import data from '../lab.json' with { type: 'json' };
import type { Tube } from './lab';
import type { WorkTalk } from './lab-machines';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type WorkState = 'todo' | 'typed' | 'out' | 'off' | 'pilot';
export type Flag = '' | 'none' | 'low' | 'high' | 'odd' | 'call';
export type MachineState = 'ready' | 'due' | 'bad' | 'closed';
export type PartKind = 'number' | 'pick' | 'words';
export const ways = data.ways as Record<'said' | 'paper' | 'other', string>;
export const readDays = data.readDays;

export interface WorkRow {
    id: string; sampleId: string; patientId: string; patient: string; file: number; test: string; tube: Tube; code: string; sticker: boolean; urgent: boolean; careful: boolean; /** Another laboratory did it. */ outside?: boolean; state: WorkState; version: number;
    came: string; /** Minutes until it was out, or until now. */ waits: number; due: string | null; late: boolean; /** Its machine has no good check. */ held: boolean; typedBy: string; orderedBy: string; out: string | null;
    /** One is out, and a new one is being made. */ corrects: boolean; corrected: boolean; flag: '' | 'odd' | 'call'; call: '' | 'open' | 'done'; doubt: boolean; seen: string | null; /** open: out before the pathologist has signed. */ sign: '' | 'open' | 'done'; /** Nobody confirmed it in time. */ raised: boolean; /** Who has it now, while it cannot wait. */ holder: string; /** old: the patient saw one that does not count any more. */ shown: 'yes' | 'old' | null;
}
export interface MachineRow { id: string; name: string; state: MachineState; last: string | null; until: string | null; words: string; waits: number }
export interface BenchBoard {
    now: string; rows: WorkRow[]; machines: MachineRow[]; numbers: { todo: number; typed: number; calls: number; doubts: number; late: number; /** The middle one of 30 days. */ minutes: number | null; told: number | null };
    days: { labels: string[]; came: number[]; out: number[] }; may: { type: boolean; release: boolean; setUp: boolean }; /** Tests without a description of the result. */ missing: number; /** Methods to read. Null: not here. */ methods: number | null; /** Machines that send by themselves. Null: not here. */ talk: { used: boolean; waits: number; silent: { name: string; since: string | null }[] } | null;
}
export interface Value { key: string; name: string; unit: string; kind: PartKind; value: string; low: string; high: string; flag: Flag }
export interface Version { id: string; version: number; /** Empty: typed by you, and you type it again. */ values: Value[]; words: string; reason: string; by: string; at: string; /** The report of another laboratory. */ paper?: { number: string; signed: string; day: string } | null; counts: boolean }
export interface PartHere { key: string; name: string; unit: string; kind: PartKind; words: string[]; low: string; high: string; none: boolean }
export interface WorkPage {
    /** The name of the other system, when that one leads for this test. */ trial?: string | null;
    row: WorkRow; /** Which laboratory. */ lab?: string; born: string; sex: string; reason: string; taken: string | null; machine: MachineRow | null; parts: PartHere[]; versions: Version[]; before: { at: string; values: Value[] } | null; advice: string; blind: boolean;
    /** What a machine sent about it. Null: not here, or you type it a second time. */ talk: WorkTalk | null;
    /** How this test is done here. */ methods: { id: string; name: string; number: number; read: boolean; over: boolean }[];
    signs: Sign[]; /** Only a pathologist may release this test. */ needs: boolean; /** Why it needs a good look. */ look: string[]; phrases: Phrase[];
    lines: { id: number; words: string; by: string; at: string }[]; doctors: { name: string; phone: string }[]; /** To whom it went, one after the other. */ hands: { name: string; why: string; at: string }[];
    may: { type: boolean; release: boolean; tell: boolean; sure: boolean; read: boolean; show: boolean; machines: boolean; /** Write words for the doctor. */ comment: boolean; sign: boolean; later: boolean };
}
export interface Sign { id: string; kind: 'sign' | 'more'; words: string; name: string; paper: string; pathologist: boolean; at: string; /** Under the version that counts. */ counts: boolean }
export interface Phrase { id: string; title: string; words: string }
export type Alone = keyof typeof data.alone;
export interface SignRow {
    id: string; seen: number; testId: string; test: string; tube: Tube; code: string; sticker: boolean; patient: string; born: string; urgent: boolean; /** Empty: typed by you. */ values: Value[]; before: Record<string, string> | null; why: Alone[];
    typedBy: string; /** Minutes since it was typed. */ waits: number; orderedBy: string; /** Minutes since it went out. */ out: number | null; raised: boolean; /** False: only a pathologist signs this test. */ may: boolean;
}
export interface SignPage {
    rows: SignRow[]; calls: SignRow[]; later: SignRow[]; reasons: Record<Alone, string>; most: number; callMinutes: number; phrases: Phrase[]; signs: boolean;
    numbers: { minutes: number | null; calls: number; inTime: number }; days: { labels: string[]; alone: number[]; together: number[] };
}
/** Usual results of one test, ready for one signature. The server looks at each one again. */
export interface SignGroup { testId: string; test: string; rows: SignRow[] }
export function signGroups(rows: SignRow[], most: number): SignGroup[] {
    const by = new Map<string, SignGroup>();
    for (const r of rows) if (r.may && r.why.length === 0) by.set(r.testId, { testId: r.testId, test: r.test, rows: [...(by.get(r.testId)?.rows ?? []), r] });
    return [...by.values()].map((g) => ({ ...g, rows: g.rows.slice(0, most) })).sort((a, b) => b.rows.length - a.rows.length);
}
/** Everything that needs an own look: what cannot wait first. "alone" is a rule of the laboratory and says nothing about the result. */
export const signAlone = (rows: SignRow[]): SignRow[] => { const rank = (r: SignRow) => (r.values.some((v) => v.flag === 'call') ? 0 : r.urgent ? 1 : r.why.includes('odd') ? 2 : 3); return rows.filter((r) => r.why.length > 0 || !r.may).sort((a, b) => rank(a) - rank(b)); };
/** How often each reason stands there, the most frequent one first. */
export function whyCounts(rows: SignRow[], reasons: Record<Alone, string>): { name: string; value: number }[] {
    const n = new Map<Alone, number>();
    for (const r of rows) for (const k of r.why) n.set(k, (n.get(k) ?? 0) + 1);
    return [...n].map(([k, value]) => ({ name: reasons[k], value })).sort((a, b) => b.value - a.value);
}
export interface Level { key?: string | null; name: string; unit: string; low: string; high: string }
export interface MachineCheck { id: number; kind: 'check' | 'closed'; ok: boolean; values: (Level & { value: string; ok: boolean })[]; words: string; by: string; at: string }
export interface MachineFull extends MachineRow { levels: (Level & { key: string })[]; hours: number; active: boolean; checks: MachineCheck[]; trend: { key: string; labels: string[]; values: number[] }[] }
export interface Range { sex: 'any' | 'female' | 'male'; from: number | null; to: number | null; low: string; high: string; callLow: string; callHigh: string }
export interface Part { key?: string | null; name: string; unit: string; kind: PartKind; words: { word: string; flag: '' | 'odd' | 'call' }[]; ranges: Range[]; least: string; most: string; /** Percent away from the last one. */ jump?: string }
export interface MyResult { id: string; /** It has a page of its own, in plain words. */ plain?: boolean; who: string; centre: string; test: string; day: string; /** Being looked at again: no value is shown. */ again: boolean; advice: string; by: string; values: { name: string; value: string; unit: string; low: string; high: string }[] }

export const machineWords: Record<MachineState, [Area, string]> = { ready: ['money', 'Right'], due: ['day', 'Needs a check'], bad: ['support', 'Failed its check'], closed: ['support', 'Closed'] };

/** What stands beside a value. Always words, never only a colour. */
export const flagWords: Record<Flag, string> = { '': '', none: 'No range for this person', low: 'Below the range', high: 'Above the range', odd: 'Not as usual', call: 'Cannot wait' };
export const isOdd = (f: Flag): boolean => f !== '' && f !== 'none';

/** "3.5 to 5.1", "below 5.1", or nothing. */
export const rangeWords = (r: { low: string; high: string }): string => (r.low && r.high ? `${r.low} to ${r.high}` : r.low ? `${r.low} or more` : r.high ? `${r.high} or less` : '');

/** 95 is "1 h 35 min". */
export const longFor = (minutes: number): string => (minutes < 60 ? `${minutes} min` : minutes < 2880 ? `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}` : `${Math.round(minutes / 1440)} days`);

/** What has to happen next, in one place, so all pages say the same. */
export function nextStep(r: WorkRow): { area: Area; words: string } {
    if (r.call === 'open') return { area: 'support', words: 'Call now' };
    if (r.doubt) return { area: 'support', words: 'Look again' };
    if (r.sign === 'open' && r.state === 'out') return { area: 'support', words: 'Not signed yet' };
    if (r.held) return { area: 'day', words: 'Waits for the machine' };
    if (r.state === 'typed') return { area: 'centres', words: r.corrects ? 'Check the correction' : 'To check' };
    if (r.state === 'pilot') return { area: 'centres', words: 'Only to compare' };
    if (r.state === 'todo') return r.late ? { area: 'support', words: 'Late' } : { area: 'day', words: r.corrects ? 'Correct it' : 'To test' };
    return r.state === 'off' ? { area: 'control', words: 'Refused' } : { area: 'money', words: r.corrected ? 'Out, corrected' : 'Out' };
}
export type WorkFilter = 'all' | 'todo' | 'typed' | 'top';
export const pickWork = (rows: WorkRow[], f: WorkFilter): WorkRow[] => rows.filter((r) => f === 'all' || (f === 'top' ? r.call === 'open' || r.doubt : r.state === f));

/** For the list of the doctor. */
export function letterSays(r: WorkRow): { area: Area; words: string } {
    if (r.call === 'open') return { area: 'support', words: 'Needs you now' };
    if (r.doubt) return { area: 'support', words: 'In doubt' };
    if (r.corrected && !r.seen) return { area: 'support', words: 'Corrected' };
    return r.flag === 'odd' ? { area: 'day', words: 'Not as usual' } : r.flag === 'call' ? { area: 'support', words: 'Could not wait' } : { area: 'money', words: 'As usual' };
}
