import data from '../result-watch.json' with { type: 'json' };
import type { Tries } from './test-words.ts';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const watchRules = data;
export type NeedKey = keyof typeof data.needs;
export const needs = data.needs as Record<NeedKey, { title: string; next: string; for: string[] }>;
/** none: HQ has not said what is too much. few: not enough cases to say anything. */
export type Verdict = 'none' | 'few' | 'good' | 'bad';
export interface LookRow { key: string; title: string; about: string; verdict: Verdict; /** Of 100. Null: too few centres or cases to show it. */ value: number | null; of: number | null; limit: number | null; source: string; by: string; on: string | null }
export interface FunctionRow {
    key: string; title: string; state: 'ready' | 'running' | 'paused' | 'back' | 'done'; percent: number; next: number | null; has: number; of: number; /** Have it, and nothing is missing. */ ready: number;
    /** Why the next step waits. Null: it can go, or there is none. */ stops: string | null; law: string; why: { key: NeedKey; many: number }[];
}
export interface WatchText extends Tries { key: string; title: string; asked: number }
export interface WatchPage {
    counted: string | null; looks: LookRow[]; functions: FunctionRow[]; held: { id: string; name: string; needs: NeedKey[] }[]; heldMore: number;
    weeks: { labels: string[]; shown: number[]; opened: number[]; asked: number[]; stuck: number[]; /** Questions by how long they waited. */ waits: number[]; /** Weeks with too few centres. */ hidden: number };
    texts: WatchText[]; leastCentres: number; enough: number; days: number; maySet: boolean; mayUpdate: boolean;
}

export const verdicts: Record<Verdict, { area: Area; words: string }> = { bad: { area: 'support', words: 'Too much' }, none: { area: 'day', words: 'Not decided yet' }, few: { area: 'control', words: 'Too few to say' }, good: { area: 'money', words: 'Good' } };
export const waitLabels = ['Under 4 hours', '4 to 24 hours', '1 to 3 days', 'Longer'];
export const part = (n: number, of: number): number => (of === 0 ? 0 : Math.floor((100 * n) / of));

/** What a person of HQ should do now. The worst thing first. */
export function watchHead(p: WatchPage): { title: string; text: string } {
    if (p.counted === null) return { title: 'Nothing was counted yet', text: 'It counts each night. Tomorrow you see the first numbers.' };
    const bad = p.looks.filter((l) => l.verdict === 'bad');
    if (bad.length) return { title: bad.length === 1 ? bad[0]!.title : `${bad.length} numbers are too high`, text: 'No new centre gets these functions now. Who has them keeps them. Look, and call the centres.' };
    const none = p.looks.filter((l) => l.verdict === 'none').length;
    if (none) return { title: `${none} ${none === 1 ? 'limit is' : 'limits are'} not decided`, text: 'Write down what is too much, and who decided it. Before that, no new centre gets the function.' };
    const go = p.functions.filter((f) => f.state === 'running' && f.stops === null).length;
    if (go) return { title: `${go} ${go === 1 ? 'function can' : 'functions can'} go to more centres`, text: 'The numbers are good. A person decides.' };
    return p.functions.every((f) => f.state === 'done') ? { title: 'Every centre has all of it', text: 'We go on counting each night.' } : { title: 'Nothing is wrong', text: 'Nothing has to be done now.' };
}
/** Texts that fail most stand first. With few readers a text is not judged. */
export const toImprove = (texts: WatchText[], enough: number): WatchText[] => texts.filter((t) => t.opened >= enough && t.stuck > 0).sort((a, b) => b.stuck / b.opened - a.stuck / a.opened);
export function functionState(f: FunctionRow): { area: Area; words: string } {
    if (f.state === 'done') return { area: 'money', words: 'All centres' };
    if (f.state === 'ready') return { area: 'control', words: 'Not started' };
    if (f.state === 'back') return { area: 'support', words: 'Taken back' };
    if (f.state === 'paused') return { area: 'support', words: 'Paused' };
    return f.percent === 0 ? { area: 'day', words: 'First centres' } : { area: 'centres', words: `${f.percent}% of centres` };
}
