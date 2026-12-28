import type { MonthChoice } from '@bwm/domain/finance';
import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { CentreShell } from './CentreShell';
import { money } from './money';
import type { CentreFrame } from './page';
import { chip } from './passport';
import { Button } from './ui';

export type FinancePart = 'home' | 'costs' | 'bank' | 'doctors' | 'check' | 'month';
const parts: [FinancePart, string, string][] = [['home', 'In one look', '/centre/finance'], ['costs', 'Costs', '/centre/finance/costs'], ['bank', 'Bank', '/centre/finance/bank'], ['doctors', 'Doctors', '/centre/finance/doctors'], ['check', 'Money check', '/centre/finance/check'], ['month', 'Month', '/centre/finance/month']];

/** The frame of all pages of finance, with the parts on top. The page of doctors is only for who may see shares. */
export function FinanceShell({ at, frame, children }: { at: FinancePart; frame: CentreFrame; children: ReactNode }) {
    return (
        <CentreShell at="finance" title="Finance" frame={frame}>
            <nav aria-label="Parts of finance" className="mb-4 flex flex-wrap gap-2">{parts.filter(([k]) => (k !== 'doctors' || frame.can.shares) && (k !== 'check' || frame.new.includes('money_check'))).map(([k, title, path]) => <button key={k} type="button" aria-current={k === at ? 'page' : undefined} className={chip(k === at)} onClick={() => router.visit(path)}>{title}</button>)}{frame.new.includes('match-payments') && <button type="button" className={chip(false)} onClick={() => router.visit('/centre/matching')}>Medical aids</button>}</nav>
            {children}
        </CentreShell>
    );
}

/** One month back or on, and a lock when it is closed. */
export function MonthPick({ month, months, path }: { month: string; months: MonthChoice[]; path: string }) {
    const i = months.findIndex((m) => m.month === month);
    const go = (to: MonthChoice | undefined) => to && router.get(path, { month: to.month }, { preserveScroll: true });
    return (
        <div className="flex items-center gap-2">
            <Button quiet icon={ChevronLeft} className="!px-3" aria-label="Month before" disabled={i < 0 || i >= months.length - 1} onClick={() => go(months[i + 1])} />
            <label className="min-w-0 flex-1"><span className="sr-only">Month</span><select aria-label="Month" value={i < 0 ? '' : month} onChange={(e) => go(months.find((m) => m.month === e.target.value))}>{i < 0 && <option value="">{month.slice(0, 7)}</option>}{months.map((m) => <option key={m.month} value={m.month}>{m.title}{m.closed ? ' (closed)' : ''}</option>)}</select></label>
            <Button quiet icon={ChevronRight} className="!px-3" aria-label="Month after" disabled={i <= 0} onClick={() => go(months[i - 1])} />
        </div>
    );
}

export const Closed = () => <span className="inline-flex items-center gap-1.5 font-semibold"><Lock size={18} aria-hidden />Closed</span>;

/** Two columns of words and amounts, with a sum at the end. */
export function Sums({ rows, total }: { rows: [string, number][]; total?: [string, number] }) {
    return (
        <dl className="grid gap-2">
            {rows.map(([k, v]) => <div key={k} className="flex justify-between gap-4 border-b border-line pb-2"><dt className="min-w-0 break-words">{k}</dt><dd className="whitespace-nowrap tabular-nums">{money(v)}</dd></div>)}
            {total && <div className="flex justify-between gap-4 pt-1 text-lg font-bold"><dt>{total[0]}</dt><dd className="whitespace-nowrap tabular-nums">{money(total[1])}</dd></div>}
        </dl>
    );
}
