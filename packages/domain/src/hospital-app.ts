import book from '../hospital-app.json' with { type: 'json' };
import { t } from './words';

type Area = 'centres' | 'control' | 'support' | 'money' | 'store';
export type HospitalPart = 'stay' | 'operation' | 'family' | 'day' | 'medicines' | 'costs' | 'home' | 'says' | 'money';
export type HospitalTime = 'before' | 'inside' | 'after';
/** One thing of the way. open: how much waits for the patient. */
export interface PartLine { key: HospitalPart; when: HospitalTime; open: number }
export interface MyAsk { id: string; when: HospitalTime | 'said'; who: string | null; centre: string; words: string; at: string; answer: { words: string | null; by: string | null; at: string } | null }
export interface MyHospitalPage { on: boolean; now: HospitalTime | null; next: { who: string | null; centre: string; day: string; time: string | null } | null; here: { who: string | null; centre: string } | null; parts: PartLine[]; asks: MyAsk[]; emergency: { title: string; number: string }[] }

export const hospitalTimes: HospitalTime[] = ['before', 'inside', 'after'];
export const timeWords = (w: HospitalTime): string => ({ before: t`Before the hospital`, inside: t`In the hospital`, after: t`After the hospital` })[w];
/** Where each part is opened: the same page in the app and on the website. */
export const partLinks: Record<HospitalPart, { app: string; web: string; area: Area }> = {
    stay: { app: '/stay', web: '/me/stay', area: 'centres' }, operation: { app: '/operation', web: '/me/stay/operation', area: 'control' }, family: { app: '/family-news', web: '/me/stay/family', area: 'support' },
    day: { app: '/hospital-day', web: '/me/stay/day', area: 'centres' }, medicines: { app: '/stay-medicines', web: '/me/stay/medicines', area: 'money' }, costs: { app: '/stay', web: '/me/stay', area: 'money' },
    home: { app: '/going-home', web: '/me/stay/home', area: 'store' }, says: { app: '/says', web: '/me/says', area: 'support' }, money: { app: '/money', web: '/me/money', area: 'store' },
};
/** What the button says, and one short line under it. */
export function partWords(p: PartLine): { title: string; text: string } {
    const n = p.open;
    switch (p.key) {
        case 'stay': return { title: t`Prepare at home`, text: n > 0 ? t`Your form, the papers and your bag` : t`Everything is ready` };
        case 'operation': return { title: t`Before the operation`, text: n > 0 ? t`Read, answer, and see until when to eat` : t`You are ready. See until when to eat` };
        case 'family': return { title: t`Who may be told`, text: n > 0 ? t`Nobody is chosen yet` : t`Your family gets news from the hospital` };
        case 'day': return { title: t`My day in hospital`, text: n === 0 ? t`What comes next, your meals and your questions` : n === 1 ? t`One wish is on its way.` : t`${n} wishes are on their way.` };
        case 'medicines': return { title: t`My medicines from the hospital`, text: t`What you take, how, and what it is for` };
        case 'costs': return { title: t`What it costs until now`, text: t`Only an overview. No bill yet` };
        case 'home': return { title: t`My page for home`, text: n > 0 ? t`Something is new. Please read it` : t`What to do, warning signs, and whom to call` };
        case 'says': return { title: t`Tell us how it was`, text: n > 0 ? t`There is an answer for you` : t`Good or bad, in your own words` };
        case 'money': return { title: t`My bills`, text: n === 0 ? t`Nothing waits` : n === 1 ? t`One bill waits for you` : t`${n} bills wait for you` };
    }
}
/** What waits, without a bill: a bill never stands in front of care. */
const first = (parts: PartLine[]): PartLine | null => parts.find((p) => p.open > 0 && !['money', 'day', 'family'].includes(p.key)) ?? null;
/** The one thing to do now. In hospital that is always the day. */
export function nextPart(p: Pick<MyHospitalPage, 'parts' | 'now'>): PartLine | null {
    const day = p.now === 'inside' ? p.parts.find((x) => x.key === 'day') : undefined;
    const here = p.parts.filter((x) => x.when === p.now);
    return day ?? first(here) ?? first(p.parts) ?? here[0] ?? p.parts[0] ?? null;
}
export function hospitalHead(p: Pick<MyHospitalPage, 'parts' | 'now' | 'next' | 'here'>, spoken: (day: string) => string): { title: string; text: string } {
    // To tell nobody is a choice too, so it does not count as open.
    const waits = p.parts.filter((x) => x.open > 0 && x.key !== 'day' && x.key !== 'family').length;
    if (p.now === 'inside') return { title: p.here?.who ? t`${p.here.who} is in hospital` : t`You are in hospital`, text: t`If you feel worse, press the bell at your bed or call out.` };
    if (p.now === 'before' && p.next) return { title: `${spoken(p.next.day)}${p.next.time ? `, ${p.next.time}` : ''}`, text: waits === 0 ? t`Everything is ready.` : waits === 1 ? t`One thing is still open.` : t`${waits} things are still open.` };
    if (p.now === 'after') return { title: t`At home again`, text: waits === 0 ? t`Nothing waits for you.` : waits === 1 ? t`One thing is still open.` : t`${waits} things are still open.` };
    return { title: t`Nothing is planned`, text: t`When a hospital plans something with you, it stands here.` };
}
/** On the first page there is one button for all of it. */
export function hospitalButton(p: { now: HospitalTime | null; open: number; answers: number }): string {
    // In hospital the page of the day holds the answers too.
    if (p.now === 'inside') return t`My hospital: my day`;
    if (p.answers > 0) return t`My hospital: there is an answer`;
    return p.open === 0 ? t`My hospital` : p.open === 1 ? t`My hospital: one thing is open` : t`My hospital: ${p.open} things are open`;
}
export const askState = (a: Pick<MyAsk, 'answer'>): string => (a.answer ? t`Answered` : t`Waits for an answer`);
/** New answers first, then what still waits, the newest on top. */
export const askOrder = <T extends Pick<MyAsk, 'answer' | 'at'>>(asks: T[]): T[] => [...asks].sort((a, b) => (b.answer?.at ?? b.at).localeCompare(a.answer?.at ?? a.at));

// For the hospital and for HQ: plain English, never shown to a patient.
export type StepKey = keyof typeof book.steps;
export type AskKey = keyof typeof book.asks;
/** centres: how many made it. done: did it, or was answered. */
export interface AppCount { key: string; of: number; done: number; waits: number[]; hidden: boolean }
export interface AppChange { id: string; key: string; words: string; by: string; day: string; before: number | null; since: number | null }
export interface AppBoard { counted: string | null; stale: boolean; weeks: string[]; steps: AppCount[]; asks: AppCount[]; line: { of: number[]; done: number[]; asked: number[] }; changes: AppChange[]; hidden: number; least: { centres: number; cases: number } | null; may: { change: boolean } }

export const appSteps = book.steps;
export const appAsks = book.asks;
export const appPart = (key: string): string => key in appSteps ? appSteps[key as StepKey].title : appAsks[key as AskKey]?.title ?? key;
export const waitNames = ['Within 4 hours', 'Within a day', 'Within 3 days', 'Longer, or still waiting'];
/** Of 100. Null: too few to say anything. */
export const did = (c: Pick<AppCount, 'of' | 'done' | 'hidden'>): number | null => (c.hidden || c.of === 0 ? null : Math.floor((c.done / c.of) * 100));
/** Where most people stop. With the same share the one with more people. */
export const stops = (steps: AppCount[]): AppCount[] => steps.filter((s) => did(s) !== null && s.done < s.of).sort((a, b) => did(a)! - did(b)! || b.of - a.of);
export const asked = (asks: AppCount[]): AppCount[] => asks.filter((a) => !a.hidden && a.of > 0).sort((a, b) => b.of - a.of);
export function appHead(b: Pick<AppBoard, 'steps' | 'asks'>): { title: string; text: string } {
    const worst = stops(b.steps)[0];
    const most = asked(b.asks)[0];
    if (!worst && !most) return { title: 'Too few patients to say anything', text: 'As soon as more patients use the app, you see here where they stop and what they ask.' };
    return {
        title: worst ? `Most stop at: ${lower(appPart(worst.key))}` : 'Nobody stops anywhere',
        text: [worst && `${worst.of - worst.done} of ${worst.of} did not do it.`, most && `Asked most: ${lower(appPart(most.key))}, ${most.of} times.`].filter(Boolean).join(' '),
    };
}
const lower = (s: string): string => (s.startsWith('I ') ? `“${s}”` : s.charAt(0).toLowerCase() + s.slice(1));
/** Honest words about a change: later is not the same as because. */
export function changeWords(c: Pick<AppChange, 'before' | 'since'>): string {
    if (c.before === null || c.since === null) return 'Too early, or too few patients, to compare.';
    if (c.before === c.since) return `The same as before: ${c.since} of 100.`;
    return `${c.before} of 100 before, ${c.since} of 100 since. This alone does not prove that the change did it.`;
}
