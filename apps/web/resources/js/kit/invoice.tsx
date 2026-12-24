import type { Area } from '@bwm/design';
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
export interface PackageModule { key: string; title: string; what: string; state: 'inside' | 'addon' | 'ending' | 'closed' | 'coming'; until: string | null; price: { cents: number; example: boolean } | null; wishedBy: string | null }
export interface PackageOfCentre {
    package: { key: string; title: string; per: string }; modules: PackageModule[]; invoices: InvoiceLine[];
    next: { lines: SumLine[]; total: number; example: boolean; missing: string | null; from: string; billed: boolean };
    account: { billedFrom: string | null; beds: number | null; name: string; address: string; vat: string };
}

const looks: Record<InvoiceLine['state'], [Area, LucideIcon, string]> = { open: ['day', Hourglass, 'Open'], late: ['store', CircleAlert, 'Late'], paid: ['money', Check, 'Paid'], cancelled: ['control', Ban, 'Taken back'], give_back: ['store', Undo2, 'Give money back'], credit: ['control', Undo2, 'Credit note'] };
export const InvoicePill = ({ state }: { state: InvoiceLine['state'] }) => <Pill area={looks[state][0]} icon={looks[state][1]}>{looks[state][2]}</Pill>;
export const Example = () => <Pill area="day">Example price</Pill>;
export const units = (l: SumLine) => `${l.units} ${l.unit}${l.units === 1 ? '' : 's'}`;
