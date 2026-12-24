import type { Area } from '@bwm/design';
import { billStates, type BillState } from '@bwm/domain/bill';
import { router } from '@inertiajs/react';
import { Ban, Check, CircleDashed, HandCoins, Hourglass, type LucideIcon } from 'lucide-react';
import { List } from './List';
import { day, money } from './money';
import { Button, Pill } from './ui';

export interface BillLine { id: string; number: number; day: string; patient: string; patientId: string; total: number; open: number; state: BillState }

const looks: Record<BillState, [Area, LucideIcon]> = { open: ['store', Hourglass], part: ['day', CircleDashed], paid: ['money', Check], cancelled: ['control', Ban], give_back: ['support', HandCoins] };
export function BillPill({ state }: { state: BillState }) {
    const [area, icon] = looks[state];
    return <Pill area={area} icon={icon}>{billStates[state]}</Pill>;
}

export function BillList({ bills, empty, withPatient = true }: { bills: BillLine[]; empty: string; withPatient?: boolean }) {
    return (
        <List rows={bills} id={(b) => b.id} caption="Bills" empty={empty} columns={[
            { title: 'Bill', cell: (b) => <b className="font-head text-lg">{withPatient ? b.patient : `Bill ${b.number}`}</b> },
            ...(withPatient ? [{ title: 'Number', cell: (b: BillLine) => b.number }] : []),
            { title: 'Day', cell: (b) => day(b.day) },
            { title: 'Total', right: true, cell: (b) => money(b.total) },
            { title: 'Still open', right: true, cell: (b) => (b.open === 0 ? 'Nothing' : <b>{b.open > 0 ? money(b.open) : `Back: ${money(-b.open)}`}</b>) },
            { title: 'State', cell: (b) => <BillPill state={b.state} /> },
            { title: '', right: true, cell: (b) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/centre/bills/${b.id}`)} aria-label={`Open bill ${b.number}`}>Open</Button> },
        ]} />
    );
}
