import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { InvoicePill, LateNotice, units, type PackageOfCentre } from '@/kit/invoice';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Props extends HqFrame, PackageOfCentre { centre: { id: string; name: string; opened: string }; packages: { key: string; title: string }[]; months: { day: string; title: string }[]; maySell: boolean }

/** A centre that calls and explains gets more time. */
function MoreTime({ centre, closes }: { centre: string; closes: string }) {
    const form = useForm({ until: closes });
    return (
        <Card title="Give more time" note="The add-ons stay open, or open again, until this day" className="mt-4">
            <form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.put(`/hq/centres/${centre}/more-time`, { preserveScroll: true }); }}>
                <Field label="Until" htmlFor="until" error={form.errors.until}><input id="until" type="date" value={form.data.until} onChange={(e) => form.setData('until', e.target.value)} /></Field>
                <Button type="submit" icon={Check} disabled={form.processing || form.data.until <= closes}>Give more time</Button>
            </form>
        </Card>
    );
}

export default function Centre({ centre, package: p, modules, next: n, account, invoices, late, packages, months, maySell, ...frame }: Props) {
    const terms = useForm({ from: account.billedFrom ?? '', beds: account.beds === null ? '' : String(account.beds) });
    const [wanted, setWanted] = useState(p.key);
    const known = !account.billedFrom || months.some((m) => m.day === account.billedFrom);
    return (
        <HqShell at="list" title={centre.name} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{p.title}</h2><p className="mt-1 text-lg">Open since {centre.opened}. We see the package and the number of doctors, nothing inside.</p></div>
                <p><span className="block">Next month</span><b className="num text-3xl">{money(n.total)}</b><span className="block text-mute">{n.billed ? 'will be billed' : 'not billed yet'}</span></p>
            </section>
            {late && <><LateNotice late={late} /><MoreTime centre={centre.id} closes={late.closes} /></>}
            {n.missing && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4">{n.missing}</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="When do we bill?" note="As agreed with the centre">
                    <form noValidate onSubmit={(e) => { e.preventDefault(); terms.put(`/hq/centres/${centre.id}/terms`, { preserveScroll: true }); }} className="grid gap-4">
                        <Field label="First month with an invoice" htmlFor="from" error={terms.errors.from}><select id="from" value={terms.data.from} onChange={(e) => terms.setData('from', e.target.value)}><option value="">Not billed</option>{!known && <option value={account.billedFrom!}>{day(account.billedFrom!)}</option>}{months.map((m) => <option key={m.day} value={m.day}>{m.title}</option>)}</select></Field>
                        {p.per === 'bed' && <Field label="Number of beds" htmlFor="beds" error={terms.errors.beds}><input id="beds" inputMode="numeric" value={terms.data.beds} onChange={(e) => terms.setData('beds', e.target.value)} /></Field>}
                        <Button type="submit" icon={Check} disabled={terms.processing}>Save</Button>
                    </form>
                </Card>
                <Card title="What it is made of">
                    <ul className="grid gap-2.5">{n.lines.map((l) => <li key={l.title} className="flex justify-between gap-4 border-b border-line pb-2.5"><span><b>{l.title}</b><span className="block text-mute">{units(l)} × {money(l.price)}</span></span><span className="tabular-nums">{money(l.amount)}</span></li>)}</ul>
                    <p className="mt-3 flex flex-wrap gap-2">{modules.filter((m) => ['inside', 'addon', 'ending'].includes(m.state)).map((m) => <Pill key={m.key} area={m.state === 'inside' ? 'money' : 'support'} icon={Check}>{m.title}</Pill>)}</p>
                    {maySell && <div className="mt-4 grid gap-3 border-t border-line pt-4"><Field label="Change the package" htmlFor="package"><select id="package" value={wanted} onChange={(e) => setWanted(e.target.value)}>{packages.map((x) => <option key={x.key} value={x.key}>{x.title}</option>)}</select></Field>{wanted !== p.key && <Button onClick={() => router.put(`/hq/centres/${centre.id}/package`, { package: wanted }, { preserveScroll: true })}>Yes, the centre has agreed</Button>}</div>}
                </Card>
            </div>
            <Card title="Invoices" className="mt-4">
                <List rows={invoices} id={(i) => i.id} caption="Invoices" empty="No invoice yet." columns={[
                    { title: 'Month', cell: (i) => <b className="font-head text-lg">{i.month}</b> }, { title: 'Number', cell: (i) => i.number }, { title: 'Total', right: true, cell: (i) => money(i.total) }, { title: 'State', cell: (i) => <InvoicePill state={i.state} /> },
                    { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/invoices/${i.id}`)} aria-label={`Open invoice ${i.number}`}>Open</Button> },
                ]} />
            </Card>
        </HqShell>
    );
}
