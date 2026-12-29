import type { SpecialPatient } from './specialists';
import type { EstimateLine, StayUnit } from './stay-prices';
import { t } from './words';
import data from '../wards.json' with { type: 'json' };

export type AskWay = keyof typeof data.askWays;
export const askWays = data.askWays;
export type GivenState = 'over' | 'today' | 'tomorrow' | 'ok' | 'open' | 'none' | 'no' | 'own';
type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export interface Given { state: GivenState; /** The last day that is given. */ until: string | null; /** Days after today. Below 0: over. */ left: number | null; /** All days from the first one on. */ all: number | null; number?: string | null; place?: string | null }
export interface CaseRow {
    id: string; name: string; number: number; place: string | null; day: number | null; aid: string | null; given: Given; asked: { at: string; until: string; days: number } | null;
    /** After a no: what somebody has to do. */ next: { words: string; day: string | null; due: boolean } | null; /** Day of the last count of the costs. */ told: string | null; ready: boolean; likely: string | null;
}
export interface CaseCan { ask: boolean; count: boolean; setup: boolean }
export interface CaseBoard { rows: CaseRow[]; elsewhere: number; today: string; /** The hospital writes prices of a stay. */ costs: boolean; can: CaseCan; chart: { labels: string[]; ends: number[] } }
export interface CaseSaid { id: number; state: 'asked' | 'yes' | 'part' | 'no'; until: string | null; days: number | null; number: string | null; who: string | null; words: string | null; place: string | null; by: string; at: string }
export interface CaseAskRow { id: string; kind: 'more' | 'again'; way: AskWay; until: string; who: string | null; number: string | null; words: string; by: string; at: string; off: string | null; answer: (CaseSaid & { next: string | null; nextDay: string | null }) | null }
export interface CaseTaskRow { id: string; words: string; doctor: string; due: string | null; done: string | null; answer: string | null; by: string; at: string }
export interface CaseFact { key: string; label: string; text: string; /** About health. */ care: boolean }
export interface CaseTold { id: string; day: string; /** Goes home most likely. */ end: string | null; now: number; /** Null: nobody can say when it ends. */ whole: number | null; least: number; most: number; words: string | null; nowLines: EstimateLine[]; endLines: EstimateLine[] | null; /** Deposit that is here. */ paid: number }
export interface CaseMake { fits: string | null; lists: { id: string; name: string; from: string; prices: Record<string, number> }[]; items: { id: string; name: string; unit: StayUnit; ward: string | null }[]; ward: string | null; nights: Record<string, number>; days: Record<string, number>; known: Record<string, number>; /** Taken out of the cupboards of the wards. Null: not written down here. */ used: Record<string, number> | null }
export interface CaseFile {
    id: string; number: number; open: boolean; patient: SpecialPatient; place: string | null; since: string | null; day: number | null; likely: string | null; today: string; aid: { scheme: string; plan: string; member: string; dependant: string } | null; given: Given;
    asks: CaseAskRow[]; before: CaseSaid[]; tasks: CaseTaskRow[]; /** Null: Follow-up is off. */ doctors: { id: string; name: string }[] | null; facts: CaseFact[]; papers: { id: string; by: string; at: string; many: number }[];
    costs: { told: (CaseTold & { by: string; at: string }) | null; older: { id: string; day: string; now: number; whole: number | null; least: number; most: number }[]; make: CaseMake | null } | null; talks: { id: string; who: string; words: string; by: string; at: string }[]; can: CaseCan;
}
/** For the patient, while the stay goes on. */
export interface MyCosts { id: string; who: string; centre: string; since: string; aid: { state: GivenState; until: string | null } | null; cost: CaseTold | null }

export function givenLook(g: Given): { area: Area; words: string } {
    switch (g.state) {
        case 'over': return { area: 'store', words: g.left === -1 ? 'Over since yesterday' : `Over for ${-(g.left ?? 0)} days` };
        case 'today': return { area: 'store', words: 'Last day is today' };
        case 'tomorrow': return { area: 'day', words: 'Last day is tomorrow' };
        case 'ok': return { area: 'money', words: `${g.left} more days` };
        case 'open': return { area: 'centres', words: 'Yes, without a last day' };
        case 'none': return { area: 'day', words: 'No yes yet' };
        case 'no': return { area: 'support', words: 'Medical aid said no' };
        case 'own': return { area: 'control', words: 'Pays without a medical aid' };
    }
}

/** What a case manager does first. Whoever has an open question waits for others. */
export const needsAsking = (r: Pick<CaseRow, 'given' | 'asked' | 'next'>): boolean => r.asked === null && (['over', 'today', 'tomorrow', 'none'].includes(r.given.state) || r.next?.due === true);

export function caseHead(rows: CaseRow[]): { title: string; text: string } {
    const now = rows.filter((r) => r.asked === null && (r.given.state === 'over' || r.given.state === 'today')).length;
    const open = rows.filter((r) => r.asked !== null).length;
    const text = open === 0 ? 'No question waits for an answer.' : `${open} ${open === 1 ? 'question waits' : 'questions wait'} for an answer.`;
    if (rows.length === 0) return { title: 'Nobody is here now', text: 'Whoever gets a bed stands here at once.' };
    return { title: now === 0 ? 'No days run out today' : now === 1 ? 'One person needs more days today' : `${now} people need more days today`, text };
}

/** Nights and days come from the beds. Single things come from the cupboards of the wards. All others come from the last count, or from the estimate before the stay. */
export function firstNow(m: CaseMake): Record<string, string> {
    return Object.fromEntries(m.items.flatMap((i) => {
        const n = i.unit === 'night' ? m.nights[i.ward ?? ''] : i.unit === 'day' ? m.days[i.ward ?? ''] : (i.unit === 'once' ? m.used?.[i.id] : undefined) ?? m.known[i.name];
        return n ? [[i.id, String(n)]] : [];
    }));
}
/** Until the end: the same, and the nights that still come in the ward where this person lies now. */
export function untilEnd(m: CaseMake, now: Record<string, string>, today: string, end: string): Record<string, string> {
    const more = Math.max(0, Math.round((Date.parse(end) - Date.parse(today)) / 86_400_000));
    const add = m.items.filter((i) => i.ward !== null && i.ward === m.ward && (i.unit === 'night' || i.unit === 'day'));
    return { ...now, ...Object.fromEntries(add.map((i) => [i.id, String(Number(now[i.id] ?? 0) + more)]).filter(([, n]) => n !== '0')) };
}

/** For the patient, in plain words. No rule of a medical aid stands here. */
export function myAidWords(a: { state: GivenState; until: string | null }, day: (iso: string) => string): string {
    if (a.state === 'none') return t`We do not have an answer of your medical aid yet. We are asking.`;
    if (a.state === 'no') return t`Your medical aid said no. Please talk with the hospital. You stay as long as your doctors say.`;
    if (a.until === null) return t`Your medical aid said yes.`;
    return a.state === 'over' ? t`Your medical aid said yes until ${day(a.until)}. The hospital asks for more days. You stay as long as your doctors say.` : t`Your medical aid said yes until ${day(a.until)}.`;
}
