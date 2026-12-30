import data from '../sleep.json';
import type { NumbersFile } from './monitors';
import type { SpecialPatient } from './specialists';
import type { TheatreSide } from './theatre';

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export const sleepRules = data.rules;
export type SleepWay = keyof typeof data.ways;
export type SleepTo = keyof typeof data.to;
export const sleepWays = data.ways as Record<SleepWay, string>;
export const sleepTo = data.to as Record<SleepTo, string>;
export type SleepPhase = 'look' | 'ready' | 'asleep' | 'end' | 'recovery' | 'left';
export type SleepLook = 'none' | 'old' | 'go' | 'wait' | 'unseen';

export interface SleepQuestion { key: string; words: string; look: '' | 'yes' | 'no' }
export interface ScorePart { key: string; words: string; least: number | null; options: { words: string; points: number }[] }
export interface WakeRule { name: string; source: string; parts: ScorePart[]; enough: number; times: number; again: number }
export interface SleepRow {
    id: string; name: string; number: number | null; what: string; side: TheatreSide; day: string; at: string | null; urgent: boolean; surgeon: string; phase: SleepPhase; look: SleepLook; since: string | null; /** The next score. */ due: string | null; late: boolean;
    score: { total: number; enough: boolean; at: string } | null; signed: boolean; /** Left without the score, and no doctor has looked at it. */ unlooked: boolean;
}
export interface SleepBoard { today: string; at: string; rows: SleepRow[]; /** Minutes in recovery, the middle of 14 days. */ middle: number | null; hasLook: boolean; hasWake: boolean; chart: { labels: string[]; with: number[]; without: number[] } }
export interface SleepStep { id: number; kind: SleepKind; words: string; by: string; at: string; written: string | null; undone: { why: string; by: string } | null }
export type SleepKind = 'look' | 'unseen' | 'begin' | 'given' | 'note' | 'end' | 'came' | 'score' | 'left' | 'without' | 'seen' | 'signed' | 'added';
export interface SleepScore { id: number; at: string; staff: string; total: number; need: number; enough: boolean; low: string[]; parts: { words: string; said: string; points: number }[]; words: string }
type Stamp<T = object> = (T & { at: string; staff: string }) | null;
export interface SleepFile {
    id: string; version: number; patient: SpecialPatient | null; name: string; arrival: number | null; allergies: { words: string; from: string; day: string }[]; child: boolean; what: string; side: TheatreSide; day: string; at: string | null; urgent: string | null; surgeon: { id: string; name: string }; off: string | null; said: string;
    now: string; phase: SleepPhase; look: SleepLook; medicines: { home: string[]; here: string[] } | null; questions: { id: string; list: SleepQuestion[] } | null; score: (WakeRule & { id: string }) | null;
    last: Stamp<{ kind: 'look' | 'unseen'; answers?: { words: string; answer: 'yes' | 'no' | 'unknown'; note: string; look: boolean }[]; found?: string; plan?: string; told?: string; go?: boolean; why: string }>;
    begin: Stamp<{ how: string }>; end: Stamp; came: Stamp<{ words: string; taker: string }>; left: Stamp<{ kind: 'left' | 'without'; to: SleepTo; taker: string; words?: string; why?: string; second?: string }>; seen: Stamp<{ words: string }>; signed: Stamp<{ words: string }>;
    scores: SleepScore[]; due: string | null; late: boolean; /** Why this person cannot leave with the score yet. */ stops: string | null; steps: SleepStep[]; numbers: NumbersFile | null; can: { give: boolean; watch: boolean; seen: boolean };
}
export interface SleepRulesPage { me: string; can: { write: boolean; sign: boolean }; rules: ({ id: string; by: string; byId: string; at: string; signed: { by: string; at: string } | null } & ({ kind: 'look'; body: { questions: SleepQuestion[] } } | { kind: 'wake'; body: WakeRule }))[] }

export const sleepKinds: Record<SleepKind, string> = { look: 'Looked before', unseen: 'Not looked at before', begin: 'Anaesthesia began', given: 'Given', note: 'Note', end: 'Anaesthesia ended', came: 'Came to recovery', score: 'Recovery score', left: 'Left recovery', without: 'Left without the score', seen: 'A doctor looked at it', signed: 'Signed', added: 'Added' };

/** One word for the list, and what is next. */
export function sleepLook(r: Pick<SleepRow, 'phase' | 'look' | 'late' | 'signed' | 'unlooked'>): { area: Area; words: string } {
    if (r.phase === 'recovery') return r.late ? { area: 'store', words: 'Score is due' } : { area: 'support', words: 'In recovery' };
    if (r.phase === 'asleep') return { area: 'control', words: 'Asleep' };
    if (r.phase === 'end') return { area: 'control', words: 'Hand over' };
    if (r.phase === 'left') return r.unlooked ? { area: 'store', words: 'Left without the score' } : r.signed ? { area: 'money', words: 'Signed' } : { area: 'day', words: 'To sign' };
    if (r.phase === 'ready') return { area: 'money', words: r.look === 'unseen' ? 'Cannot wait' : 'Can go ahead' };
    return r.look === 'wait' ? { area: 'store', words: 'Not yet' } : r.look === 'old' ? { area: 'day', words: 'Look again' } : { area: 'day', words: 'To look at' };
}
export const sleepSteps: [SleepPhase, string][] = [['look', 'Look'], ['ready', 'Begin'], ['asleep', 'Asleep'], ['end', 'Hand over'], ['recovery', 'Wake up'], ['left', 'Sign']];

export function sleepHead(b: Pick<SleepBoard, 'rows'>): { title: string; text: string; area: Area } {
    const late = b.rows.filter((r) => r.late).length;
    const here = b.rows.filter((r) => r.phase === 'recovery').length;
    const look = b.rows.filter((r) => r.phase === 'look').length;
    if (late > 0) return { title: late === 1 ? '1 score is due' : `${late} scores are due`, text: 'Go to the bed. This page has no alarm.', area: 'store' };
    if (here > 0) return { title: here === 1 ? '1 person is in recovery' : `${here} people are in recovery`, text: 'Every score is in time.', area: 'support' };
    if (look > 0) return { title: look === 1 ? '1 person has to be looked at' : `${look} people have to be looked at`, text: 'Before the day of the operation there is still time to change something.', area: 'day' };
    return { title: 'Nobody waits', text: 'New operations come from the list of the theatre.', area: 'money' };
}

/** What the picked answers give together. Null: something is missing, and a sum with a hole is never shown. */
export function wakeSum(rule: WakeRule, picked: Record<string, number | undefined>): { total: number; low: string[]; enough: boolean } | null {
    let total = 0;
    const low: string[] = [];
    for (const p of rule.parts) {
        const o = picked[p.key] === undefined ? undefined : p.options[picked[p.key]!];
        if (!o) return null;
        total += o.points;
        if (p.least !== null && o.points < p.least) low.push(p.words);
    }
    return { total, low, enough: total >= rule.enough && low.length === 0 };
}
/** The rule of the hospital in one sentence. */
export const wakeWords = (r: Pick<WakeRule, 'enough' | 'times' | 'again'>): string => `${r.enough} points or more${r.times > 1 ? `, ${r.times} times in a row` : ''}. Again every ${r.again} minutes.`;
/** Questions whose answer the hospital wants to hear more about. */
export const wantsNote = (q: SleepQuestion, answer: string): boolean => answer === 'unknown' || (q.look !== '' && q.look === answer);
