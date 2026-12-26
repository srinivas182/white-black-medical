import { router, useForm } from '@inertiajs/react';
import { Banknote, Building2, Check, CircleAlert, FilePlus2, Hourglass, ReceiptText, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { InvoicePill, type InvoiceLine } from '@/kit/invoice';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

interface Company { name: string; address: string; vat: string; bank: string }
interface Props extends HqFrame {
    invoices: (InvoiceLine & { centre: string; vendor: boolean })[]; shops: { id: string; name: string; town: string; billed_from: string | null }[]; onlyOpen: boolean; mayCheck: boolean; company: Company | null; months: { labels: string[]; billed: number[]; paid: number[] };
    numbers: { billed: number; count: number; open: number; late: number; lateCount: number; billing: number; shops: number };
}

function CompanyForm({ company }: { company: Company | null }) {
    const form = useForm(company ?? { name: '', address: '', vat: '', bank: '' });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.put('/hq/invoices/company', { preserveScroll: true }); }} className="grid gap-4 sm:grid-cols-2">
            <Field label="Name of the company" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label="VAT number" unit="if registered" htmlFor="vat" error={form.errors.vat}><input id="vat" inputMode="numeric" value={form.data.vat} onChange={(e) => form.setData('vat', e.target.value)} /></Field>
            <Field label="Address" htmlFor="address" error={form.errors.address}><textarea id="address" rows={3} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></Field>
            <Field label="Bank details" htmlFor="bank" error={form.errors.bank}><textarea id="bank" rows={3} value={form.data.bank} onChange={(e) => form.setData('bank', e.target.value)} /></Field>
            <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Save the company</Button>
        </form>
    );
}

export default function Invoices({ invoices, onlyOpen, mayCheck, company, shops, numbers: n, months, ...frame }: Props) {
    const [busy, setBusy] = useState(false);
    const rand = (v: number) => money(Math.round(v * 100));
    const series = [{ name: 'Billed', values: months.billed.map((v) => v / 100) }, { name: 'Paid', values: months.paid.map((v) => v / 100) }];
    return (
        <HqShell at="invoices" title="Invoices" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{!company ? 'First fill in our company' : n.lateCount ? `${n.lateCount} ${n.lateCount === 1 ? 'invoice is' : 'invoices are'} late` : 'No invoice is late'}</h2><p className="mt-1 text-lg">Invoices are made each morning. You can also make them now.</p></div>
                {mayCheck && <Button quiet icon={ShieldCheck} className="max-sm:w-full" onClick={() => router.visit('/hq/invoices/check')}>Money check</Button>}
                {company && <Button icon={FilePlus2} className="max-sm:w-full" disabled={busy} onClick={() => router.post('/hq/invoices', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Make invoices now</Button>}
            </section>
            <Tiles tiles={[
                { area: 'money', icon: ReceiptText, value: money(n.billed), label: 'Billed this month', note: `${n.count} ${n.count === 1 ? 'invoice' : 'invoices'}` },
                { area: 'day', icon: Hourglass, value: money(n.open), label: 'Still open' },
                { area: 'store', icon: CircleAlert, value: money(n.late), label: 'Late', note: 'After the last day to pay' },
                { area: 'centres', icon: Building2, value: String(n.billing), label: 'Centres that pay', note: `And ${n.shops} ${n.shops === 1 ? 'vendor' : 'vendors'}` },
            ]} />
            <Card title={onlyOpen ? 'Open invoices' : 'Newest invoices'} className="mt-4" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit(onlyOpen ? '/hq/invoices' : '/hq/invoices?open=1', { preserveScroll: true })}>{onlyOpen ? 'Show all' : 'Only open'}</Button>}>
                <List rows={invoices} id={(i) => i.id} caption="Invoices" empty={onlyOpen ? 'Nothing is open.' : 'No invoice yet. Open a centre and choose its first month.'} columns={[
                    { title: 'For', cell: (i) => <span><b className="font-head text-lg">{i.centre}</b>{i.vendor && <span className="block text-mute">Vendor</span>}</span> }, { title: 'Month', cell: (i) => i.month }, { title: 'Number', cell: (i) => i.number }, { title: 'Pay until', cell: (i) => day(i.due) },
                    { title: 'Open', right: true, cell: (i) => money(i.open) }, { title: 'State', cell: (i) => <InvoicePill state={i.state} /> },
                    { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/invoices/${i.id}`)} aria-label={`Open invoice ${i.number}`}>Open</Button> },
                ]} />
            </Card>
            <Card title="Vendors" note="They pay for their shop. We take nothing from what they sell" className="mt-4">
                <List rows={shops} id={(s) => s.id} caption="Vendors" empty="No shop is open yet." columns={[
                    { title: 'Vendor', cell: (s) => <span><b className="font-head text-lg">{s.name}</b><span className="block text-mute">{s.town}</span></span> }, { title: 'First invoice', cell: (s) => (s.billed_from ? day(s.billed_from) : 'Not billed') },
                    { title: '', right: true, cell: (s) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/invoices/vendors/${s.id}`)} aria-label={`Open the package of ${s.name}`}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Billed and paid" note="Per month" labels={months.labels} series={series} format={rand}><ColumnChart label="Billed and paid per month" labels={months.labels} series={series} format={rand} /></ChartCard>
                <Card title="Our company" note="Stands on every invoice"><div id="company" className="mt-1 scroll-mt-20">{frame.maySet ? <CompanyForm company={company} /> : company ? <p className="whitespace-pre-line"><Banknote aria-hidden className="mr-2 inline" size={20} />{company.name}</p> : <p>The super admin fills this in.</p>}</div></Card>
            </div>
        </HqShell>
    );
}
