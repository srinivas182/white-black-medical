import { vendorAll, vendorLeft, type FirstVendor } from '@bwm/domain/local-money';
import { VendorPoints } from '@/kit/firstvendor';
import { router } from '@inertiajs/react';
import { BadgeCheck, Building, ClipboardList, Clock, Eye, Package, Plus, ScrollText, Send, Store, Wallet } from 'lucide-react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { day } from '@/kit/money';
import { Welcome } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { leftWords, LicencePill, ProductState, VendorShell, type LicenceLine, type ProductLine, type VendorFrame } from '@/kit/VendorShell';
import { VendorLines, type VendorEvent } from '@/kit/VendorLines';

interface Props extends VendorFrame { canBuy: boolean; /** The first vendor of its country. */ first: FirstVendor | null; orders: { answer: number; send: number }; numbers: { open: number; waiting: number; all: number; views: number; back: number }; steps: Record<'company' | 'licence' | 'product' | 'sent' | 'answer', boolean>; days: { labels: string[]; values: number[] }; most: { name: string; value: number }[]; todo: ProductLine[]; licences: LicenceLine[]; log: VendorEvent[] }

export default function Home({ canBuy, first, orders, numbers: n, steps, days, most, todo, licences, log, ...frame }: Props) {
    const petals = [
        { icon: Building, area: 'setup', label: 'Company', done: steps.company }, { icon: ScrollText, area: 'money', label: 'Licence', done: steps.licence }, { icon: Package, area: 'centres', label: 'Product', done: steps.product },
        { icon: Send, area: 'store', label: 'Sent', done: steps.sent }, { icon: BadgeCheck, area: 'control', label: 'Our yes', done: steps.answer },
    ] as const;
    const stage = frame.shop.stage;
    const action = !steps.product ? { label: 'Add a product', icon: Plus, run: () => router.visit('/vendor/products/new') } : { label: 'My products', icon: Package, run: () => router.visit('/vendor/products') };
    const words = {
        new: ['We are checking your company', 'Use the time: add licences and products. They go in the store after our yes.'], active: [n.open === 0 ? 'Your shop is open, and still empty' : `${n.open} ${n.open === 1 ? 'product is' : 'products are'} in the store`, n.back > 0 ? `${n.back} need${n.back === 1 ? 's' : ''} a small correction.` : 'Centres can find you now.'],
        paused: ['Your shop is closed for now', frame.shop.reason ?? ''], refused: ['We cannot open your shop yet', frame.shop.reason ?? ''],
    }[stage] as [string, string];
    return (
        <VendorShell at="home" title="My shop" frame={frame}>
            <Welcome title={words[0]} text={words[1]} action={stage === 'refused' && frame.me.admin ? { label: 'Correct my company', icon: Building, run: () => router.visit('/vendor/company') } : action} flower={<Flower petals={[...petals]} value={`${petals.filter((p) => p.done).length} of 5`} caption="steps done" />} />
            <Tiles tiles={[
                { area: 'store', icon: Store, value: String(n.open), label: 'In the store', note: `Of ${n.all} products` },
                { area: 'day', icon: Clock, value: String(n.waiting), label: 'Being checked', note: n.waiting ? 'You get the answer here' : 'Nothing waits' },
                { area: 'centres', icon: Eye, value: String(n.views), label: 'Looks', note: 'By centres, last 30 days', trend: days.values },
                { area: 'support', icon: ScrollText, value: String(licences.length), label: 'Licences to renew', note: licences[0] ? leftWords(licences[0].left) : 'All are good' },
            ]} />
            {(orders.answer > 0 || orders.send > 0) && <Card area="day" title={orders.answer > 0 ? `${orders.answer} ${orders.answer === 1 ? 'order needs' : 'orders need'} your yes` : `${orders.send} ${orders.send === 1 ? 'order' : 'orders'} to send`} note="Answer in time. After that the centre can cancel free." className="mt-4"><Button icon={ClipboardList} className="max-sm:w-full" onClick={() => router.visit('/vendor/orders')}>Open the orders</Button></Card>}
            {!canBuy && stage !== 'refused' && <Card area="money" title="Say how centres pay you" note="Before that nobody can put your products in a basket." className="mt-4">{frame.me.admin ? <Button icon={Wallet} className="max-sm:w-full" onClick={() => router.visit('/vendor/money')}>Choose now</Button> : <p>An admin of your team has to do this.</p>}</Card>}
            {first && <Card area="store" title="You are the first vendor in your country" note={vendorLeft(first) ? `${vendorAll(first) - vendorLeft(first)} of ${vendorAll(first)} points are ready. HQ writes down your answers` : 'Everything is ready'} className="mt-4"><VendorPoints v={first} /></Card>}
            {(todo.length > 0 || licences.length > 0) && (
                <Card area="support" title="Please look at this" className="mt-4">
                    <ul className="grid gap-2.5">
                        {licences.map((l) => <li key={l.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5"><span className="min-w-52 flex-1"><b className="block font-head text-lg">{l.title}</b>{l.left < 0 ? 'Ended' : 'Ends'} on {day(l.ends)}. Products that need it {l.left < 0 ? 'are hidden' : 'are hidden after that day'}.</span><LicencePill state={l.state} /><Button quiet className="max-sm:w-full" onClick={() => router.visit('/vendor/licences')}>Add the new one</Button></li>)}
                        {todo.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5"><span className="min-w-52 flex-1"><b className="block font-head text-lg break-words">{p.name}</b>{p.reason ?? 'Centres do not see it, because a licence is missing or has ended.'}</span><ProductState p={p} /><Button quiet className="max-sm:w-full" aria-label={`Open ${p.name}`} onClick={() => router.visit(`/vendor/products/${p.id}`)}>Open</Button></li>)}
                    </ul>
                </Card>
            )}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Looks per day" note="How often centres opened your products. Who looked is not kept." labels={days.labels} series={[{ name: 'Looks', values: days.values }]}><ColumnChart label="Looks per day, last 14 days" labels={days.labels} series={[{ name: 'Looks', values: days.values }]} /></ChartCard>
                <Card title="Looked at most" note="Last 30 days">{most.length === 0 ? <p>Nobody has looked yet.</p> : <BarList rows={most} />}</Card>
            </div>
            <Card title="What happened" className="mt-4"><VendorLines log={log} /></Card>
        </VendorShell>
    );
}
