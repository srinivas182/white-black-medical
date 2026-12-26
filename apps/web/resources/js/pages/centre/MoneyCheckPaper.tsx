import type { MoneyCheckPage } from '@bwm/domain/finance';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The Money check on paper, with room to sign. No names of patients. */
export default function MoneyCheckPaper({ check: c, centre, look, made, by }: { check: MoneyCheckPage; centre: string; look: OwnLook; made: string; by: string }) {
    const ways = c.ways.filter((w) => w.cents !== 0 || w.seen !== 0);
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(look.colour)}>
            <Head title={`Money check, ${c.title}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/finance/check?month=${c.month}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><div><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{centre}</p></div><div className="sm:text-right"><h1 className="text-3xl">Money check</h1><p>{c.title}, until {day(c.until)}</p><p className="font-bold">{c.open === 0 ? 'All money fits' : `${c.open} open, together ${money(c.amount)}`}</p></div></header>
            <section className="py-6">
                <h2 className="mb-2 text-xl">Written down and seen</h2>
                <table className="w-full text-left"><thead><tr className="border-b-2 border-ink"><th className="py-1.5">Way</th><th className="py-1.5 text-right">Written down</th><th className="py-1.5 text-right">Seen</th><th className="py-1.5 text-right">Not yet</th></tr></thead>
                    <tbody>{ways.map((w) => <tr key={w.name} className="border-b border-line"><td className="py-1.5">{w.name}</td>{[w.cents, w.seen, w.cents - w.seen].map((v, k) => <td key={k} className="py-1.5 text-right whitespace-nowrap tabular-nums">{money(v)}</td>)}</tr>)}</tbody></table>
                {ways.length === 0 && <p>No money in this month.</p>}
            </section>
            {c.parts.map((p) => (
                <section key={p.key} className="break-inside-avoid-page pb-5"><h2 className="text-xl">{p.title}: {p.open === 0 ? 'fits' : `${p.open} open`}</h2>
                    {p.items.length > 0 && <ul className="mt-2 grid gap-2">{p.items.map((i) => <li key={i.target} className="flex gap-3 border-b border-line pb-2"><span aria-hidden className="mt-1 size-5 shrink-0 rounded border-2 border-ink" /><span className="min-w-0 flex-1"><b>{i.title}</b>, {day(i.day)}{i.name && `, ${i.name}`}<span className="block">{i.answer ? `${i.answer.by}: ${i.answer.words}` : i.next}</span></span><b className="whitespace-nowrap tabular-nums">{i.cents !== 0 && money(i.cents)}</b></li>)}</ul>}
                    {p.more > 0 && <p className="mt-2">And {p.more} more, together {money(p.moreCents)}.</p>}
                </section>
            ))}
            <p>We calculated everything a second time: {c.sums.every((s) => s.wrong === 0) ? 'every sum is right' : 'not every sum is right'}.</p>
            <div className="mt-10 grid gap-8 sm:grid-cols-2 print:grid-cols-2"><p className="border-t-2 border-ink pt-1">Looked at by, day</p><p className="border-t-2 border-ink pt-1">Accountant, day</p></div>
            <p className="mt-5 text-mute">Made on {day(made)} by {by}. This is not a tax return.</p>
        </main>
    );
}
