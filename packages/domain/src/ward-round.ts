import type { NextOne } from './ward-ease';
import type { QuestionLine } from './hospital-day';
import type { SpecialPatient } from './specialists';
import type { LateLine } from './ward-paper';
import book from '../wards.json' with { type: 'json' };

export type Urgency = keyof typeof book.urgencies;
export type Due = keyof typeof book.dues;
export type CallState = 'open' | 'coming' | 'said' | 'here' | 'off';
export type CallStep = 'coming' | 'said' | 'pass' | 'here' | 'off';
export const urgencies = book.urgencies;
export const dues = book.dues;

export interface RoundRow {
    id: string; patient: string; name: string; ward: string; place: string | null; days: number; ready: boolean;
    /** A doctor has signed a note about today. */ seen: { by: string; at: string } | null; /** Day of the last note of a doctor. */ last: string | null;
    /** Results since then. */ fresh: number; tasks: number; /** Questions of the patient for the round. */ asks?: number; call: 'late' | 'open' | 'coming' | null;
}
export interface CallLine { kind: CallStep | 'asked' | 'late'; words: string | null; /** Null: the program. */ by: string | null; to: string | null; at: string }
export interface CallRow {
    id: string; stay: string; patient: string; name: string; place: string | null; urgency: Urgency; what: string; now: string | null; ask: string; by: string; at: string;
    /** Until the first answer, or until now. */ minutes: number; /** Below 0: over the time of the hospital. Null: no rule, or answered. */ left: number | null; state: CallState; doctor: { id: string; name: string }; mine: boolean; lines: CallLine[];
}
export interface Doctor { id: string; name: string; /** Works on this ward now. */ here: boolean }
export interface CallRuleView { minutes: Record<Urgency, number>; name: string; phone: string; words: string; by: string; at: string }
export interface RoundBoard {
    today: string; at: string; me: string; rows: RoundRow[]; /** On wards that this person does not open now. */ elsewhere: number; calls: CallRow[]; /** Minutes to an answer, the middle one of 14 days. */ middle: number | null; answered: number;
    chart: { labels: string[]; there: number[]; seen: number[] }; rule: CallRuleView | null; doctors: Doctor[]; toSign: number; can: { round: boolean; sets: boolean; rule: boolean; setup: boolean };
}
export interface WardTaskRow { id: string; words: string; due: Due; /** Measuring ends with the values, not with a tap. */ kind?: 'task' | 'measure'; /** The hour, when it has one. */ hour?: string | null; by: string; at: string; set: string | null; end: { done: boolean; by: string; at: string; words: string | null } | null }
export interface SetLine { key: string; kind: 'test' | 'task' | 'think'; words: string; test: string | null; due: Due | ''; /** Not on the list of tests any more. */ gone: boolean; /** Another laboratory: name and sample leave the house. */ outside: boolean }
export interface WardSet { id: string; name: string; replaces: string | null; by: string; byId: string; at: string; signed: { by: string; at: string } | null; used: number; lines: SetLine[] }
export interface SetsPage { sets: WardSet[]; me: string; most: number; tests: { id: string; name: string; lab: string }[]; can: { write: boolean; sign: boolean } }
export interface StayRound {
    id: string; number: number; open: boolean; patient: SpecialPatient; place: string | null; days: number | null; why: string | null; ready: boolean; seen: RoundRow['seen']; last: string | null; fresh: number; today: string; me: string;
    /** Typed in later, after a time without network. */ paper?: LateLine[]; /** What the patient asked. Null: not here. */ questions?: QuestionLine[] | null; tasks: WardTaskRow[]; calls: CallRow[]; doctors: Doctor[]; sets: WardSet[]; tests: boolean; next: NextOne | null; can: { round: boolean; story: boolean; write: boolean; ready: boolean };
}

const late = (c: Pick<CallRow, 'state' | 'left'>): boolean => c.state === 'open' && c.left !== null && c.left < 0;
export const isLate = late;

/** What the page says first. A ward that waits comes before everything else. */
export function roundHead(b: Pick<RoundBoard, 'rows' | 'calls' | 'me'>): { title: string; text: string } {
    const open = b.calls.filter((c) => c.state === 'open');
    const mine = open.filter((c) => c.mine);
    const left = b.rows.filter((r) => r.seen === null).length;
    const seen = `${b.rows.length - left} of ${b.rows.length} were seen by a doctor today.`;
    if (mine.length > 0) return { title: mine.length === 1 ? 'A ward waits for you' : `${mine.length} calls wait for you`, text: seen };
    if (open.length > 0) return { title: open.length === 1 ? 'One call has no answer yet' : `${open.length} calls have no answer yet`, text: seen };
    if (b.rows.length === 0) return { title: 'Nobody is here now', text: 'Whoever gets a bed stands here at once.' };
    return { title: left === 0 ? 'Everybody was seen today' : left === 1 ? 'One person was not seen yet' : `${left} people were not seen yet`, text: seen };
}

/** "3 min left", "12 min over the time". */
export function callClock(c: Pick<CallRow, 'state' | 'left' | 'minutes'>): string {
    const time = (n: number) => (n < 120 ? `${n} min` : `${Math.floor(n / 60)} h`);
    if (c.state !== 'open') return `Answer after ${time(c.minutes)}`;
    if (c.left === null) return c.minutes < 1 ? 'Just now' : `Waits for ${time(c.minutes)}`;
    return c.left < 0 ? `${time(-c.left)} over the time` : `${time(c.left)} left`;
}

export function callSays(c: Pick<CallRow, 'state' | 'left' | 'doctor'>): { area: 'store' | 'day' | 'money' | 'control' | 'support'; words: string } {
    switch (c.state) {
        case 'open': return late(c) ? { area: 'store', words: 'Nobody has answered' } : { area: 'day', words: `Waits for ${c.doctor.name}` };
        case 'coming': return { area: 'support', words: `${c.doctor.name} comes` };
        case 'said': return { area: 'money', words: 'Answered' };
        case 'here': return { area: 'money', words: 'The doctor was here' };
        case 'off': return { area: 'control', words: 'Not needed any more' };
    }
}

export function lineSays(l: CallLine): string {
    const by = l.by ?? '';
    switch (l.kind) {
        case 'asked': return `${by} called ${l.to ?? ''}`;
        case 'coming': return `${by}: I come`;
        case 'said': return `${by}: ${l.words ?? ''}`;
        case 'pass': return `${by} gave it to ${l.to ?? ''}${l.words ? `. ${l.words}` : ''}`;
        case 'here': return `The doctor was here. Written by ${by}${l.words ? `. ${l.words}` : ''}`;
        case 'off': return `${by}: nobody has to come. ${l.words ?? ''}`;
        case 'late': return `Over the time. A message went to ${l.words ?? 'the next person'}`;
    }
}

/** What the page offers after "Order from a set": nothing that is not there any more is ticked. */
export const pickable = (s: WardSet): SetLine[] => s.lines.filter((l) => l.kind !== 'think' && !l.gone);
