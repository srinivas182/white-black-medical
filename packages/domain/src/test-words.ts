import data from '../test-words.json' with { type: 'json' };

export const testWordRules = data.rules;
export type StuckWhy = keyof typeof data.whys;
export const stuckWhys = data.whys as Record<StuckWhy, string>;
export type TextState = 'wait' | 'asked' | 'signed';
export const textStates: Record<TextState, string> = { asked: 'Has to be written again', wait: 'Waits for a doctor', signed: 'Signed by a doctor' };

/** How many people opened a result with these words, and how many did not understand them. */
export interface Tries { opened: number; stuck: number }
export interface TextRow {
    key: string; title: string; also: string[]; group: string; about: string; why: string; /** Exactly these words. */ mark: string; state: TextState; by: string; number: string; at: string | null; /** What the doctor wants changed. */ asked: string; /** New words beside the signed ones. Patients do not see them yet. */ next: { about: string; why: string; mark: string; asked: string } | null;
    /** The words of now against the signed ones before them. Null: there were none. */ compare: { now: Tries; before: Tries } | null;
    source: string; /** How often patients did not understand the words that stand here now. */ stuck: number; stuckWhy: Record<string, number>;
}
export interface TextReader { id: string; kind: 'doctor' | 'speaker'; name: string; number: string; lang: string; until: string; open: boolean; last: string | null; read: number }
export interface TextBoard {
    rows: TextRow[]; groups: Record<string, string>; sourceName: string; readOn: string; missing: string[]; /** A test system: drafts are shown there. */ test: boolean; most: number; /** So many openings before we say anything. */ enough: number;
    numbers: { all: number; signed: number; wait: number; asked: number; stuck: number }; langs: { title: string; checked: number; all: number }[]; weeks: { labels: string[]; signed: number[]; stuck: number[] };
    readers: TextReader[]; choices: { key: string; title: string }[];
}

export interface DoctorItem { key: string; title: string; also: string[]; group: string; about: string; why: string; mark: string; source: string; sourceName: string; readOn: string; asked: string; /** What a doctor signed before these words were changed. */ old: { about: string; why: string } | null }
export interface SpeakerItem { id: string; place: string; en: string; text: string; version: number; /** Two people have to read it. */ two: boolean }
interface ReaderTop { name: string; number: string; lang: string; langName: string; until: string; test: boolean; left: number; done: number }
export type ReaderPage = ReaderTop & ({ kind: 'doctor'; items: DoctorItem[] } | { kind: 'speaker'; items: SpeakerItem[] });

/** Ready words, for a doctor of a centre who chooses them. */
export interface ReadyText { key: string; title: string; about: string; why: string; signed: boolean }
/** Under a result: which ready texts stand on the page. */
export interface ReadyHere { /** With the name of the test or the value, as it stands on the page. */ keys: { key: string; name: string }[]; signed: boolean }

export interface Piece { text: string; fresh: boolean }
/** The new words, with a mark on what was not there before: a doctor who read the old ones reads only the difference. */
export function whatIsNew(old: string, now: string): Piece[] {
    const [a, b] = [old.split(' '), now.split(' ')];
    // The longest row of words that stands in both, in the same order.
    const len = Array.from({ length: a.length + 1 }, () => new Array<number>(b.length + 1).fill(0));
    for (let i = a.length - 1; i >= 0; i--) for (let j = b.length - 1; j >= 0; j--) len[i]![j] = a[i] === b[j] ? len[i + 1]![j + 1]! + 1 : Math.max(len[i + 1]![j]!, len[i]![j + 1]!);
    const out: Piece[] = [];
    const add = (text: string, fresh: boolean) => { const last = out.at(-1); if (last && last.fresh === fresh) last.text += ` ${text}`; else out.push({ text, fresh }); };
    for (let i = 0, j = 0; j < b.length;) {
        if (i < a.length && a[i] === b[j]) { add(b[j]!, false); i++; j++; } else if (i < a.length && len[i + 1]![j]! >= len[i]![j + 1]!) i++; else { add(b[j]!, true); j++; }
    }
    return out;
}
/** How many words went away or came new: a text can also get shorter. */
export const isShorter = (old: string, now: string): boolean => whatIsNew(old, now).every((p) => !p.fresh) && old !== now;

export type Better = 'few' | 'better' | 'worse' | 'same';
export const betterWords: Record<Better, string> = { few: 'Too few to say', better: 'Better than before', worse: 'Worse than before', same: 'No clear difference' };
/** Of 100 people who opened it. */
export const rate = (t: Tries): number => (t.opened === 0 ? 0 : Math.round((1000 * t.stuck) / t.opened) / 10);
/** Two groups against each other. We speak of a difference only when chance alone would make it less than about once in twenty times. */
export function isBetter(now: Tries, before: Tries, enough: number): Better {
    if (now.opened < enough || before.opened < enough) return 'few';
    const [a, b] = [Math.min(1, now.stuck / now.opened), Math.min(1, before.stuck / before.opened)];
    const all = Math.min(1, (now.stuck + before.stuck) / (now.opened + before.opened));
    const wide = Math.sqrt(all * (1 - all) * (1 / now.opened + 1 / before.opened));
    return wide === 0 || Math.abs(a - b) < 1.96 * wide ? 'same' : a < b ? 'better' : 'worse';
}
