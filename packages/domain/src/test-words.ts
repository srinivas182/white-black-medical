import data from '../test-words.json' with { type: 'json' };

export const testWordRules = data.rules;
export type StuckWhy = keyof typeof data.whys;
export const stuckWhys = data.whys as Record<StuckWhy, string>;
export type TextState = 'wait' | 'asked' | 'signed';
export const textStates: Record<TextState, string> = { asked: 'Has to be written again', wait: 'Waits for a doctor', signed: 'Signed by a doctor' };

export interface TextRow {
    key: string; title: string; also: string[]; group: string; about: string; why: string; /** Exactly these words. */ mark: string; state: TextState; by: string; number: string; at: string | null; /** What the doctor wants changed. */ asked: string;
    source: string; /** How often patients did not understand the words that stand here now. */ stuck: number; stuckWhy: Record<string, number>;
}
export interface TextReader { id: string; kind: 'doctor' | 'speaker'; name: string; number: string; lang: string; until: string; open: boolean; last: string | null; read: number }
export interface TextBoard {
    rows: TextRow[]; groups: Record<string, string>; sourceName: string; readOn: string; missing: string[]; /** A test system: drafts are shown there. */ test: boolean; most: number;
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
