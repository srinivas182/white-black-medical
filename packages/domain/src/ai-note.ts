import rules from '../ai-note.json';
import type { NoteBody, NotePart } from './note';

export type HelpWay = keyof typeof rules.ways;
export type DraftFlag = keyof typeof rules.flags;
export const { ways: helpWays, points: helpPoints, flags: draftFlags, left: leftWords, mostMinutes, mostLetters, lightPercent } = rules;

export interface DraftLine { part: NotePart; text: string; /** The sentences it stands on. */ from: number[]; flags: DraftFlag[] }
export interface Draft { said: { who: 'care' | 'patient' | 'other'; text: string }[]; lines: DraftLine[]; /** Said, but not in the lines. */ left: { at: number; why: keyof typeof rules.left }[] }
export interface Help { id: string; state: 'waits' | 'ready' | 'failed' | 'used' | 'thrown'; way: HelpWay; problem: string | null; /** The test service: nothing in it is real. */ practice: boolean; draft: Draft | null }
export interface HelpOffer { /** A service is connected and works. */ ready: boolean; practice: boolean; mine: Help | null }
export interface NoteTemplate { key: string; title: string; prompts: Partial<Record<NotePart, string[]>> }
/** The second signature, by a doctor. */
export interface NoteCheck { state: 'waits' | 'agreed' | 'change'; doctor: string; question: string | null; answer: string | null; urgent: boolean; at: string | null; mayAnswer: boolean }
/** On the first page: a note to sign, or one that a doctor sent back. */
export interface WaitingCheck { patient: string; name: string; kind: 'sign' | 'change'; who: string; words: string | null; urgent: boolean; mine: boolean; at: string }
export interface HelpNumbers {
    all: boolean; ready: boolean; practice: boolean; numbers: { signed: number; /** Of 10 notes, how many were changed only lightly. */ light: number | null; enough: boolean; goal: number; changed: number | null; took: number | null; flagged: number | null };
    weeks: { labels: string[]; light: number[]; more: number[] }; ends: { name: string; value: number }[]; ways: { name: string; value: number }[];
}

export const whoSaid = { care: 'You', patient: 'Patient', other: 'Somebody' } as const;
/** Lines with a question mark are not ticked: a person has to do that. */
export const firstChoice = (d: Draft): number[] => d.lines.flatMap((l, i) => (l.flags.length ? [] : [i]));
/** What to show below a line: what it stands on, and what was said right after when somebody changed their mind. */
export function sourceLines(d: Draft, l: DraftLine): number[] {
    if (!l.flags.includes('changed')) return l.from;
    const last = Math.max(...l.from);
    return [...l.from, last + 1, last + 2].filter((n) => n < d.said.length);
}
/** Adds what was taken below what stands there already. Nothing typed is ever replaced. */
export function putInto(body: NoteBody, taken: NoteBody): NoteBody {
    const out = { ...body };
    for (const [k, words] of Object.entries(taken) as [NotePart, string][]) out[k] = [out[k]?.trim(), words].filter(Boolean).join('\n');
    return out;
}
/** "Since when: " on a line of its own. */
export const addPrompt = (text: string, prompt: string): string => `${text.trimEnd()}${text.trim() ? '\n' : ''}${prompt}: `;
/** 1:05 */
export const clock = (seconds: number): string => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
