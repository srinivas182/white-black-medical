import { step } from './place';
import data from '../matching.json' with { type: 'json' };
import type { PlanStand } from './patient-money';

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export const matchRules = data;
export interface AskColumns { mark: string; names: string[]; examples: string[][] }
export interface RemitRow { id: string; scheme: string; reference: string; on: string; cents: number; many: number; atBank: boolean; open: number; aside: number }
export interface RestRow { id: string; number: number; day: string; patient: string; open: number; aid: number; total: number; claimId: string | null; why: string }
export interface LetGoRow { id: string; billId: string; number: number; patient: string; cents: number; why: string; state: 'asked' | 'yes' | 'no'; by: string; said: string; on: string; alone: boolean; mayAnswer: boolean }
export interface BankDayRow { day: string; cents: number; seen: number; open: number; state: 'closed' | 'fits' | 'wait' | 'open'; by: string }
export interface NamedSum { name: string; value: number; note: string }
export interface MatchPage {
    remits: RemitRow[]; numbers: { /** Null: nothing came yet. */ rate: number | null; all: number; goal: number; open: number; /** Money that came, and nobody knows for what. */ lost: number; lostLines: number; waiting: number };
    months: { labels: string[]; itself: number[]; person: number[]; open: number[] }; schemes: NamedSum[]; days: NamedSum[]; reportDays: number; rest: RestRow[]; letGo: LetGoRow[]; bankDays: BankDayRow[]; known: string[]; today: string; may: { bank: boolean; yes: boolean };
}
export interface RemitLineRow {
    id: string; n: number; ours: string; member: string; patient: string; day: string | null; words: string; asked: number | null; cents: number; state: 'open' | 'done' | 'aside'; how: '' | 'itself' | 'person'; by: string;
    bill: { id: string; number: number; patient: string; day: string; total: number; open: number } | null; sure: boolean; /** What agrees. */ why: string[]; /** What speaks against it. */ but: string[];
}
export interface RemitPage extends Omit<RemitRow, 'open' | 'aside'> {
    today: string; lines: RemitLineRow[]; bank: { day: string; words: string; cents: number; itself: boolean } | null; ties: { id: string; day: string; cents: number; words: string; sure: boolean }[];
    sum: { done: number; itself: number; person: number; open: number; aside: number; less: number }; notes: { id: number; words: string; by: string; at: string }[];
}
export interface OwingRow { id: string; name: string; phone: string | null; cents: number; bills: number; since: string; plan: boolean }
export interface PlanRow extends PlanStand { id: string; patientId: string; name: string; phone: string | null; cents: number; way: '' | 'app' | 'paper'; made: string; why: string }
export interface PlansPage {
    rows: OwingRow[]; plans: PlanRow[]; numbers: { owe: number; people: number; running: number; broken: number; kept: number; ended: number; promised: number };
    months: { labels: string[]; promised: number[]; paid: number[] }; rules: typeof data.plan; today: string;
}
export interface StatementPage {
    patient: { id: string; name: string; file: number | string }; centre: string; look: { colour: string | null; logo: string | null }; day: string; bank: string | null; address: string | null;
    rows: { id: string; number: number; day: string; total: number; aid: number; paid: number; due: number }[]; total: number; plan: (PlanStand & { cents: number }) | null;
}

/** Where a payment of a medical aid stands. The most important thing first. */
export function remitSays(r: Pick<RemitRow, 'atBank' | 'open' | 'aside'>): { area: Area; words: string } {
    if (!r.atBank) return { area: 'store', words: 'Not seen at the bank yet' };
    if (r.open > 0) return { area: 'day', words: `${r.open} ${r.open === 1 ? 'claim needs' : 'claims need'} you` };
    if (r.aside > 0) return { area: 'control', words: `${r.aside} put aside` };
    return { area: 'money', words: 'Every claim has its bill' };
}
export const daySays: Record<BankDayRow['state'], { area: Area; words: string }> = { closed: { area: 'money', words: 'Closed' }, fits: { area: 'centres', words: 'Fits' }, wait: { area: 'setup', words: 'Bank file not here yet' }, open: { area: 'store', words: 'Does not fit' } };
export const planSays: Record<PlanStand['state'], { area: Area; words: string }> = { offered: { area: 'day', words: 'Waits for a yes' }, agreed: { area: 'centres', words: 'Goes well' }, broken: { area: 'support', words: 'Missed: call' }, kept: { area: 'money', words: 'Paid in full' }, no: { area: 'store', words: 'Patient said no' }, ended: { area: 'control', words: 'Ended' } };

/** The parts of a plan before it is made. The server does the same sum. */
export function planParts(cents: number, times: number, first: string): { due: string; cents: number }[] {
    const one = cents % step() === 0 ? step() : 1;
    const small = Math.floor(cents / one / times);
    const more = cents / one - small * times;
    return Array.from({ length: times }, (_, i) => ({ due: monthsLater(first, i), cents: (small + (i < more ? 1 : 0)) * one }));
}
/** The 31st becomes the last day of a shorter month. */
export function monthsLater(day: string, n: number): string {
    const [y, m, d] = day.split('-').map(Number) as [number, number, number];
    const last = new Date(Date.UTC(y, m + n, 0)).getUTCDate();
    return new Date(Date.UTC(y, m - 1 + n, Math.min(d, last))).toISOString().slice(0, 10);
}
/** What people can choose without parts that are too small. */
export const planTimes = (cents: number): number[] => Array.from({ length: data.plan.mostTimes }, (_, i) => i + 1).filter((n) => n === 1 || Math.floor(cents / n) >= data.plan.leastCents);
