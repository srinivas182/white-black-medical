import data from '../first-hour.json' with { type: 'json' };
import type { AllergyNote } from './hospital-day';
import { valueWords, type CardOpen, type Sex, type Taken, type TripLine } from './trips';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const hourRules = data.rules;
export type Way = keyof typeof data.ways;
export type HourKind = keyof typeof data.kinds;
export type HourEnd = keyof typeof data.ends;
export const ways = data.ways as Record<Way, string>;
export const hourKinds = data.kinds as Record<HourKind, string>;
export const hourEnds = data.ends as Record<HourEnd, string>;

export interface ArrivalRow {
    id: string; number: number; name: string; age: string; way: Way; came: string; /** Since the door, or until the end. */ minutes: number; /** Who looks after the patient. */ with: string; filed: boolean; state: 'on' | 'over' | 'off';
    ended: { at: string; why: string; words: string | null } | null;
}
export interface OpenArrival extends ArrivalRow {
    what: string; tasks: { all: number; done: number; late: number }; next: { words: string; /** Null: the hospital has signed no minutes. */ minutes: number | null } | null; /** The crew still has the patient. */ crew: boolean; hand: { by: string; mine: boolean; goes: string | null } | null;
}
export interface Coming { kind: 'trip' | 'ask'; id: string; number: number; name: string; age: string; /** The patient is in the car or at the door. */ here: boolean; over: boolean; due: { at: string; minutes: number } | null }
export interface HourBoard { at: string; /** The page with colours and bays is on. */ board: boolean; forms: boolean; sets: number; handover: boolean; open: OpenArrival[]; coming: Coming[]; /** Wait for what was done, for the bill. Null: not here. */ after: number | null; old: ArrivalRow[]; parts: { name: string; value: number }[]; weeks: { labels: string[]; values: number[] }; done: number }

export interface HourTask { id: string; kind: HourKind; words: string; state: 'open' | 'done' | 'not'; late: boolean; due: { at: string; minutes: number } | null; /** Minutes after the door. */ after: number | null; /** Done after its time. */ over: boolean; by: string | null; ended: string | null; end: string | null }
export type HourLineKind = 'came' | 'who' | 'file' | 'trip' | 'ambulance' | 'values' | 'words' | 'set' | 'task' | 'done' | 'not' | 'asks' | 'back' | 'took' | 'end' | 'card' | 'mustnot' | 'notso' | 'sorted' | 'doctor' | 'bay';
export interface HourLine { id: number; kind: HourLineKind; body: Record<string, unknown>; by: string; at: string; after: number }
export interface HandoverForm { id: string; fields: { key: string; title: string; help: string; must: boolean }[]; signed: string }
export interface HandoverRow { id: string; body: { title: string; words: string }[]; goes: string | null; by: string; mine: boolean; at: string; taken: { by: string; at: string } | null }
export interface ArrivalPage extends ArrivalRow {
    at: string; clock: string; /** The clock of the server. The one of a phone can be wrong. */ tick: string; who: { name: string; age: string; sex: Sex }; what: string; read: number; mine: boolean; /** The page with colours and bays is on. */ board: boolean;
    patient: { id: string; file: number; born: string; allergies: AllergyNote[]; opens: boolean } | null;
    crew: { number: number; state: 'on' | 'handed' | 'off'; crew: string; taken: Taken | null; lines: TripLine[]; read: number; mayTake: boolean } | null;
    ambulance: { number: number; words: string; call: { name: string; phone: string }; from: string } | null; /** "until" is the time of the centre. */ card: CardOpen | null; /** Written here, for everybody. */ mustNot: { key: string; words: string; from: 'card' | 'told'; by: string; at: string }[];
    tasks: HourTask[]; sets: { id: string; name: string; many: number; open: boolean; signed: string }[]; form: HandoverForm | null; hands: HandoverRow[]; lines: HourLine[]; /** There is a page about the money. */ after: boolean; trips: Coming[];
}
export interface HourForm { id: string; kind: 'set' | 'handover'; name: string; lines: { key: string; kind: string; words: string; minutes: number | null; help: string; must: boolean }[]; by: string; byId: string; at: string; replaces: boolean; used: number; signed: { by: string; at: string } | null }
export interface HourForms { me: string; can: { write: boolean; sign: boolean }; most: { set: number; handover: number; minutes: number }; forms: HourForm[] }

/** 7 min, 1 h 5 min. */
export const spell = (m: number): string => { const n = Math.max(0, Math.floor(m)); return n < 60 ? `${n} min` : n < 2880 ? `${Math.floor(n / 60)} h${n % 60 ? ` ${n % 60} min` : ''}` : `${Math.floor(n / 1440)} days`; };
/** Minutes and seconds since the door. From one hour on without seconds. */
export function doorClock(came: string, now: number): string {
    const s = Math.max(0, Math.floor((now - new Date(came).getTime()) / 1000));
    return s < 3600 ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : `${Math.floor(s / 3600)} h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}`;
}
/** Only for lines with signed minutes. Nothing is late by itself. */
export function dueWords(t: Pick<HourTask, 'due'>): string {
    if (!t.due) return 'No time is set';
    return t.due.minutes >= 1 ? `Until ${t.due.at.slice(11)}, ${spell(t.due.minutes)} left` : t.due.minutes >= 0 ? `Until ${t.due.at.slice(11)}, now` : `Late since ${t.due.at.slice(11)}`;
}
/** Late first, then what ends soonest, then the rest in the order of the set. */
export function taskOrder(tasks: HourTask[]): { open: HourTask[]; ended: HourTask[] } {
    const at = (t: HourTask) => t.due?.at ?? '9';
    return { open: tasks.filter((t) => t.state === 'open').sort((a, b) => (at(a) < at(b) ? -1 : at(a) > at(b) ? 1 : 0)), ended: tasks.filter((t) => t.state !== 'open') };
}
export function boardHead(b: Pick<HourBoard, 'open' | 'coming'>): { title: string; text: string } {
    const late = b.open.filter((r) => r.tasks.late > 0).length;
    if (late > 0) return { title: late === 1 ? 'One patient: something is late' : `${late} patients: something is late`, text: 'They stand on top. Late means: after the minutes that your doctors have signed.' };
    if (b.open.length > 0) return { title: b.open.length === 1 ? 'One patient is here' : `${b.open.length} patients are here`, text: 'This list says who has to wait for a line, not who is most ill.' };
    return { title: 'Nobody is here now', text: b.coming.length ? 'Somebody is on the way.' : 'One tap starts the clock. The name can wait.' };
}
export function rowState(r: OpenArrival): { area: Area; words: string } {
    if (r.tasks.late > 0) return { area: 'store', words: r.tasks.late === 1 ? 'One line is late' : `${r.tasks.late} lines are late` };
    if (r.crew) return { area: 'day', words: 'Still with the crew' };
    if (r.hand) return { area: 'day', words: 'Handover waits' };
    return r.tasks.all === 0 ? { area: 'setup', words: 'No set is open' } : r.tasks.done === r.tasks.all ? { area: 'money', words: 'All lines are done' } : { area: 'centres', words: `${r.tasks.done} of ${r.tasks.all} done` };
}
const text = (v: unknown): string => (typeof v === 'string' || typeof v === 'number' ? String(v) : '');
export function hourLine(l: Pick<HourLine, 'kind' | 'body'>): { title: string; words: string } {
    const b = l.body;
    const w = text(b.words);
    switch (l.kind) {
        case 'came': return { title: 'Came', words: ways[text(b.way) as Way] ?? '' };
        case 'who': return { title: 'Wrote who it is', words: [text(b.name) || 'No name', text(b.age) && `about ${text(b.age)}`].filter(Boolean).join(', ') };
        case 'file': return { title: 'Put into a file', words: `Number ${text(b.number)}` };
        case 'trip': return { title: 'Joined with an emergency trip', words: `Number ${text(b.number)}` };
        case 'ambulance': return { title: 'Joined with an ambulance request', words: `Number ${text(b.number)}` };
        case 'values': return { title: text(b.task) || 'Measured', words: valueWords((b.values ?? {}) as Record<string, number | string>).join('. ') };
        case 'words': return { title: 'Wrote', words: w };
        case 'set': return { title: 'Opened a set', words: text(b.name) };
        case 'task': return { title: 'Added a line', words: w };
        case 'done': return { title: `Done: ${text(b.task)}`, words: w };
        case 'not': return { title: `Not needed: ${text(b.task)}`, words: w };
        case 'asks': return { title: 'Wrote a handover', words: text(b.goes) ? `To ${text(b.goes)}` : 'Stays here' };
        case 'back': return { title: 'Took the handover back', words: '' };
        case 'took': return { title: b.from === 'crew' ? 'Took over from the crew' : 'Took over', words: text(b.goes) };
        case 'card': return { title: 'Opened the card of the patient', words: text(b.why) };
        case 'mustnot': return { title: 'Must not get', words: w };
        case 'notso': return { title: `Taken away: ${w}`, words: text(b.why) };
        case 'sorted': return { title: `Gave the colour ${text(b.name)}`, words: w };
        case 'doctor': return { title: 'A doctor is there', words: text(b.name) };
        case 'bay': return { title: text(b.name) ? `Moved to ${text(b.name)}` : 'Left the bay', words: '' };
        case 'end': return { title: 'Ended', words: [hourEnds[text(b.why) as HourEnd], w].filter(Boolean).join('. ') };
    }
}
/** One measure over time, from the crew and from here, for the chart. Only what somebody has typed. */
export function measuredOver(crew: Pick<TripLine, 'kind' | 'body' | 'clock' | 'gone'>[], lines: Pick<HourLine, 'kind' | 'body' | 'at'>[], key: string): { labels: string[]; values: number[] } {
    const all = [...crew.filter((l) => l.kind === 'values' && !l.gone).map((l) => ({ at: l.clock, body: l.body })), ...lines.filter((l) => l.kind === 'values').map((l) => ({ at: l.at.slice(11), body: l.body }))]
        .flatMap((l) => { const v = ((l.body.values ?? {}) as Record<string, unknown>)[key]; return typeof v === 'number' ? [{ at: l.at, v }] : []; });
    return { labels: all.map((x) => x.at), values: all.map((x) => x.v) };
}
/**
 * What is known about "must not get". An empty place is said, never "none".
 * A card is open for one person only. What colleagues have to know, this person writes down for all.
 */
export function mustNot(p: Pick<ArrivalPage, 'patient' | 'card' | 'crew' | 'mustNot' | 'lines'>): { known: { key: string | null; words: string; from: string }[]; /** Who has read a card, without writing it down for all. */ ask: string[] } {
    const from = { home: 'from the form at home', visit: 'from a visit', script: 'from a prescription' };
    const crew = (p.crew?.lines ?? []).filter((l) => l.kind === 'card' && !l.gone).flatMap((l) => text(l.body.words).split('\n').filter((x) => x.startsWith('Allergies: ') && x !== 'Allergies: nothing is written.').map((x) => x.slice(11).replace(/\.$/, '')));
    const known = [
        ...p.mustNot.map((m) => ({ key: m.key as string | null, words: m.words, from: `${m.from === 'card' ? 'from the card' : 'told here'}, ${m.by}, ${m.at.slice(11)}` })),
        ...(p.card?.allergies ?? []).filter((w) => !p.mustNot.some((m) => m.words.includes(w))).map((w) => ({ key: null, words: w, from: 'from the card. Only you see it' })),
        ...crew.map((w) => ({ key: null, words: w, from: 'the crew, from the card' })),
        ...(p.patient?.allergies ?? []).map((a) => ({ key: null, words: a.words, from: `${from[a.from]}, ${a.day}` })),
    ];
    const read = [...new Set(p.lines.filter((l) => l.kind === 'card').map((l) => l.by))];
    return { known, ask: p.card || p.mustNot.some((m) => m.from === 'card') ? [] : read };
}
