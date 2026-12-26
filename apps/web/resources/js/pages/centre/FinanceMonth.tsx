import type { MonthPage } from '@bwm/domain/finance';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Check, ChevronRight, Download, HandCoins, Lock, LockOpen, Percent, Printer, ReceiptText, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { FinanceShell, MonthPick, Sums } from '@/kit/finance';
import { money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

export default function FinanceMonth({ page: p, ...frame }: CentreFrame & { page: MonthPage }) {
    const form = useForm({ month: p.month, sure: false });
    const [opening, setOpening] = useState(false);
    const s = p.sheet;
    const sees = s.left !== null;
    const must = p.checks.filter((c) => c.must).length;
    return (
        <FinanceShell at="month" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1">
                    <p className="flex flex-wrap items-center gap-2 text-lg">{p.closed ? <Lock size={22} aria-hidden /> : <LockOpen size={22} aria-hidden />}{p.title}, {p.closed ? 'closed' : 'open'}</p>
                    <h2 className="num text-5xl">{money(s.left ?? s.received)}</h2>
                    <p className="mt-1">{sees ? 'What is left: received, less costs and shares. Before tax and VAT.' : 'Received in this month.'}</p>
                    {p.closed && <p className="mt-1">Closed by {p.closed.by}, {p.closed.at}</p>}
                </div>
                <div className="max-sm:w-full"><MonthPick month={p.month} months={p.months} path="/centre/finance/month" /></div>
            </section>
            <Tiles tiles={[
                { area: 'money', icon: Banknote, value: money(s.received), label: 'Received', note: 'By the day it came' },
                { area: 'store', icon: ReceiptText, value: money(s.costs), label: 'Costs', note: 'By the day of the bill' },
                sees ? { area: 'support', icon: HandCoins, value: money(s.shares ?? 0), label: 'Shares of doctors', note: `${s.doctors.length} ${s.doctors.length === 1 ? 'doctor' : 'doctors'}` } : { area: 'support', icon: ReceiptText, value: String(s.bills), label: 'Bills', note: money(s.billed) },
                { area: 'day', icon: Percent, value: money(s.vatOut - s.vatIn), label: 'VAT to think of', note: `${money(s.vatOut)} on bills, ${money(s.vatIn)} in costs` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {!p.closed && <Card title={p.ended ? (p.checks.length ? 'Before you close' : 'Everything is ready') : 'Not yet'} note={p.ended ? (must ? `${must} ${must === 1 ? 'thing has' : 'things have'} to be finished first` : 'Nothing stops you') : p.why}>
                    <ul className="grid gap-2.5">{p.checks.map((c) => (
                        <li key={c.title}><button type="button" onClick={() => c.path && router.visit(c.path)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light">
                            <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${c.must ? 'bg-bad text-white' : 'bg-warn text-ink'}`}><TriangleAlert size={22} aria-hidden /></span>
                            <span className="min-w-0 flex-1"><b className="block font-head text-lg">{c.must && 'First: '}{c.title}</b><span className="text-mute">{c.text}</span></span><ChevronRight size={22} aria-hidden className="shrink-0 text-mute" />
                        </button></li>
                    ))}</ul>
                    {p.mayClose && <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, month: p.month })); form.post('/centre/finance/month/close', { preserveScroll: true }); }}>
                        <label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors(); }} /><span>I looked at the numbers of {p.title}</span></label>{wrong(form.errors.sure)}
                        <Button type="submit" icon={Lock} disabled={form.processing}>Close {p.title}</Button>
                        <p className="text-mute">After that nothing with a day in this month can be added or taken out. A correction goes into the next month.</p>
                    </form>}
                    {p.ended && !p.mayClose && p.why && <p className="mt-3 font-semibold">{p.why}</p>}
                </Card>}
                <Card title="The sheet" note={p.closed ? 'These numbers do not move any more' : 'As it is now'}>
                    <Sums rows={[...s.ways.filter((w) => w.value !== 0).map((w): [string, number] => [`Received: ${w.name.toLowerCase()}`, w.value]), ['Costs', -s.costs], ...(sees ? [['Shares of doctors', -(s.shares ?? 0)] as [string, number]] : [])]} total={sees ? ['Left, before tax and VAT', s.left ?? 0] : undefined} />
                    <p className="mt-4 text-mute">Billed in this month: {money(s.billed)} on {s.bills} {s.bills === 1 ? 'bill' : 'bills'}. Taken back with credit notes: {money(s.credited)}.</p>
                    {sees && <div className="mt-4 flex flex-wrap gap-2.5"><a href={`/centre/finance/month/file?month=${p.month}`} className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-[1.05rem] font-bold text-white max-sm:w-full"><Download size={20} aria-hidden />File for the accountant</a><Button quiet icon={Printer} className="max-sm:w-full" onClick={() => router.visit(`/centre/finance/month/paper?month=${p.month}`)}>Paper</Button></div>}
                </Card>
                <Card title="Costs" note={p.title}>{s.kinds.length ? <BarList rows={s.kinds} format={money} /> : <p>No costs in this month.</p>}</Card>
                {sees && s.doctors.length > 0 && <Card title="Shares of doctors" note={p.title}><BarList rows={s.doctors} format={money} /></Card>}
                {(p.history.length > 0 || p.mayOpen) && <Card title="Closed and opened" note="Nobody can change these lines">
                    <ul className="grid gap-2">{p.history.map((h, i) => <li key={i} className="flex gap-3 border-b border-line pb-2 last:border-0">{h.kind === 'closed' ? <Check size={20} aria-hidden className="mt-1 shrink-0" /> : <LockOpen size={20} aria-hidden className="mt-1 shrink-0" />}<span className="min-w-0 break-words">{h.kind === 'closed' ? 'Closed' : 'Opened again'} by {h.by}{h.words && `: ${h.words}`}<span className="block text-mute">{h.at}</span></span></li>)}</ul>
                    {p.mayOpen && !opening && <Button quiet icon={LockOpen} className="mt-3" onClick={() => setOpening(true)}>Open the month again</Button>}
                    {p.mayOpen && opening && <WordsForm path="/centre/finance/month/open" label="Why?" button="Open it now" more={{ month: p.month }} onDone={() => setOpening(false)} />}
                </Card>}
            </div>
            <p className="mt-5 text-mute">This helps your accountant. It is not a tax return, and not the books of the company.</p>
        </FinanceShell>
    );
}
