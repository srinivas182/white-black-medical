import { drawerStates, type DrawerState } from '@bwm/domain/drawer';
import { addDays } from '@bwm/domain/visit';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Printer } from 'lucide-react';
import { differs } from '@/kit/DrawerWords';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Paper {
    centre: string; look: OwnLook; address: string | null; day: string; made: string; by: string; stillOpen: string[]; received: number; deposits: number; billed: number; toSafe: number;
    drawers: { id: string; person: string; state: DrawerState; float: number; cash: number; moves: number; expected: number; counted: number; difference: number; reason: string | null; decidedBy: string | null; toSafe: number }[];
    ways: { name: string; value: number; count: number }[]; /** Inside of the bank transfers. */ local: { name: string; value: number }[]; banked: { id: string; amount: number; slip: string | null; by: string }[];
}

/** One paper for the file: every drawer, all money by way, the bank, and room for two names. */
export default function DayPaper({ paper: p, today }: { paper: Paper; today: string }) {
    const go = (to: string) => router.get('/centre/cash/paper', { day: to });
    const row = (k: string, v: string, strong = false) => <div key={k} className={`flex justify-between gap-6 ${strong ? 'border-t border-ink pt-1.5 font-bold' : ''}`}><dt>{k}</dt><dd className="text-right whitespace-nowrap tabular-nums">{v}</dd></div>;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(p.look.colour)}>
            <Head title={`Cash-up ${p.day}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden">
                <Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/cash')}>Back</Button>
                <Button quiet icon={ChevronLeft} aria-label="Day before" onClick={() => go(addDays(p.day, -1))} />
                <Button quiet icon={ChevronRight} aria-label="Day after" disabled={p.day >= today} onClick={() => go(addDays(p.day, 1))} />
                <Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button>
            </div>
            <header className={`flex flex-wrap justify-between gap-5 border-b-2 pb-5 ${p.look.colour ? 'border-k' : 'border-ink'}`}><div><OwnLogo logo={p.look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{p.centre}</p>{p.address && <p className="whitespace-pre-line">{p.address}</p>}</div><div className="sm:text-right"><h1 className="text-3xl">Cash-up</h1><p className="text-lg">{day(p.day)}</p></div></header>
            {p.stillOpen.length > 0 && <p className="mt-5 rounded-2xl border-2 border-warn p-3.5"><b>Not complete.</b> Drawers still open: {p.stillOpen.join(', ')}.</p>}
            <section className="py-5">
                <h2 className="mb-3 text-xl">Drawers</h2>
                {p.drawers.length === 0 && <p>No drawer was counted on this day.</p>}
                <ul className="grid gap-4">
                    {p.drawers.map((d) => (
                        <li key={d.id} className="break-inside-avoid rounded-2xl border border-line p-4">
                            <p className="mb-2 flex flex-wrap justify-between gap-3"><b className="font-head text-lg">{d.person}</b><span>{drawerStates[d.state]}</span></p>
                            <dl className="grid gap-1">{row('Cash for change at the start', money(d.float))}{row('Cash from patients', money(d.cash))}{d.moves !== 0 && row('Added or taken out', money(d.moves))}{row('Should be there', money(d.expected), true)}{row('Counted', money(d.counted))}{row('Difference', differs(d.difference))}{row('To the safe', money(d.toSafe), true)}</dl>
                            {d.reason && <p className="mt-2">Reason: {d.reason}{d.decidedBy ? ` Agreed by ${d.decidedBy}.` : d.state === 'agreed' ? ' Small difference, finished with the reason.' : ''}</p>}
                        </li>
                    ))}
                </ul>
            </section>
            <div className="grid gap-8 border-t border-line py-5 sm:grid-cols-2">
                <section className="break-inside-avoid"><h2 className="mb-3 text-xl">All money received</h2><dl className="grid gap-1.5">{p.ways.map((w) => row(`${w.name}, ${w.count} ${w.count === 1 ? 'time' : 'times'}`, money(w.value)))}{p.local.map((w) => row(`Of the transfers with ${w.name}`, money(w.value)))}{row('Together', money(p.received), true)}{p.deposits !== 0 && row('Of this, deposits before a stay', money(p.deposits))}{row('Billed on this day', money(p.billed))}</dl></section>
                <section className="break-inside-avoid"><h2 className="mb-3 text-xl">Safe and bank</h2><dl className="grid gap-1.5">{row('To the safe', money(p.toSafe))}{p.banked.map((b) => row(`Bank, slip ${b.slip ?? ''}, ${b.by}`, money(b.amount)))}{p.banked.length === 0 && row('To the bank', money(0))}</dl></section>
            </div>
            <section className="grid gap-10 border-t border-line pt-14 sm:grid-cols-2"><p className="border-t border-ink pt-1.5">Counted by, name and signature</p><p className="border-t border-ink pt-1.5">Checked by, name and signature</p></section>
            <p className="mt-8 text-mute">Made {p.made} by {p.by}. A payment that comes in later for this day changes the numbers.</p>
        </main>
    );
}
