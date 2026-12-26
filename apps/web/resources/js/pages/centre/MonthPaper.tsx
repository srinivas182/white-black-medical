import type { MonthPage } from '@bwm/domain/finance';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Sums } from '@/kit/finance';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** One paper for the accountant, without names of patients. */
export default function MonthPaper({ page: p, centre, look, made, by }: { page: MonthPage; centre: string; look: OwnLook; made: string; by: string }) {
    const s = p.sheet;
    const pairs = (rows: { name: string; value: number }[]) => rows.filter((r) => r.value !== 0).map((r): [string, number] => [r.name, r.value]);
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(look.colour)}>
            <Head title={`${p.title}, ${centre}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/finance/month?month=${p.month}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><div><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p></div><div className="sm:text-right"><h1 className="text-3xl">{p.title}</h1><p>{p.closed ? `Closed by ${p.closed.by}, ${p.closed.at}` : 'Not closed. The numbers can still change.'}</p></div></header>
            <section className="grid gap-7 py-6">
                <div><h2 className="mb-2 text-xl">Received</h2><Sums rows={pairs(s.ways)} total={['Received', s.received]} /></div>
                <div><h2 className="mb-2 text-xl">Costs</h2><Sums rows={pairs(s.kinds)} total={['Costs', s.costs]} /></div>
                {s.doctors.length > 0 && <div><h2 className="mb-2 text-xl">Shares of doctors</h2><Sums rows={pairs(s.doctors)} total={['Shares', s.shares ?? 0]} /></div>}
                <div className="rounded-2xl border-2 border-ink p-4"><Sums rows={[['Billed', s.billed], ['Taken back with credit notes', -s.credited], ['VAT on bills', s.vatOut], ['VAT in costs', s.vatIn]]} total={['Left, before tax and VAT', s.left ?? 0]} /></div>
            </section>
            <p>Received counts by the day the money came. Bills and costs count by their own day. Left is {money(s.received)} received, less costs and shares. This is not a tax return.</p>
            <p className="mt-3 text-mute">Made on {day(made)} by {by}</p>
        </main>
    );
}
