import data from '../plain.json' with { type: 'json' };
import type { MyPicture } from './imaging.ts';
import type { ReadyHere, ReadyText } from './test-words.ts';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type HeadKey = keyof typeof data.heads;
export type NextKey = keyof typeof data.nexts;
export type TalkLang = keyof typeof data.langs;
export const plainRules = data.rules;
export const heads = data.heads as Record<HeadKey, { title: string; note: string; area: Area }>;
export const nexts = data.nexts as Record<NextKey, { title: string; dated: boolean }>;
export const talkLangs = data.langs as Record<TalkLang, string>;

export interface PlainValue { key: string; name: string; value: string; unit: string; low: string; high: string; /** What this value is, in the words of the centre. */ about: string; /** The same value before, the oldest first, with this one at the end. */ past: { day: string; value: number }[] }
export interface PlainLine { id: number; mine: boolean; words: string; name: string; at: string; phone: boolean }
export interface PlainRow {
    link: string; id: string; who: string; centre: string; phone: string | null; test: string; day: string; /** Looked at again: no value and no words are shown. */ again: boolean;
    /** Null: shown before the centre had plain words. */ head: HeadKey | null; next: NextKey | null; nextOn: string | null; fresh: boolean; /** A question of the patient waits. */ asked: boolean; /** Answered, and not seen yet. */ answered: boolean;
}
export interface PlainResult extends PlainRow { advice: string; by: string; lang: TalkLang; /** Seconds of the own voice of the doctor. */ voice: number | null; about: string; /** What the test is for. */ why?: string; /** Ready words that a doctor of us signed. Null: words of the centre. */ ready?: ReadyHere | null; values: PlainValue[]; lines: PlainLine[]; clear: boolean; mayAsk: boolean }
export interface MyResults { rows: PlainRow[]; /** What a doctor has shown about X-rays and scans. */ pictures?: MyPicture[]; emergency: { title: string; number: string }[]; answerHours: number }
export interface MyResultPage { result: PlainResult; emergency: { title: string; number: string }[]; answerHours: number }

/** For the page of one result, on the side of the doctor. */
export interface PlainPhrase { id: string; title: string; words: string }
export interface PlainSide {
    /** Is there an account that sees it? */ sees: boolean; about: string; valueWords: Record<string, string>; phrases: PlainPhrase[]; may: boolean;
    /** Why "as it should be" cannot be chosen. */ odd: boolean;
    letter: { id: string; head: HeadKey; next: NextKey; nextOn: string | null; lang: TalkLang; voice: number | null; opened: string | null; clear: string | null; asked: boolean; called: string | null } | null; lines: PlainLine[];
}
export interface LetterRow { id: string; patient: string; patientId: string; test: string; by: string; mine: boolean; shown: string; head: HeadKey; /** Hours since the question, or since it was shown. */ hours: number; late: boolean; words: string; phone: string | null }
export interface UntoldRow { id: string; patient: string; test: string; by: string; mine: boolean; days: number; odd: boolean; phone: string | null }
export interface LettersPage {
    questions: LetterRow[]; unopened: LetterRow[]; /** Out for days, and nobody has told the patient. */ untold: UntoldRow[]; answerHours: number; tellDays: number;
    numbers: { untold: number; questions: number; unopened: number; /** Of 30 days, in whole percent. */ opened: number | null; /** Middle one, in hours. */ answer: number | null };
    weeks: { labels: string[]; shown: number[]; opened: number[] }; heads: { name: string; value: number }[]; missing: number;
}
export interface WordsTest { id: string; name: string; lab: string; parts: { key: string; name: string }[]; about: string; values: Record<string, string>; state: 'none' | 'wait' | 'good'; /** Says which words were read. */ mark: string; by: string; checked: string; /** Ready words that a doctor of the centre chose. */ textKey: string; partKeys: Record<string, string>; /** The same name. Only a proposal. */ suggest: { test: string; parts: Record<string, string> } }
export interface WordsPage { tests: WordsTest[]; phrases: PlainPhrase[]; may: { check: boolean }; /** Null: the centre does not have them. */ ready: ReadyText[] | null }

const num = (s: string): number | null => { const n = Number.parseFloat(s.replace(/^[<>]\s*/, '').replace(',', '.')); return s.trim() !== '' && Number.isFinite(n) ? n : null; };
export type Side = 'in' | 'low' | 'high';
export interface Place { /** Percent from the left. */ at: number; from: number; to: number; side: Side; /** Further away than the line is long. */ beyond: boolean }

/** Where a value stands on a line, next to the usual range. The range always fills the middle, so nobody has to know numbers. */
export function placeOn(value: string, low: string, high: string): Place | null {
    const [v, l, h] = [num(value), num(low), num(high)];
    if (v === null || (l === null && h === null)) return null;
    // With one border only, that border stands at a third or at two thirds.
    const [start, end] = l !== null && h !== null ? [l - (h - l), h + (h - l)] : l !== null ? [l - Math.abs(l || 1) / 2, l + Math.abs(l || 1)] : [h! - Math.abs(h! || 1), h! + Math.abs(h! || 1) / 2];
    if (end <= start) return null;
    const pos = (n: number) => ((n - start) / (end - start)) * 100;
    const at = pos(v);
    return { at: Math.min(97, Math.max(3, at)), from: l === null ? 0 : pos(l), to: h === null ? 100 : pos(h), side: l !== null && v < l ? 'low' : h !== null && v > h ? 'high' : 'in', beyond: at < 0 || at > 100 };
}
export const sideWords: Record<Side, string> = { in: 'Inside the usual range', low: 'Below the usual range', high: 'Above the usual range' };

export interface VoiceHere { name: string; lang: string; /** False: the words would go to a server of somebody else. */ local: boolean }
/** A voice for these words that lives in the device itself. None: better no voice than the wrong one, or than sending health words away. */
export function pickVoice<T extends VoiceHere>(voices: T[], lang: string): T | null {
    const mine = voices.filter((v) => v.local && v.lang.toLowerCase().replace('_', '-').split('-')[0] === lang);
    return mine.find((v) => /[-_]za$/i.test(v.lang)) ?? mine[0] ?? null;
}
/** Voices end a long text by themselves, so it goes in sentences. */
export const sentences = (text: string): string[] => text.match(/[^.!?\n]+[.!?]*/g)?.map((s) => s.trim()).filter(Boolean) ?? [];
/** 75 is "1:15". */
export const clock = (seconds: number): string => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

/** What needs the patient first: new ones, answers, then the newest. */
export const sortMine = (rows: PlainRow[]): PlainRow[] => { const rank = (r: PlainRow) => (r.fresh || r.answered ? 0 : r.next && nexts[r.next].dated ? 1 : 2); return [...rows].sort((a, b) => rank(a) - rank(b) || b.day.localeCompare(a.day)); };
