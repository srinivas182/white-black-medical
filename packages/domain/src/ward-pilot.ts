import data from '../ward-pilot.json' with { type: 'json' };
import { measures, type MeasureKey } from './vitals';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const pilotRules = data.rules;
export type GivenKey = keyof typeof data.given;
export const givenWords = data.given as Record<GivenKey, string>;
export type PilotReason = keyof typeof data.reasons;
export const pilotReasons = data.reasons as Record<PilotReason, { title: string; breaks: boolean; words: boolean }>;
export type PointKind = keyof typeof data.points;
export const pointKinds = data.points as Record<PointKind, { title: string; area: Area }>;

/** One thing that stands in a chart. kind: a measurement, "given" for a medicine, "allergy". */
export interface ChartItem { kind: MeasureKey | 'given' | 'allergy'; words: string; value: string; at: string | null }
export type RowState = 'same' | 'value' | 'time' | 'ours' | 'theirs';
export interface ChartAnswer { id: number; reason: PilotReason; words: string | null; care: boolean; by: string; at: string; lead: boolean }
export interface PilotTask { id: string; title: string; who: string; due: string; late: boolean; state: 'open' | 'look' | 'fine' }
export interface ChartRow { line: number; kind: ChartItem['kind']; words: string; state: RowState; ours: { value: string; at: string | null } | null; theirs: { value: string; at: string | null } | null; minutes: number | null; answer: ChartAnswer | null; open: boolean; /** Could have harmed, and no lead has looked yet. */ waits: boolean; task: PilotTask | null }
export interface PilotChart { id: string; name: string; bed: string | null; day: string; picked: boolean; same: number; all: number; open: number; care: number; by: string; at: string; mine: boolean; rows: ChartRow[] }
export interface PilotTalk { id: string; day: string; at: string; by: string; people: string[]; minutes: number; go: 'on' | 'pause'; words: string | null; points: { key: string; kind: PointKind; words: string; task: PilotTask | null }[] }
export interface PilotSign { kind: 'doctor' | 'nurse'; name: string; words: string; at: string; charts: number; /** Something has changed since. */ old: boolean }
export type PilotMissing = 'days' | 'charts' | 'open' | 'care' | 'paused' | 'tasks';
export interface PilotHead { id: string; ward: string; system: string; from: string; to: string; day: number; days: number; begun: string | null; stopped: { by: string; at: string; why: string } | null; paused: boolean; least: number; minutes: number; words: string; by: string; doctor: string; nurse: string }
export interface PilotBoard {
    pilots: { id: string; ward: string; from: string; live: boolean }[]; today: string; pilot: PilotHead | null;
    ready: { key: string; words: string; done: { by: string; at: string } | null }[]; facts: { words: string; ok: boolean; note: string }[];
    talk: PilotTalk | null; talks: PilotTalk[]; charts: Omit<PilotChart, 'rows'>[]; next: { stay: string; name: string; bed: string } | null; people: { stay: string; name: string; bed: string }[];
    counts: { charts: number; lines: number; same: number; open: number; care: number; tasks: number }; reasons: { name: string; value: number }[]; missing: PilotMissing[]; signs: PilotSign[]; days: { labels: string[]; same: number[]; differs: number[]; talks: boolean[] };
    /** To begin one. */ wards: { id: string; name: string }[]; doctors: { id: string; name: string }[]; nurses: { id: string; name: string }[]; may: { run: boolean; compare: boolean; sign: 'doctor' | 'nurse' | null };
}

export const rowLook: Record<RowState, { area: Area; words: string }> = { same: { area: 'money', words: 'The same' }, value: { area: 'store', words: 'Says something else' }, time: { area: 'day', words: 'Another time' }, ours: { area: 'control', words: 'Only in ours' }, theirs: { area: 'control', words: 'Only in the old one' } };
export const missingWords: Record<PilotMissing, string> = { days: 'The days are not over yet', charts: 'Too few charts were compared', open: 'A difference has no good reason yet', care: 'Something could have harmed, and no lead has looked', paused: 'The pilot is paused', tasks: 'A task is not finished' };
export const measureOf = (k: string) => measures.find((m) => m.key === k);
export const itemTitle = (r: { kind: ChartItem['kind']; words: string }): string => (r.kind === 'given' ? r.words : r.kind === 'allergy' ? `Allergy: ${r.words}` : measureOf(r.kind)?.title ?? r.kind);
export const itemValue = (kind: ChartItem['kind'], value: string): string => (kind === 'allergy' ? 'Written down' : kind === 'given' ? value : `${value.replace('.', ',')} ${measureOf(kind)?.unit ?? ''}`.trim());
/** Never rounded up: 99.6 is not 100. */
export const sameShare = (same: number, all: number): string => (all === 0 ? 'None yet' : `${Math.floor((100 * same) / all)}%`);

/** What stands on top. It never says that a ward is safe: people do. */
export function pilotHead(b: Pick<PilotBoard, 'pilot' | 'ready' | 'counts' | 'talk' | 'missing' | 'signs'>): { title: string; text: string; area: Area } {
    const p = b.pilot;
    if (!p) return { title: 'One ward first, beside the old system', text: 'Two weeks in both. Every day a short talk, and charts compared line by line.', area: 'centres' };
    if (p.stopped) return { title: 'It was stopped', text: `${p.stopped.by}: ${p.stopped.why}. The ward works only in ${p.system}.`, area: 'control' };
    if (!p.begun) { const n = b.ready.filter((r) => !r.done).length; return n > 0 ? { title: n === 1 ? 'One thing is not ready' : `${n} things are not ready`, text: 'Tick them when you have seen them yourself.', area: 'day' } : { title: 'It can begin', text: 'Everything on your list is ticked.', area: 'money' }; }
    if (p.paused) return { title: 'It is paused', text: `Work only in ${p.system}. The next talk decides if it goes on.`, area: 'store' };
    if (b.counts.care > 0) return { title: b.counts.care === 1 ? 'One difference could have harmed' : `${b.counts.care} differences could have harmed`, text: 'A lead has to look at it today.', area: 'store' };
    if (!b.talk) return { title: 'Today nobody has talked yet', text: `A few minutes, standing. Day ${p.day} of ${p.days}.`, area: 'day' };
    const fresh = b.signs.filter((s) => !s.old).length;
    if (fresh === 2) return { title: 'Both leads have signed', text: `${p.system} still leads until your hospital decides something else.`, area: 'money' };
    if (b.missing.length === 0) return { title: 'The two leads can look at it', text: 'The numbers are here. What they mean is for people to say.', area: 'centres' };
    return { title: `Day ${p.day} of ${p.days}`, text: `${p.system} leads. ${b.counts.open > 0 ? `${b.counts.open} ${b.counts.open === 1 ? 'difference needs' : 'differences need'} a reason.` : 'No difference is open.'}`, area: 'centres' };
}

export interface TypedItem { id: string; kind: ChartItem['kind'] | ''; words: string; value: string; at: string }
/** Lines that nobody has filled in are left out. */
export const filled = (rows: TypedItem[]): TypedItem[] => rows.filter((r) => r.kind !== '' && (r.words.trim() !== '' || r.value.trim() !== '' || r.at !== ''));
export const talkClock = (seconds: number): { text: string; over: boolean } => { const s = Math.max(0, Math.floor(seconds)); return { text: `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`, over: s >= data.rules.talkMinutes * 60 }; };
