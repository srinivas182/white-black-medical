import type { SpecialPatient } from './specialists';
import { t } from './words';
import data from '../wards.json' with { type: 'json' };

export type StayUnit = 'night' | 'day' | 'minute' | 'once';
export const stayUnits = data.units as Record<StayUnit, string>;
export type ListState = 'draft' | 'waiting' | 'now' | 'later' | 'old';
export interface PriceCan { write: boolean; agree: boolean; count: boolean; beds: boolean }
export interface DepositRule { who: 'own' | 'aid'; way: 'none' | 'part' | 'fixed'; percent: number | null; cents: number | null }
export interface LearnedRow { plan: string; name: string; day: string; told: number; billed: number }
export interface StayPriceBoard {
    lists: { id: string; name: string; own: boolean; from: string; many: number; state: ListState }[]; items: { id: string; name: string; unit: StayUnit; ward: string | null }[]; wards: { id: string; name: string }[];
    /** Who comes in the next 30 days without a list. */ missing: { name: string; many: number }[]; rules: DepositRule[]; learned: { rows: LearnedRow[]; waits: number }; can: PriceCan; today: string;
}
export interface PriceSheet {
    id: string; name: string; state: 'draft' | 'waiting' | 'agreed' | 'dropped'; from: string; back: string | null; madeBy: string; agreedBy: string | null; agreedAt: string | null; rows: { id: string; name: string; unit: StayUnit; cents: number | null; before: number | null }[]; can: PriceCan; mayAgree: boolean; today: string;
}
export interface EstimateLine { name: string; unit: StayUnit; count: number; cents: number }
export interface EstimatePage {
    id: string; patient: SpecialPatient; state: 'planned' | 'here' | 'off'; day: string; nights: number | null; ward: { id: string; name: string } | null; aid: { scheme: string; plan: string; said: 'asked' | 'yes' | 'part' | 'no' | null; days: number | null; words: string | null } | null;
    /** The list for this person. Null: there is none. */ fits: string | null; lists: { id: string; name: string; from: string; prices: Record<string, number> }[]; items: { id: string; name: string; unit: StayUnit; ward: string | null }[];
    last: { lines: EstimateLine[]; by: string; at: string } | null; told: { total: number; least: number; most: number; words: string | null } | null; bills: { id: string; number: number; day: string; total: number; on: boolean }[]; can: PriceCan;
}

export const listStates: Record<ListState, { area: 'day' | 'support' | 'money' | 'centres' | 'control'; words: string }> = {
    draft: { area: 'day', words: 'Being written' }, waiting: { area: 'support', words: 'Waits for a yes' }, now: { area: 'money', words: 'Counts now' }, later: { area: 'centres', words: 'Counts later' }, old: { area: 'control', words: 'Old' },
};
/** The program proposes only what follows from the plan: nights, and days as one more. Everything else a person knows. */
export function firstCounts(p: Pick<EstimatePage, 'items' | 'nights' | 'ward'>): Record<string, string> {
    return Object.fromEntries(p.items.filter((i) => i.ward !== null && i.ward === p.ward?.id && p.nights !== null).flatMap((i) => (i.unit === 'night' && p.nights! > 0 ? [[i.id, String(p.nights)]] : i.unit === 'day' ? [[i.id, String(p.nights! + 1)]] : [])));
}
/** Null: a price is missing, so there is no sum. */
export function estimateSum(counts: Record<string, string>, prices: Record<string, number>): { total: number | null; missing: string[]; none: boolean } {
    const on = Object.entries(counts).filter(([, n]) => Number(n) > 0);
    const missing = on.filter(([id]) => prices[id] === undefined).map(([id]) => id);
    return { total: missing.length ? null : on.reduce((sum, [id, n]) => sum + Number(n) * prices[id]!, 0), missing, none: on.length === 0 };
}
export const wentUp = (now: number | null, before: number | null): string => (now === null || before === null || before === 0 ? '' : now === before ? 'Same' : `${now > before ? '+' : '−'}${(Math.abs(now - before) * 100 / before).toFixed(1).replace('.0', '')}%`);
/** How close the estimates were. */
export function learnedWords(rows: LearnedRow[]): { higher: number; all: number; average: number | null } {
    const told = rows.reduce((n, r) => n + r.told, 0);
    return { higher: rows.filter((r) => r.billed > r.told).length, all: rows.length, average: told === 0 ? null : Math.round(rows.reduce((n, r) => n + r.billed - r.told, 0) * 1000 / told) / 10 };
}
/** For the patient: "2 nights". */
export const unitWords = (unit: StayUnit, n: number): string => (unit === 'night' ? (n === 1 ? t`1 night` : t`${n} nights`) : unit === 'day' ? (n === 1 ? t`1 day` : t`${n} days`) : unit === 'minute' ? t`${n} minutes` : t`${n} times`);
