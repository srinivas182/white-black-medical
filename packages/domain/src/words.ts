/**
 * The words of the pages for patients, in the language that a person chose.
 *
 * English is the key: t`You have ${n} visits` looks for "You have {0} visits". What is not there, or not checked, stays English.
 * Nothing that a person wrote ever goes through here.
 */
type Blank = string | number | null | undefined | false;

let words: Record<string, string> = {};
let lang = 'en';
let quiet = false;

/** Called before the page is drawn, so nobody sees it jump. */
export function speak(code: string, found: Record<string, string>): void { lang = code; words = found; }
/** The pages of the staff stay English, also for somebody who chose another language as a patient. */
export function hush(on: boolean): void { quiet = on; }
export const spoken = (): string => (quiet ? 'en' : lang);

const find = (key: string): string => (quiet ? key : (words[key] ?? key));
/** "{1} on {0}": another language can need another order. */
export const fill = (text: string, blanks: Blank[]): string => text.replace(/\{(\d+)\}/g, (all, n: string) => { const v = blanks[Number(n)]; return v === undefined && Number(n) >= blanks.length ? all : v === null || v === undefined || v === false ? '' : String(v); });

export function t(parts: TemplateStringsArray, ...blanks: Blank[]): string {
    return fill(find(parts.reduce((all, p, i) => (i === 0 ? p : `${all}{${i - 1}}${p}`), '')), blanks);
}

/** For a sentence that comes from a list of ours, or from the server. */
export const say = (text: string): string => find(text);

/** For what the server says with a name or a number inside: "Lerato is added" has the shape of "{0} is added". The name stays as it is. */
export function sayFilled(text: string): string {
    const whole = find(text);
    if (whole !== text || quiet || lang === 'en') return whole;
    let best: { fixed: number; found: string } | null = null;
    for (const [en, other] of Object.entries(words)) {
        if (!en.includes('{0}')) continue;
        const pieces = en.split(/\{\d+\}/);
        const fixed = pieces.join('').length;
        // Too little that is fixed would fit everything.
        if (fixed < 8 || (best && fixed <= best.fixed)) continue;
        const order = [...en.matchAll(/\{(\d+)\}/g)].map((m) => Number(m[1]));
        const hit = new RegExp(`^${pieces.map((p) => p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('(.+?)')}$`).exec(text);
        if (hit) { const blanks: string[] = []; order.forEach((n, i) => { blanks[n] = hit[i + 1]!; }); best = { fixed, found: fill(other, blanks) }; }
    }
    return best?.found ?? text;
}

/** The same for a whole list of choices. */
export const said = <K extends string>(list: Record<K, string>): Record<K, string> => Object.fromEntries(Object.entries(list).map(([k, v]) => [k, find(v as string)])) as Record<K, string>;

/** Are the same blanks in both? A lost one would lose a day or a name. */
export const blanksOf = (text: string): string[] => [...new Set(text.match(/\{\w+\}/g) ?? [])].sort();
export const sameBlanks = (a: string, b: string): boolean => blanksOf(a).join() === blanksOf(b).join();

export type WordState = 'missing' | 'draft' | 'half' | 'checked';
export const wordStates: Record<WordState, string> = { missing: 'Missing', draft: 'Not checked', half: 'One of two', checked: 'Checked' };
export interface WordRow { id: string; en: string; place: string; /** Health, consent and privacy: two people have to read it. */ careful: boolean; state: WordState; text: string; by: string; second: string; at: string | null; version: number; /** Our own first try, from the program. */ ours: boolean }
export interface WordPlace { key: string; title: string; /** Has to be complete before patients can choose the language. */ core: boolean; careful: boolean; all: number; checked: number; draft: number }
export interface WordBoard {
    lang: string; langs: { key: string; title: string }[]; places: WordPlace[]; rows: WordRow[]; found: number;
    numbers: { all: number; checked: number; draft: number; missing: number; /** Texts that are missing before patients can choose it. */ core: number };
    offered: boolean; on: boolean; test: boolean; people: { name: string; value: number }[]; weeks: { labels: string[]; checked: number[]; written: number[] };
    older: { en: string; text: string }[]; pick: { place: string; state: WordState | ''; find: string };
}
/** Whole percent, and never 100 while something is missing. */
export const share = (part: number, all: number): number => (all === 0 ? 0 : part >= all ? 100 : Math.min(99, Math.floor((100 * part) / all)));
/** Cuts a text at its blanks, so the page can show them in a colour. */
export const cutBlanks = (text: string): { text: string; blank: boolean }[] => text.split(/(\{\w+\})/).filter(Boolean).map((part) => ({ text: part, blank: /^\{\w+\}$/.test(part) }));
