import type { Area } from '@bwm/design';
import { day, money } from './money';
import { Ban, Check, CircleAlert, Hourglass, Undo2, type LucideIcon } from 'lucide-react';
import { Pill } from './ui';

export interface InvoiceLine { id: string; number: number; month: string; day: string; due: string; total: number; open: number; state: 'open' | 'late' | 'paid' | 'cancelled' | 'give_back' | 'credit' }
export interface InvoiceFile extends InvoiceLine {
    vat: number;
    details: { from: { name: string; address: string; vat: string | null; bank: string }; to: { name: string; address: string | null; vat: string | null }; lines: SumLine[]; vatRate: number; reason?: string };
    payments: { id: string; amount: number; day: string; note: string | null; by: string; undoes: boolean; undone: boolean }[];
    creditNote: { id: string; number: number; reason: string } | null; corrects: { id: string; number: number } | null;
}
export interface SumLine { title: string; units: number; unit: string; price: number; amount: number }
export interface PackageModule { key: string; title: string; what: string; state: 'inside' | 'addon' | 'ending' | 'closed' | 'coming' | 'paused'; until: string | null; price: { cents: number; standard: boolean } | null; wishedBy: string | null }
/** A late invoice after the first warning. Null: all is paid, or not late yet. */
export interface LateInvoice { number: number; id: string; open: number; closes: string; closed: boolean }
export interface PackageOfCentre {
    late: LateInvoice | null;
    package: { key: string; title: string; per: string }; modules: PackageModule[]; invoices: InvoiceLine[];
    next: { lines: SumLine[]; total: number; missing: string | null; from: string; billed: boolean };
    account: { billedFrom: string | null; beds: number | null; name: string; address: string; vat: string };
}

export interface PackageOfVendor {
    invoices: InvoiceLine[]; next: { lines: SumLine[]; total: number; from: string; billed: boolean }; account: { billedFrom: string | null; name: string; address: string; vat: string };
    prices: { title: string; what: string; unit: string; cents: number; standard: boolean; next: { cents: number; from: string } | null }[];
}
/** What a month is made of. */
export function SumLines({ lines, total }: { lines: SumLine[]; total: number }) {
    return <><ul className="grid gap-2.5">{lines.map((l) => <li key={l.title} className="flex justify-between gap-4 border-b border-line pb-2.5"><span><b>{l.title}</b><span className="block text-mute">{units(l)} × {money(l.price)}</span></span><span className="tabular-nums">{money(l.amount)}</span></li>)}</ul><p className="mt-3 flex items-baseline justify-between"><b className="text-lg">Total</b><b className="num text-2xl">{money(total)}</b></p></>;
}

const looks: Record<InvoiceLine['state'], [Area, LucideIcon, string]> = { open: ['day', Hourglass, 'Open'], late: ['store', CircleAlert, 'Late'], paid: ['money', Check, 'Paid'], cancelled: ['control', Ban, 'Taken back'], give_back: ['store', Undo2, 'Give money back'], credit: ['control', Undo2, 'Credit note'] };
export const InvoicePill = ({ state }: { state: InvoiceLine['state'] }) => <Pill area={looks[state][0]} icon={looks[state][1]}>{looks[state][2]}</Pill>;
export const units = (l: SumLine) => `${l.units} ${l.units === 1 ? l.unit : l.unit === 'branch' ? 'branches' : `${l.unit}s`}`;

/** Says what is late, what will happen, and what never happens. */
export function LateNotice({ late: l, onOpen }: { late: LateInvoice; onOpen?: () => void }) {
    return (
        <section className="mt-4 flex flex-wrap items-center gap-4 rounded-3xl bg-[#fff1cf] p-4 lg:p-5">
            <CircleAlert size={30} aria-hidden className="shrink-0" />
            <div className="min-w-60 flex-1"><p className="font-head text-xl font-bold">{l.closed ? 'The add-ons are closed until the invoice is paid' : `Please pay invoice ${l.number} before ${day(l.closes)}`}</p><p>{money(l.open)} is still open. {l.closed ? 'They open again when we have written down the payment.' : 'After that day the add-ons close.'} <b>Patient files, bills and your package always stay open.</b></p></div>
            {onOpen && <button type="button" onClick={onOpen} className="inline-flex min-h-12 items-center justify-center rounded-2xl bg-white px-5 font-head font-bold max-sm:w-full">Open the invoice</button>}
        </section>
    );
}
