import type { Aim } from '@bwm/domain/vendor-plan';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleAlert, HandCoins, Hourglass, ReceiptText, Tag } from 'lucide-react';
import { Aims } from '@/kit/aims';
import { InvoicePill, SumLines, type PackageOfVendor } from '@/kit/invoice';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

export default function Package({ next: n, account, invoices, prices, aims, ...frame }: VendorFrame & PackageOfVendor & { aims: Aim[] }) {
    const form = useForm({ address: account.address });
    const open = invoices.filter((i) => i.open > 0);
    const late = open.filter((i) => i.state === 'late');
    const sum = (list: typeof invoices) => list.reduce((s, i) => s + i.open, 0);
    const first = late.at(-1) ?? open.at(-1);
    return (
        <VendorShell at="package" title="Our package" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{late.length ? `Please pay ${money(sum(late))}` : open.length ? `${money(sum(open))} to pay until ${day(open.at(-1)!.due)}` : 'All is paid'}</h2><p className="mt-1 text-lg">{late.length ? 'It is late. Does something not fit? Ask us in Help. Your orders go on.' : 'You pay for the shop, and nothing from what you sell. Centres pay straight to your account.'}</p></div>
                {first && <Button icon={ReceiptText} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/vendor/package/invoices/${first.id}`)}>Open the invoice</Button>}
            </section>
            <Tiles tiles={[
                { area: 'store', icon: Tag, value: money(n.total), label: 'Next month', note: n.billed ? 'With VAT' : 'Not billed yet' }, { area: 'day', icon: Hourglass, value: money(sum(open)), label: 'Still open' },
                { area: 'support', icon: CircleAlert, value: money(sum(late)), label: 'Late' }, { area: 'money', icon: HandCoins, value: money(0), label: 'We take from your sales', note: 'No commission' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="How your orders go" note="Your newest 50 orders. The dark line is the aim. Only you and HQ see this"><Aims aims={aims} /></Card>
                <div className="grid gap-4">
                    <Card title="What next month is made of" note={account.billedFrom ? `First invoice: ${day(account.billedFrom)}` : 'We agree with you from which month you pay'}><SumLines lines={n.lines} total={n.total} /></Card>
                    <Card title="Prices" note="Per month, with VAT. We tell you 30 days before a price goes up"><ul className="grid gap-3">{prices.map((p) => <li key={p.title} className="border-b border-line pb-3 last:border-0 last:pb-0"><span className="flex justify-between gap-4"><b>{p.title}</b><span className="tabular-nums">{money(p.cents)}</span></span><span className="block text-mute">{p.what}</span>{p.next && <span className="block">{money(p.next.cents)} from {day(p.next.from)}</span>}</li>)}</ul></Card>
                </div>
            </div>
            <Card title="Invoices" className="mt-4">
                <List rows={invoices} id={(i) => i.id} caption="Invoices" empty="No invoice yet." columns={[
                    { title: 'Month', cell: (i) => <b className="font-head text-lg">{i.month}</b> }, { title: 'Number', cell: (i) => i.number }, { title: 'Pay until', cell: (i) => day(i.due) }, { title: 'Total', right: true, cell: (i) => money(i.total) }, { title: 'State', cell: (i) => <InvoicePill state={i.state} /> },
                    { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/vendor/package/invoices/${i.id}`)} aria-label={`Open invoice ${i.number}`}>Open</Button> },
                ]} />
            </Card>
            <Card title="On our invoices to you" note={`${account.name}${account.vat ? `, VAT number ${account.vat}` : ''}. Name and numbers change under Company`} className="mt-4 lg:max-w-3xl">
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/vendor/package', { preserveScroll: true }); }}>
                    <Field label="Address" htmlFor="address" error={form.errors.address}><textarea id="address" rows={3} maxLength={300} value={form.data.address} onChange={(e) => { form.setData('address', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Save the address</Button>
                </form>
            </Card>
        </VendorShell>
    );
}
