import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { InvoicePill, SumLines, type PackageOfVendor } from '@/kit/invoice';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Button, Card, Field } from '@/kit/ui';

export default function VendorPackage({ vendor: v, next: n, account, invoices, months, prices: _, ...frame }: HqFrame & PackageOfVendor & { vendor: { id: string; name: string; town: string; stage: string }; months: { day: string; title: string }[] }) {
    const terms = useForm({ from: account.billedFrom ?? '' });
    const known = !account.billedFrom || months.some((m) => m.day === account.billedFrom);
    return (
        <HqShell at="invoices" title={v.name} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">Package of a vendor</h2><p className="mt-1 text-lg">{v.stage === 'paused' ? 'The shop is closed for now. A closed shop gets no invoice.' : 'We take nothing from what this vendor sells.'}</p></div>
                <p><span className="block">Next month</span><b className="num text-3xl">{money(n.total)}</b><span className="block text-mute">{n.billed ? 'will be billed' : 'not billed yet'}</span></p>
            </section>
            {!account.address && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>The address is missing.</b> A tax invoice of more than {money(500_000)} needs it. The admin of the vendor types it in, under Our package.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="When do we bill?" note="As agreed with the vendor. The month in which a shop opens is free">
                    <form noValidate onSubmit={(e) => { e.preventDefault(); terms.put(`/hq/invoices/vendors/${v.id}`, { preserveScroll: true }); }} className="grid gap-4">
                        <Field label="First month with an invoice" htmlFor="from" error={terms.errors.from}><select id="from" value={terms.data.from} onChange={(e) => terms.setData('from', e.target.value)}><option value="">Not billed</option>{!known && <option value={account.billedFrom!}>{day(account.billedFrom!)}</option>}{months.map((m) => <option key={m.day} value={m.day}>{m.title}</option>)}</select></Field>
                        <Button type="submit" icon={Check} disabled={terms.processing}>Save</Button>
                    </form>
                </Card>
                <Card title="What it is made of" note="Counted on the day of the invoice"><SumLines lines={n.lines} total={n.total} /></Card>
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
