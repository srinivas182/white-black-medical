import data from '../family-says.json' with { type: 'json' };
import { say, t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type SayAbout = keyof typeof data.subjects;
export type Hard = 1 | 2 | 3;
export const saySubjects = data.subjects as Record<SayAbout, string>;
export const sayHard = data.hard as Record<`${Hard}`, string>;
export const sayLetters: number = data.rules.letters;
export const hards: Hard[] = [1, 2, 3];

export interface MySay { id: string; centre: string; about: SayAbout; hard: Hard; words: string; named: boolean; at: string; state: 'new' | 'look' | 'done'; answer: { words: string; at: string } | null }
export interface MySaysPage { places: { link: string; centre: string; who: string; self: boolean }[]; rows: MySay[] }
export interface SayRow { id: string; about: SayAbout; hard: Hard; words: string; /** Null: said without a name. */ name: string | null; /** Staff who wrote it down. */ wrote: string | null; at: string; hours: number; state: 'new' | 'look' | 'hq' | 'done'; lines: { id: number; kind: 'look' | 'hq' | 'answer'; words: string | null; by: string; at: string; help: { id: string; number: string; done: boolean; answered: boolean } | null }[] }
export interface SayBoard { rows: SayRow[]; chart: { labels: string[]; easy: number[]; little: number[]; very: number[] } }

/** For the patient. */
export const mySayState = (s: MySay['state']): string => (s === 'done' ? t`Answered` : s === 'look' ? t`Somebody has read it` : t`Nobody has read it yet`);
export const aboutWords = (a: SayAbout): string => say(saySubjects[a]);
export const hardWords = (h: Hard): string => say(sayHard[`${h}`]);

export const sayLook: Record<SayRow['state'], { area: Area; words: string }> = { new: { area: 'support', words: 'Nobody has read it' }, look: { area: 'day', words: 'Somebody looks at it' }, hq: { area: 'control', words: 'HQ was asked' }, done: { area: 'money', words: 'Answered' } };
export const hardArea: Record<Hard, Area> = { 1: 'money', 2: 'day', 3: 'store' };

/** The hardest first, then who waits longest. What is answered comes last. */
export const sayOrder = (all: SayRow[]): SayRow[] => [...all].sort((a, b) => Number(a.state === 'done') - Number(b.state === 'done') || (a.state === 'done' ? b.at.localeCompare(a.at) : b.hard - a.hard || a.at.localeCompare(b.at)));
export type SayFilter = 'open' | 'hard' | 'done' | 'all';
export const saysShown = (all: SayRow[], f: SayFilter): SayRow[] => all.filter((r) => f === 'all' || (f === 'done' ? r.state === 'done' : r.state !== 'done' && (f === 'open' || r.hard === 3)));
/** What was hard, by subject. What was easy does not count here. */
export const hardSubjects = (all: SayRow[]): { name: string; value: number }[] => (Object.keys(saySubjects) as SayAbout[]).map((a) => ({ name: saySubjects[a], value: all.filter((r) => r.about === a && r.hard > 1).length })).filter((x) => x.value > 0).sort((a, b) => b.value - a.value);
export function sayHead(all: SayRow[]): { title: string; text: string } {
    const n = all.filter((r) => r.state === 'new').length;
    const open = all.filter((r) => r.state !== 'done').length;
    if (n > 0) return { title: n === 1 ? '1 new message from a family' : `${n} new messages from families`, text: 'The hardest one is on top. A short answer is enough.' };
    if (open > 0) return { title: open === 1 ? '1 message waits for an answer' : `${open} messages wait for an answer`, text: 'Somebody has read all of them.' };
    return all.length === 0 ? { title: 'Nobody has said anything yet', text: 'That does not mean that everything was easy. Ask people when they leave.' } : { title: 'Everybody has an answer', text: 'Thank you.' };
}
