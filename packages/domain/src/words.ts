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

/** Are the same blanks in both? A lost one would lose a day or a name. */
export const blanksOf = (text: string): string[] => [...new Set(text.match(/\{\w+\}/g) ?? [])].sort();
export const sameBlanks = (a: string, b: string): boolean => blanksOf(a).join() === blanksOf(b).join();

export interface WordRow { id: string; en: string; place: string; careful: boolean; state: 'missing' | 'draft' | 'half' | 'checked'; text: string; by: string; second: string; at: string | null; /** The English changed, this was the text before. */ old: string }
export interface WordPlace { key: string; title: string; core: boolean; careful: boolean; all: number; checked: number; draft: number }
export interface WordBoard { lang: string; langs: { key: string; title: string; own: string }[]; places: WordPlace[]; rows: WordRow[]; found: number; numbers: { all: number; checked: number; draft: number; missing: number; careful: number }; offered: boolean; people: { name: string; value: number }[]; weeks: { labels: string[]; checked: number[] }; test: boolean; pick: { place: string; state: string; find: string } }
