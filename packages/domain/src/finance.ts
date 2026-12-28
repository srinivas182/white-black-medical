import data from '../finance.json' with { type: 'json' };

export type CostKind = keyof typeof data.costs.kinds;
export const costKinds = data.costs.kinds;
export type Basis = keyof typeof data.shares.basis;
export const basisWords = data.shares.basis;

export type CostState = 'asked' | 'open' | 'late' | 'paid' | 'refused' | 'cancelled';
export const costStates: Record<CostState, string> = { asked: 'Waits for a yes', open: 'To pay', late: 'Late', paid: 'Paid', refused: 'Refused', cancelled: 'Taken out' };
export interface Cost { id: string; kind: CostKind; name: string; from: string; cents: number; /** What the bank shows already, while the rest is open. */ part: number; vat: number; day: string; due: string; state: CostState; paid: string | null; by: string; yes: string | null; photo: boolean; words: string; mine: boolean; repeats: boolean; store: number | null; locked: boolean }
export interface Repeat { id: string; kind: CostKind; name: string; from: string; cents: number; dayOfMonth: number; until: string | null }
export interface CostPage { costs: Cost[]; month: string; months: MonthChoice[]; repeats: Repeat[]; store: { id: string; number: number; vendor: string; cents: number; day: string }[]; /** Money back of vendors that is not in the costs. */ back: { id: string; number: number; vendor: string; cents: number; day: string }[]; total: number; toPay: number; late: number; asks: number; kinds: { name: string; value: number }[]; mayApprove: boolean; vat: boolean }
export interface MonthChoice { month: string; title: string; closed: boolean }

export type SuggestKind = 'payments' | 'deposit' | 'cost' | 'statement' | 'bill';
export interface Suggestion { kind: SuggestKind; ids: string[]; title: string; more: string; fee: number; sure: boolean }
export interface BankLine { id: string; day: string; cents: number; words: string; suggestions: Suggestion[]; match: { title: string; by: string; words: string } | null; /** A payment of a medical aid with its own page. */ remit?: string | null; locked: boolean }
export interface BankPage { lines: BankLine[]; only: 'open' | 'done'; numbers: { open: number; sure: number; in: number; out: number }; files: { id: string; day: string; from: string; to: string; added: number; known: number; account: string | null; by: string }[]; months: { labels: string[]; in: number[]; out: number[] } }

export interface ShareTerms { id: string; from: string; basis: Basis; percent: number; fixed: number; services: { id: string; name: string; percent: number | null; cents: number | null }[]; words: string; by: string }
export type StatementState = 'sent' | 'agreed' | 'asked';
export const statementWords: Record<StatementState, string> = { sent: 'Waits for the doctor', agreed: 'The doctor agrees', asked: 'The doctor asks' };
export interface StatementLine { number: number; day: string; what: string; base: number; share: number; credit: boolean }
export interface Statement { id: string; month: string; title: string; doctor: string; version: number; state: StatementState; made: string; answer: string; answered: string | null; paid: string | null; body: { terms: string[]; lines: StatementLine[]; extras: { words: string; cents: number }[]; base: number; shares: number; fixed: number; extra: number; total: number; vat: boolean } }
export interface DoctorRow { id: string; name: string; terms: ShareTerms | null; next: ShareTerms | null; preview: { base: number; total: number } | null; statement: { id: string; state: StatementState; total: number; answer: string; paid: string | null } | null; extras: { id: string; words: string; cents: number }[] }

export interface MonthSheet { received: number; ways: { name: string; value: number }[]; billed: number; credited: number; vatOut: number; vatIn: number; costs: number; kinds: { name: string; value: number }[]; shares: number; left: number; bills: number; doctors: { name: string; value: number }[] }
export interface Check { title: string; text: string; must: boolean; path: string | null }
export interface MonthPage { month: string; title: string; months: MonthChoice[]; ended: boolean; closed: { by: string; at: string } | null; sheet: MonthSheet; checks: Check[]; history: { kind: 'closed' | 'opened'; by: string; at: string; words: string }[]; mayOpen: boolean; mayClose: boolean; why: string }

/** Money check: fits, look at it, or open. */
export type CheckState = 'ok' | 'look' | 'wrong';
export const checkParts = data.check.parts;
export const checkLimits = data.check.limits;
export interface MoneyItem { target: string; title: string; text: string; cents: number; name: string; day: string; next: string; path: string | null; hard: boolean; answer: { id: string; by: string; words: string; day: string } | null; mayAnswer: boolean; own: boolean }
export interface MoneyPart { key: string; title: string; what: string; state: CheckState; open: number; more: number; moreCents: number; items: MoneyItem[] }
export interface ExactDays { inRow: number; goal: number; days: { day: string; difference: number; right: boolean }[] }
export interface MoneyCheckPage { month: string; title: string; months: MonthChoice[]; until: string; closed: boolean; parts: MoneyPart[]; open: number; amount: number; ways: { name: string; cents: number; seen: number }[]; exact: ExactDays; sums: { title: string; n: number; wrong: number }[] }

/** Does what was chosen fit to a line of the bank? The server decides the same way (app/Finance/BankDesk.php). */
export function fits(bank: number, rests: number[], parts: boolean): 'yes' | 'part' | 'no' {
    const sum = rests.reduce((a, r) => a + r, 0);
    if (rests.length === 0) return 'no';
    if (sum === -bank) return 'yes';
    return parts && rests.length === 1 && Math.sign(sum) === Math.sign(-bank) && Math.abs(bank) < Math.abs(sum) ? 'part' : 'no';
}

/** What a doctor gets of one line, in cents. The server does the same sum (app/Finance/ShareMath.php). */
export function shareOf(base: number, rate: { percent?: number | null; cents?: number | null }, quantity = 1): number {
    const size = Math.abs(base);
    const part = rate.cents != null ? Math.min(size, rate.cents * Math.abs(quantity)) : Math.floor((2 * size * Math.round((rate.percent ?? 0) * 100) + 10_000) / 20_000);
    return base < 0 ? -part : part;
}
