import data from '../going-home.json' with { type: 'json' };
import type { MyAfter } from './after-home';
import { sheetLanguages } from './before-operation';
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type HomeKind = keyof typeof data.kinds;
export type HomeTopic = keyof typeof data.topics;
export const homeKinds = data.kinds as Record<HomeKind, string>;
export const homeTopics = data.topics as Record<HomeTopic, { title: string; ask: string }>;
export const homeLetters: number = data.rules.letters;
export const homeMostLines: number = data.rules.mostLines;
export { sheetLanguages as homeLanguages };

export interface HomeLine { key: string; kind: HomeKind; words: string; /** Only for what comes next. */ day?: string; time?: string | null; /** Only for whom to call. */ phone?: string }
/** By the key of a line, and "title.kind" for the heading. */
export type HomeText = Record<string, string>;
export interface HomeWords { id: string; lang: string; title: string; body: HomeText; by: string; byId: string; checked: { by: string; at: string } | null }
export interface HomeSheet { id: string; name: string; lines: HomeLine[]; by: string; byId: string; at: string; replaces: boolean; signed: { by: string; at: string } | null; words: HomeWords[] }
export interface HomeSheets { me: string; can: { write: boolean; sign: boolean; compare: boolean }; sheets: HomeSheet[] }

/** What was said back about one topic. right: null while nobody of the hospital has listened. */
export interface HomeSaid { words: string; by: string; at: string; right: boolean | null; heard: string | null }
export interface HomeAsk { id: number; words: string; by: string; at: string; reply: { words: string | null; by: string; at: string } | null }
export interface HomeState { signed: boolean; right: number; again: number; waits: number; asks: number; given: boolean; read: string | null; medicines: boolean }
export interface HomeRow extends HomeState { id: string; name: string; number: number; place: string; inside: boolean; /** Somebody who treats has said "may go". */ may: boolean; likely: string | null; gone: string | null; draft: boolean; paper: boolean; inApp: boolean }
export interface HomeBoard { rows: HomeRow[]; today: string; sheets: number; chart: { labels: string[]; back: number[]; paper: number[]; without: number[] }; mayWrite: boolean }
export interface HomeMedicines { at: string; by: string; old: boolean; lines: { state: string; name: string; how: string; for: string }[] }
export interface HomePaper { id: string; sheet: string | null; lines: HomeLine[]; asksUntil: string | null; by: string; byId: string; at: string; signed: { by: string; at: string } | null; words: HomeWords[]; /** Lines that no checked sheet covers, for each language. */ missing: Record<string, string[]>; langs: { key: string; title: string }[]; texts: Record<string, HomeText> }
export interface HomeFile {
    stay: string; patient: { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null }; place: string; inside: boolean; may: boolean; gone: string | null; inApp: boolean; me: string; today: string; can: { write: boolean; sign: boolean; compare: boolean };
    sheets: { id: string; name: string; lines: HomeLine[] }[]; paper: HomePaper | null; draft: HomePaper | null; medicines: HomeMedicines | null; state: HomeState; said: Partial<Record<HomeTopic, HomeSaid>>; asks: HomeAsk[]; steps: { id: number; kind: string; topic: HomeTopic | null; words: string; right: boolean | null; lang: string | null; by: string; at: string; old: boolean }[];
}
export interface MyHomeRow { id: string; link: string; who: string; self: boolean; centre: string; inside: boolean; /** The day this person went home. */ gone: string | null; signed: { by: string; at: string }; lines: HomeLine[]; langs: { key: string; title: string }[]; texts: Record<string, HomeText>; medicines: HomeMedicines | null; emergency: { title: string; number: string }[]; read: string | null; said: Partial<Record<HomeTopic, HomeSaid>>; mayAsk: boolean; asksUntil: string | null; asks: HomeAsk[]; /** Some days after going home. Missing or null: the hospital does not use it. */ after?: MyAfter | null }
export interface MyHomePage { rows: MyHomeRow[] }

export const topicKeys = Object.keys(data.topics) as HomeTopic[];

/** Sentences that are long for somebody who reads slowly. Only a hint: nothing is held back. */
export const longSentences = (words: string): { words: string; count: number }[] => words.split(/(?<=[.!?])\s+|\n+/).map((s) => ({ words: s.trim(), count: s.trim().split(/\s+/).filter(Boolean).length })).filter((s) => s.count > data.rules.longSentence);

/** What is still open before somebody goes. The first one is the next step. Nothing here keeps a person in hospital. */
export function homeLook(r: Pick<HomeRow, 'signed' | 'draft' | 'right' | 'again' | 'waits' | 'asks' | 'given' | 'read'>): { area: Area; words: string } {
    if (r.asks > 0) return { area: 'store', words: r.asks === 1 ? 'A question waits' : `${r.asks} questions wait` };
    if (!r.signed) return r.draft ? { area: 'day', words: 'A doctor has to sign' } : { area: 'day', words: 'Nothing is written' };
    if (r.again > 0) return { area: 'store', words: 'Explain it once more' };
    if (r.waits > 0) return { area: 'support', words: 'Said back, listen to it' };
    if (r.right < topicKeys.length) return { area: 'centres', words: `${r.right} of ${topicKeys.length} said back` };
    return r.given || r.read !== null ? { area: 'money', words: 'Ready' } : { area: 'centres', words: 'Give the paper' };
}

const rank = (r: HomeRow) => (r.asks > 0 ? 0 : r.may && homeLook(r).words !== 'Ready' ? 1 : r.gone && !r.signed ? 2 : r.inside ? 3 : 4);
export const homeOrder = (rows: HomeRow[]): HomeRow[] => [...rows].sort((a, b) => rank(a) - rank(b) || (a.likely ?? '9').localeCompare(b.likely ?? '9') || a.name.localeCompare(b.name));

export function homeHead(rows: HomeRow[]): { state: 'good' | 'look' | 'bad'; title: string; text: string } {
    const asks = rows.filter((r) => r.asks > 0).length;
    const open = rows.filter((r) => r.inside && r.may && homeLook(r).words !== 'Ready').length;
    const without = rows.filter((r) => r.gone && !r.signed).length;
    if (asks > 0) return { state: 'bad', title: asks === 1 ? 'One person has a question' : `${asks} people have a question`, text: 'Call them or answer now. Is it urgent? Then call.' };
    if (open > 0) return { state: 'look', title: open === 1 ? 'One person may go and is not ready' : `${open} people may go and are not ready`, text: 'Write it, let a doctor sign, and hear it back. Nobody has to stay because of a paper.' };
    if (without > 0) return { state: 'look', title: without === 1 ? 'One person went home without a paper' : `${without} people went home without a paper`, text: 'Call and explain it. The paper can still be written.' };
    return { state: 'good', title: rows.length === 0 ? 'Nobody goes home soon' : 'All is ready', text: 'Whoever may go, or goes most likely by tomorrow, stands here.' };
}

/** Three things that somebody says in own words. For the patient. */
export function myTopics(): Record<HomeTopic, { title: string; ask: string }> {
    return {
        home: { title: t`What to do at home`, ask: t`What will you do at home?` },
        medicines: { title: t`Your medicines`, ask: t`Which medicines do you take, how and when?` },
        signs: { title: t`The warning signs`, ask: t`Which signs mean that you need help, and whom do you call?` },
    };
}

/** The whole page in one text, for reading aloud. The signs come first. */
export function homeAloud(lines: HomeLine[], text: HomeText): string {
    return (['now', 'call', 'home', 'next', 'contact', 'why', 'done'] as HomeKind[]).flatMap((k) => { const of = lines.filter((l) => l.kind === k); return of.length === 0 ? [] : [`${text[`title.${k}`]}.`, ...of.map((l) => { const w = (text[l.key] ?? '').trim(); return /[.!?]$/.test(w) ? w : `${w}.`; })]; }).join(' ');
}

/** For a call: only numbers and a plus. */
export const dial = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;
