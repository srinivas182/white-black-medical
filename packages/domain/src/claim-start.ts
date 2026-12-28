import book from '../claim-start.json' with { type: 'json' };
import type { LookRow } from './result-watch.ts';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type StartNeed = keyof typeof book.needs;
export type CheckWhat = keyof typeof book.checks;
export type FirstResult = keyof typeof book.results;
export const startNeeds = book.needs as Record<StartNeed, { title: string; todo: string; who: 'hq' | 'centre'; /** Nobody can begin without it. */ hard: boolean }>;
export const checkWhats = book.checks as Record<CheckWhat, { title: string; number: string | null }>;
export const firstResults = book.results;

/* ---------- HQ ---------- */
export type StartState = 'open' | 'ready' | 'stopped' | 'missing';
export interface StartRow { id: string; name: string; state: StartState; needs: StartNeed[]; numbers: Partial<Record<'sent' | 'refused' | 'known' | 'paid' | 'lost' | 'waits', number>>; agreed: string; words: string; by: string; day: string | null }
export interface ClaimsLivePage {
    counted: string | null; decides: boolean; /** Why the next centre has to wait. */ stops: string | null; looks: LookRow[]; most: { value: number; source: string; by: string }; aim: number; days: number; leastCentres: number;
    numbers: { open: number; ready: number; known: number; paid: number; waits: number; lost: number }; rows: StartRow[]; more: number;
    schemes: { rows: { name: string; of: number; paid: number; waits: number }[]; hidden: number }; weeks: { labels: string[]; paid: number[]; back: number[]; hidden: number };
}
export const startSays: Record<StartState, { area: Area; words: string }> = { open: { area: 'money', words: 'Sends real claims' }, ready: { area: 'day', words: 'Can begin' }, stopped: { area: 'support', words: 'Stopped' }, missing: { area: 'control', words: 'Something is missing' } };
/** Rounded down, so that 89.9 never looks like 90. */
export const outOf100 = (n: number, of: number): number | null => (of === 0 ? null : Math.floor((100 * n) / of));
export const mustHave = (needs: StartNeed[]): StartNeed[] => needs.filter((n) => startNeeds[n].hard);

export function liveHead(p: ClaimsLivePage): { title: string; text: string } {
    if (p.counted === null) return { title: 'Nothing was counted yet', text: 'It counts each night. Tomorrow you see the first numbers.' };
    const bad = p.looks.filter((l) => l.verdict === 'bad');
    if (bad.length) return { title: bad.length === 1 ? `Too high: ${bad[0]!.title}` : `${bad.length} numbers are too high`, text: 'No new centre can begin now. Claims that are on their way go on. Call the centres where most come back.' };
    if (p.numbers.lost) return { title: `${p.numbers.lost} ${p.numbers.lost === 1 ? 'claim has' : 'claims have'} no answer`, text: 'The centre has to call the medical aid. Help it if it takes too long.' };
    if (p.stops) return { title: 'The next centre has to wait', text: p.stops };
    if (p.numbers.ready) return { title: `${p.numbers.ready} ${p.numbers.ready === 1 ? 'centre' : 'centres'} can begin`, text: 'Everything is there. Talk to the centre first, then open it.' };
    return p.numbers.open ? { title: 'Nothing is wrong', text: 'Nothing has to be done now.' } : { title: 'No centre sends real claims', text: 'Below stands what each one still needs.' };
}

/* ---------- Centre ---------- */
export interface CheckRow { id: string; words: string; scheme: string | null; service: string | null; what: CheckWhat; number: number | null; state: 'draft' | 'on'; by: string; day: string; onBy: string | null; mine: boolean; /** Old claims that came back, and it would have warned. */ right: number; /** Paid at once, and it would have warned all the same. */ wrong: number }
export interface BetterPage {
    aim: number; days: number; back: number; few: number; numbers: { known: number; paid: number; waits: number; all: number; bad: number }; weeks: { labels: string[]; paid: number[]; back: number[] };
    kinds: Partial<Record<FirstResult, number>>; reasons: { words: string; scheme: string; many: number; result: FirstResult }[]; checks: CheckRow[]; off: { id: string; words: string; by: string; day: string }[]; schemes: string[]; services: { id: string; name: string }[];
}
/** What it would have done to old claims. With few warnings nobody can say. */
export function checkSays(c: Pick<CheckRow, 'right' | 'wrong'>, few: number): { area: Area; words: string } {
    const n = c.right + c.wrong;
    if (n === 0) return { area: 'control', words: 'It would never have warned' };
    if (n < few) return { area: 'day', words: 'Too few to say' };
    if (c.wrong === c.right) return { area: 'day', words: 'As often wrong as right' };
    return c.wrong > c.right ? { area: 'support', words: 'Mostly for nothing' } : { area: 'money', words: 'Mostly right' };
}
/** "Demo Scheme Blue, Doctor visit: more than 30 days after the visit". Money comes as text. */
export function checkWhen(c: Pick<CheckRow, 'scheme' | 'service' | 'what' | 'number'>, money: (cents: number) => string): string {
    const about = [c.scheme ?? 'Every medical aid', c.service ?? 'every service'].join(', ');
    if (c.what === 'days') return `${about}: more than ${c.number} ${c.number === 1 ? 'day' : 'days'} after the visit`;
    if (c.what === 'amount') return `${about}: more than ${money(c.number ?? 0)}`;
    return `${about}: ${checkWhats[c.what].title.charAt(0).toLowerCase()}${checkWhats[c.what].title.slice(1)}`;
}
export function betterHead(p: BetterPage): { title: string; text: string } {
    const now = outOf100(p.numbers.paid, p.numbers.known);
    if (now === null) return { title: 'No answer of a medical aid yet', text: 'As soon as claims come back, you see here how many were paid at the first try.' };
    const top = p.reasons[0];
    return { title: `${now} of 100 are paid at the first try`, text: now >= p.aim ? `The goal is ${p.aim}. Well done.` : `The goal is ${p.aim}.${top && top.many > 1 ? ` Begin with what comes back most: ${top.words || firstResults[top.result].toLowerCase()}` : ''}` };
}
