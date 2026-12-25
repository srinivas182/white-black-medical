import type { Area } from '@bwm/design';
import { reasonTitle, type ReturnReason } from '@bwm/domain/order';
import { groupTitle } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { BadgeCheck, Hourglass, Pause, ScrollText, Search, SearchCheck, Store as StoreIcon, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Photo } from '@/kit/store';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { leftWords, type VendorStage } from '@/kit/VendorShell';

export interface VendorRow { id: string; number: number; name: string; town: string; stage: VendorStage; asked: string }
interface LicenceRow { id: string; title: string; number: string; ends: string; left: number; vendor: { id: string; name: string } }
interface Props extends HqFrame {
    find: string; numbers: { vendors: number; waiting: number; products: number; ending: number }; asking: (VendorRow & { checks: number })[]; licences: LicenceRow[];
    products: { id: string; number: number; name: string; photo: string | null; vendor: string; group: string; change: boolean; sent: string }[]; ending: LicenceRow[]; vendors: (VendorRow & { products: number })[]; groups: { name: string; value: number }[]; weeks: { labels: string[]; values: number[] };
    buying: { orders: { month: number; late: number; ended: number }; disputes: { id: string; order: number; centre: string; vendor: string; reason: ReturnReason; amount: number; since: string }[]; slow: { id: string; name: string; orders: number }[] };
}
const stages: Record<VendorStage, [Area, LucideIcon, string]> = { new: ['store', SearchCheck, 'Being checked'], active: ['money', BadgeCheck, 'Open'], paused: ['day', Pause, 'Closed for now'], refused: ['control', X, 'Refused'] };
export function VendorPill({ stage }: { stage: VendorStage }) { const [area, icon, words] = stages[stage]; return <Pill area={area} icon={icon}>{words}</Pill>; }

export default function Store({ find, numbers: n, asking, licences, products, ending, vendors, groups, weeks, buying, ...frame }: Props) {
    const [typed, setTyped] = useState(find);
    const first = asking[0] ? `/hq/store/vendors/${asking[0].id}` : licences[0] ? `/hq/store/vendors/${licences[0].vendor.id}` : products[0] ? `/hq/store/products/${products[0].id}` : null;
    const open = (path: string, label: string) => <Button quiet className="!min-h-11" aria-label={label} onClick={() => router.visit(path)}>Open</Button>;
    return (
        <HqShell at="store" title="Store" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.waiting === 0 ? 'Everything is answered' : `${n.waiting} ${n.waiting === 1 ? 'thing waits' : 'things wait'} for your answer`}</h2><p className="mt-1 text-lg">{n.waiting === 0 ? 'New vendors ask on the page Sell to medical centres.' : 'First the vendor, then its licences, then its products.'}</p></div>
                {first ? <Button icon={SearchCheck} className="min-h-14 max-sm:w-full" onClick={() => router.visit(first)}>Open the first one</Button> : <Button icon={StoreIcon} className="min-h-14 max-sm:w-full" onClick={() => window.open('/sell', '_blank', 'noopener')}>See the page</Button>}
            </section>
            <Tiles tiles={[
                { area: 'store', icon: Hourglass, value: String(n.waiting), label: 'Waiting', note: `${asking.length} vendors, ${licences.length} licences, ${products.length} products` }, { area: 'centres', icon: StoreIcon, value: String(n.vendors), label: 'Open shops' },
                { area: 'money', icon: BadgeCheck, value: String(n.products), label: 'Products', note: 'Centres see them now' }, { area: 'support', icon: ScrollText, value: String(n.ending), label: 'Licences end', note: 'Ended, or within 60 days' },
            ]} />
            {buying.disputes.length > 0 && <Card area="setup" title="Centres ask us to decide" note="Only these orders can be opened by HQ." className="mt-4"><List rows={buying.disputes} id={(d) => d.id} caption="Centres ask us to decide" empty="" columns={[
                { title: 'Order', cell: (d) => <span><b className="font-head text-lg">{d.centre}</b><span className="block text-mute">and {d.vendor}, order {d.order}</span></span> }, { title: 'What', cell: (d) => reasonTitle(d.reason) }, { title: 'Worth', right: true, cell: (d) => <b className="num">{money(d.amount)}</b> }, { title: 'Since', cell: (d) => d.since }, { title: '', right: true, cell: (d) => open(`/hq/store/disputes/${d.id}`, `Decide about order ${d.order}`) },
            ]} /></Card>}
            {asking.length > 0 && <Card title="Vendors who ask" className="mt-4"><List rows={asking} id={(v) => v.id} caption="Vendors who ask" empty="" columns={[
                { title: 'Vendor', cell: (v) => <span><b className="font-head text-lg">{v.name}</b><span className="block text-mute">{v.town}</span></span> }, { title: 'Asked', cell: (v) => v.asked }, { title: 'Checks', cell: (v) => `${v.checks} of 3` }, { title: '', right: true, cell: (v) => open(`/hq/store/vendors/${v.id}`, `Open ${v.name}`) },
            ]} /></Card>}
            {licences.length > 0 && <Card title="Licences to look up" className="mt-4"><List rows={licences} id={(l) => l.id} caption="Licences to look up" empty="" columns={[
                { title: 'Vendor', cell: (l) => <b className="font-head text-lg">{l.vendor.name}</b> }, { title: 'Licence', cell: (l) => <span>{l.title}<span className="block text-mute">Number {l.number}</span></span> }, { title: 'Last day', cell: (l) => day(l.ends) }, { title: '', right: true, cell: (l) => open(`/hq/store/vendors/${l.vendor.id}`, `Look up licence ${l.number} of ${l.vendor.name}`) },
            ]} /></Card>}
            {products.length > 0 && <Card title="Products to read" note="The one that waits longest is first" className="mt-4"><List rows={products} id={(p) => p.id} caption="Products to read" empty="" columns={[
                { title: 'Product', cell: (p) => <span className="flex min-w-0 items-center gap-3"><Photo src={p.photo} alt="" group={p.group} className="size-14 shrink-0 rounded-xl !object-cover" /><span className="min-w-0"><b className="font-head text-lg break-words">{p.name}</b><span className="block text-mute">{groupTitle(p.group)}</span></span></span> },
                { title: 'Vendor', cell: (p) => p.vendor }, { title: 'What', cell: (p) => <Pill area={p.change ? 'setup' : 'store'}>{p.change ? 'A change' : 'New'}</Pill> }, { title: 'Sent', cell: (p) => p.sent }, { title: '', right: true, cell: (p) => open(`/hq/store/products/${p.id}`, `Read ${p.name} of ${p.vendor}`) },
            ]} /></Card>}
            {ending.length > 0 && <Card area="support" title="Licences that end" note="The vendor gets reminders. The day after the last day, the products are hidden by themselves." className="mt-4"><List rows={ending} id={(l) => l.id} caption="Licences that end" empty="" columns={[
                { title: 'Vendor', cell: (l) => <b className="font-head text-lg">{l.vendor.name}</b> }, { title: 'Licence', cell: (l) => l.title }, { title: 'Last day', cell: (l) => day(l.ends) }, { title: 'Left', cell: (l) => <Pill area={l.left <= 7 ? 'support' : 'day'}>{leftWords(l.left)}</Pill> }, { title: '', right: true, cell: (l) => open(`/hq/store/vendors/${l.vendor.id}`, `Open ${l.vendor.name}`) },
            ]} /></Card>}
            <Card title="Orders in the last 30 days" note="Numbers only. Who buys what stays between centre and vendor." className="mt-4"><p className="flex flex-wrap gap-x-6 gap-y-1 text-lg"><span><b className="num text-2xl">{buying.orders.month}</b> ordered</span><span><b className="num text-2xl">{buying.orders.late}</b> wait too long for an answer</span><span><b className="num text-2xl">{buying.orders.ended}</b> cancelled or refused</span></p>{buying.slow.length > 0 && <div className="mt-3 border-t border-line pt-3"><b>Call these vendors. Centres wait for them.</b><ul className="mt-2 flex flex-wrap gap-2.5">{buying.slow.map((v) => <li key={v.id}><Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/store/vendors/${v.id}`)}>{v.name}, {v.orders}</Button></li>)}</ul></div>}</Card>
            <Card title="Vendors" className="mt-4">
                <form className="mb-4 flex max-w-xl items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); router.get('/hq/store', typed ? { find: typed } : {}, { preserveScroll: true, preserveState: true }); }}><div className="flex-1"><label htmlFor="find">Name or company number</label><input id="find" type="search" value={typed} onChange={(e) => setTyped(e.target.value)} /></div><Button type="submit" quiet icon={Search}>Find</Button></form>
                <List rows={vendors} id={(v) => v.id} caption="Vendors" empty={find ? 'Nobody found.' : 'No vendors yet.'} columns={[
                    { title: 'Vendor', cell: (v) => <span><b className="font-head text-lg">{v.name}</b><span className="block text-mute">{v.town}</span></span> }, { title: 'In the store', right: true, cell: (v) => v.products }, { title: 'State', cell: (v) => <VendorPill stage={v.stage} /> }, { title: '', right: true, cell: (v) => open(`/hq/store/vendors/${v.id}`, `Open vendor ${v.name}`) },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="New in the store" note="Products per week, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Products', values: weeks.values }]}><ColumnChart label="New products per week" labels={weeks.labels} series={[{ name: 'Products', values: weeks.values }]} /></ChartCard>
                <Card title="What is in the store" note="Products per group. An empty group is a vendor we still need."><BarList rows={groups} /></Card>
            </div>
        </HqShell>
    );
}
