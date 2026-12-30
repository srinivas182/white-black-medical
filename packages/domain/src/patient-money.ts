import type { PayHere } from './local-money';
import data from '../patient-money.json' with { type: 'json' };
import type { MyProof } from './proof';
import type { MyStayBill } from './stay-final';
import { t } from './words';

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type MoneyState = keyof typeof data.states;
export type OwnWhy = keyof typeof data.why;
export const moneyRules = data.rules;
export const ownWhys = data.why as Record<OwnWhy, string>;
export const moneyStates = data.states as Record<MoneyState, { title: string; text: string; area: Area; step: number }>;
export const moneySteps = data.steps;

/** What a visit costs most likely. In cents. */
export interface Cost { payer: 'cash' | 'medical_aid'; kind: 'cash' | 'ask' | 'enough' | 'part' | 'none' | 'no'; price: number; least: number; most: number; /** Day of the answer of the medical aid. */ said: string | null; /** What it has left, when it said a number. */ left: number | null }
/** Day, then the person or "cash" and "medical_aid" for somebody new, then the doctor. Null: no price is set. */
export type Costs = Record<string, Record<string, Record<string, Cost | null>>>;
export interface VisitCosts { now: Cost | null; told: (Cost & { on: string }) | null }

/** A day is in the list only when its prices differ, so an earlier one can count. */
export function costFor(costs: Costs | null | undefined, day: string, who: string, staff: string): Cost | null | undefined {
    if (!costs) return undefined;
    const at = Object.keys(costs).sort().filter((d) => d <= day).pop();
    return at === undefined ? undefined : costs[at]![who]?.[staff];
}

/** The amount in large letters, and one sentence that says where it comes from. */
export function costWords(c: Cost, money: (cents: number) => string, day: (iso: string) => string): { amount: string; why: string } {
    const amount = c.kind === 'enough' ? t`Most likely nothing` : c.kind === 'ask' ? t`Up to ${money(c.most)}` : c.least === c.most ? t`About ${money(c.most)}` : t`About ${money(c.least)}, at most ${money(c.most)}`;
    const on = c.said ? day(c.said) : '';
    const why = {
        cash: () => t`The price of this centre when you pay yourself.`,
        ask: () => t`We do not know yet what your medical aid pays.`,
        enough: () => t`Your medical aid said on ${on} that there is enough left. If it pays less, you pay up to ${money(c.most)}.`,
        part: () => (c.left === null ? t`Your medical aid said on ${on} that only a part is left.` : t`Your medical aid said on ${on} that ${money(c.left)} is left.`),
        none: () => t`Your medical aid said on ${on} that nothing is left.`,
        no: () => t`Your medical aid said on ${on} that this person is not a member now.`,
    }[c.kind]();
    return { amount, why };
}

export interface MyBillRow {
    link: string; id: string; who: string; centre: string; number: number; day: string; total: number; /** To pay now by the patient. */ due: number; state: MoneyState; /** Paid by the medical aid. */ aid: number; /** There is a claim. */ byAid: boolean; scheme: string | null; sent: string | null;
    part: { amount: number; why: string; words: string | null } | null; online: boolean; /** A question waits for the desk. */ asked: boolean; answered: boolean; /** Papers for the medical aid wait for a yes or no. */ decide?: boolean;
}
export interface MyBill extends MyBillRow {
    /** Added in 2027.13. */ ways?: PayHere[]; phone: string | null; lines: { name: string; quantity: number; amount: number; /** Added in 2027.10. */ price?: number; /** night, day, minute or once. Null: a service. */ unit?: string | null }[]; /** The bill of a stay in hospital. */ stay?: MyStayBill | null; payments: { id: string; aid: boolean; way: string; amount: number; day: string }[]; talk: BillLine[]; /** Papers for the medical aid. Null: nobody asked. */ proof?: MyProof | null;
}
export interface BillLine { id: number; mine: boolean; words: string; name: string; at: string }
export interface PlanDay { due: string; cents: number; paid: number; state: 'paid' | 'late' | 'now' | 'later' }
export interface PlanStand { paid: number; state: 'offered' | 'agreed' | 'broken' | 'kept' | 'no' | 'ended'; days: PlanDay[]; next: PlanDay | null; missed: number }
/** Paying in parts. No interest and no fee. */
export interface MyPlan extends PlanStand { id: string; link: string; who: string; centre: string; phone: string | null; cents: number }
export interface MyBills { rows: MyBillRow[]; /** Added in 2027.9. */ plans?: MyPlan[] }

export const planDayWords = (d: Pick<PlanDay, 'state'>): string => ({ paid: t`Paid`, late: t`Missed`, now: t`Now`, later: t`Later` })[d.state];
/** One plan in two sentences. */
export function planWords(p: MyPlan, money: (cents: number) => string, day: (iso: string) => string): { title: string; note: string } {
    if (p.state === 'offered') return { title: t`Pay ${money(p.cents)} in ${p.days.length} parts?`, note: t`${p.centre} offers it. It costs nothing extra. It counts only when you say yes.` };
    if (p.state === 'broken') return { title: t`We missed you`, note: t`Is it too much right now? Call the centre and find another way together.` };
    return { title: p.next ? t`Next: ${money(p.next.cents - p.next.paid)} on ${day(p.next.due)}` : t`Everything is settled`, note: t`${money(p.paid)} of ${money(p.cents)} is paid.` };
}

/** One line on top of the bills: what to do now. */
export function moneyHead(rows: Pick<MyBillRow, 'due' | 'state' | 'decide'>[], money: (cents: number) => string): { title: string; note: string } {
    if (rows.some((r) => r.decide)) return { title: t`Read and decide`, note: t`Your medical aid asks for papers. Open the bill that is marked.` };
    const open = rows.filter((r) => r.due > 0);
    const sum = open.reduce((a, r) => a + r.due, 0);
    if (sum > 0) return { title: t`${money(sum)} to pay`, note: open.length === 1 ? t`One bill waits for you.` : t`${open.length} bills wait for you.` };
    if (rows.some((r) => r.state === 'yes')) return { title: t`The centre needs your yes`, note: t`Open the bill to see what it is about.` };
    const waits = rows.some((r) => ['prepare', 'back', 'way', 'with', 'rest'].includes(r.state));
    return waits ? { title: t`You pay nothing now`, note: t`The medical aid looks at it first.` } : { title: t`Everything is settled`, note: t`New bills come up here by themselves.` };
}

/** For the desk. */
export interface OwnRow { id: string; number: number; day: string; patient: string; patientId: string; phone: string | null; total: number; aid: number; open: number; due: number; state: MoneyState; /** Since the own part was written down. */ days: number }
export interface OwnPage {
    rows: OwnRow[]; /** The medical aid paid a part, and nobody has decided the rest. */ rest: OwnRow[]; questions: (OwnRow & { words: string; name: string; at: string })[];
    numbers: { open: number; count: number; rest: number; questions: number; late: number }; ages: { name: string; value: number }[]; weeks: { labels: string[]; asked: number[]; paid: number[] }; lateDays: number;
}
export interface OwnSide { due: number; state: MoneyState; aid: number; /** A claim runs. */ byAid: boolean; why: Record<OwnWhy, string>; part: { amount: number; why: string; words: string | null; by: string; on: string } | null; talk: BillLine[] }
