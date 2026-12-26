import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CircleAlert, Download, Hourglass, ShieldCheck, Undo2 } from 'lucide-react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Few, StateBox } from '@/kit/moneycheck';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

interface Row { id: string; title: string; text: string; cents: number; next: string; path: string | null }
interface Part { key: string; title: string; what: string; count: number; cents: number; rows: Row[] }
interface Props extends HqFrame {
    check: { parts: Part[]; open: number; day: string; numbers: { billed: number; count: number; open: number; late: number; lateCount: number; owed: number }; ages: { name: string; value: number }[]; months: { month: string; title: string; billed: number; credited: number; vat: number; paid: number }[] };
}

/** The money of HQ: packages and add-ons, nothing else. */
export default function MoneyCheck({ check: c, ...frame }: Props) {
    const n = c.numbers;
    const months = c.months.filter((m, i) => i < 2 || m.billed !== 0 || m.credited !== 0 || m.paid !== 0);
    return (
        <HqShell at="invoices" title="Money check" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="text-lg">Packages and add-ons, {day(c.day)}</p><h2 className="text-3xl lg:text-5xl">{c.open === 0 ? 'All money fits' : c.open === 1 ? 'One thing is open' : `${c.open} things are open`}</h2><p className="mt-1 text-lg">Each one has a next step.</p></div>
                <Button quiet icon={ArrowLeft} className="max-sm:w-full" onClick={() => router.visit('/hq/invoices')}>All invoices</Button>
            </section>
            <Tiles tiles={[
                { area: c.open === 0 ? 'money' : 'store', icon: c.open === 0 ? ShieldCheck : CircleAlert, value: String(c.open), label: 'Open', note: c.open === 0 ? 'Nothing is left to do' : 'With a next step' },
                { area: 'day', icon: Hourglass, value: money(n.open), label: 'Centres still pay', note: 'All open invoices' },
                { area: 'store', icon: CircleAlert, value: money(n.late), label: 'Late', note: `${n.lateCount} ${n.lateCount === 1 ? 'invoice' : 'invoices'}` },
                { area: 'control', icon: Undo2, value: money(n.owed), label: 'We give back', note: 'Money that is not ours' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <Card title="What we looked at"><ul className="grid gap-2.5">{c.parts.map((p) => {
                    const head = <><StateBox state={p.count === 0 ? 'ok' : 'wrong'} /><span className="min-w-0 flex-1"><b className="block font-head text-lg">{p.title}</b><span className="block text-mute">{p.what}</span></span><b className="shrink-0 whitespace-nowrap">{p.count === 0 ? 'Fits' : `${p.count} open`}</b></>;
                    return p.count === 0 ? <li key={p.key} className="flex min-h-16 items-center gap-3 rounded-2xl border-[1.5px] border-line p-3">{head}</li> : (
                        <li key={p.key} className="rounded-2xl border-[1.5px] border-line"><details open><summary className="flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl p-3">{head}</summary>
                            <div className="px-3 pb-3"><Few rows={p.rows} label={p.title}>{(r) => (
                                <li key={r.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-x-4"><b className="min-w-48 flex-1 font-head text-lg break-words">{r.title}</b>{r.cents !== 0 && <b className="num text-xl whitespace-nowrap">{money(r.cents)}</b>}</div><p>{r.text}</p><p className="mt-2 flex gap-2 font-semibold"><ArrowRight size={20} aria-hidden className="mt-0.5 shrink-0" />{r.next}</p>{r.path && <Button className={`${small} mt-3`} aria-label={`Go there: ${r.title}`} onClick={() => router.visit(r.path!)}>Go there</Button>}</li>
                            )}</Few></div>{p.count > p.rows.length && <p className="px-3 pb-3 font-semibold">And {p.count - p.rows.length} more.</p>}
                        </details></li>
                    );
                })}</ul></Card>
                <Card title="How late is it?" note="Open invoices"><BarList rows={c.ages} format={money} /></Card>
            </div>
            <Card title="For the tax report" note="Invoices and credit notes by their own day, payments by the day they came" className="mt-4" action={<a href="/hq/invoices/check/file" className="inline-flex min-h-11 items-center gap-2 rounded-2xl bg-k-tint px-4 font-head font-bold text-k-ink"><Download size={20} aria-hidden />As a file</a>}>
                <List rows={months} id={(m) => m.month} caption="Per month" empty="Nothing yet." columns={[
                    { title: 'Month', cell: (m) => <b className="font-head text-lg">{m.title}</b> }, { title: 'Billed', right: true, cell: (m) => money(m.billed) }, { title: 'Taken back', right: true, cell: (m) => money(m.credited) },
                    { title: 'VAT in it', right: true, cell: (m) => money(m.vat) }, { title: 'Paid', right: true, cell: (m) => money(m.paid) },
                ]} />
                <p className="mt-3 text-mute">HQ earns only with packages and add-ons. What patients pay a centre, and what a centre pays a vendor, never comes here.</p>
            </Card>
        </HqShell>
    );
}
