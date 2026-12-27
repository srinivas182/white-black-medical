import data from '../code-hints.json' with { type: 'json' };
import type { Code } from './claims';

export const hintRules = data;
export type RefusalKey = 'not_this' | 'too_much' | 'too_open';
export type ChangeKey = 'more_exact' | 'wrong_illness' | 'order' | 'cause' | 'aid_wants' | 'other';
export const refusalWords: Record<RefusalKey, string> = { not_this: 'It is something else', too_much: 'It says more than I know', too_open: 'It is not exact enough' };
export const changeWords: Record<ChangeKey, string> = { more_exact: 'More exact now', wrong_illness: 'It was another illness', order: 'Another one comes first', cause: 'The cause was missing', aid_wants: 'The medical aid wants it so', other: 'Something else' };
/** What to do about it. Shown beside the numbers. */
export const refusalTodo: Record<RefusalKey, string> = { not_this: 'The words mislead. Write an example with the right code.', too_much: 'Good. Never take more than you know.', too_open: 'Write into the note what is missing, for example left or right.' };

export interface HintOption extends Code { /** Words of the code that the note does not say. */ adds: string[]; /** May stand first. */ first: boolean }
export interface HintGroup { because: string[]; /** Several fit the same: the note does not say which one. */ open: boolean; options: HintOption[] }
export interface CodeExample { id: string; words: string; codes: Code[]; why: string; by: string }
export interface Hints { note: boolean; list: boolean; unsure: boolean; groups: HintGroup[]; mine: { codes: Code[]; times: number }[]; examples: CodeExample[]; left: Partial<Record<'use' | 'sex' | 'age' | 'day', number>> }

export interface CodeSum { confirmed: number; helped: number; taken: number; changed: number; asked: number; back: number }
export interface LearningPage {
    all: boolean; numbers: CodeSum; weeks: { labels: string[]; taken: number[]; other: number[]; none: number[] }; hasList: boolean;
    refused: { key: RefusalKey; many: number }[]; changed: { key: ChangeKey; many: number }[]; people: (CodeSum & { id: string; name: string })[] | null; examples: (CodeExample & { at: string })[]; may: { teach: boolean };
}

/** Of 100 with a proposal. Few cases are no number. */
export const share = (part: number, all: number): string => (all < 10 ? `${part} of ${all}` : `${part === all ? 100 : Math.min(99, Math.round((100 * part) / all))}%`);

/** What the doctor has to look at before taking this one. Null: every word of the code stands in the note. */
export function hintSays(o: HintOption): string | null {
    return o.adds.length ? `The code also says: ${o.adds.join(', ')}. Your note does not.` : null;
}
/** Words in which options of one group differ: what the note should say. */
export function whichOne(g: HintGroup): string[] {
    const all = g.options.map((o) => o.adds);
    return [...new Set(all.flat())].filter((w) => !all.every((a) => a.includes(w)));
}
const leftWhy = { use: 'not exact enough', sex: 'for the other sex', age: 'for another age', day: 'not valid on that day' } as const;
/** Lines that fit by their words, but not by what the list says about them. */
export function leftSays(left: Hints['left']): string {
    const parts = (Object.keys(leftWhy) as (keyof typeof leftWhy)[]).filter((k) => k !== 'use' && (left[k] ?? 0) > 0).map((k) => `${left[k]} ${leftWhy[k]}`);
    return parts.length ? `Left out, because your list says so: ${parts.join(', ')}.` : '';
}
