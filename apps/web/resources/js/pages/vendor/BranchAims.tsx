import { share, type BranchAimsPage } from '@bwm/domain/partners';
import { router } from '@inertiajs/react';
import { ArrowLeft, Banknote, CalendarDays, Pencil, Target, Truck } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, LineChart } from '@/kit/charts';
import { Few } from '@/kit/few';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Bar } from '@/kit/partners';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

const month = (d: string) => day(d).replace(/^\d+\s/, '');

export default function BranchAims({ page: p, mayWrite, ...frame }: VendorFrame & { page: BranchAimsPage; mayWrite: boolean }) {
    const [open, setOpen] = useState(false);
    const now = p.months.at(-1)!;
    const target = now.target ?? 0;
    const labels = p.months.map((m) => month(m.month).split(' ')[0]!);
    const series = [{ name: 'Orders that arrived', values: p.months.map((m) => m.orders) }];
    return (
        <VendorShell at="branches" title="Target and earnings" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/vendor/branches/${p.branch.id}`)}>{p.branch.name}</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{target === 0 ? `${now.orders} ${now.orders === 1 ? 'order has' : 'orders have'} arrived this month` : now.orders >= target ? 'The target is reached' : `${target - now.orders} more to the target`}</h2><p className="mt-1 max-w-[62ch] text-lg">The money goes between the shop and the branch. This page only counts.</p>{target > 0 && <Bar percent={share(now.orders, target)} />}</div>
                {mayWrite && !open && <Button icon={Pencil} className="min-h-14 max-sm:w-full" onClick={() => setOpen(true)}>Change what is agreed</Button>}</section>
            {open && <Few path={`/vendor/branches/${p.branch.id}/aims`} button="Save" onDone={() => setOpen(false)} words="Talk with the branch first. It sees this page. Months that are over do not change." boxes={[{ key: 'from', label: 'From which month?', unit: 'like 2027-03', first: p.first, most: 7 }, { key: 'target', label: 'Orders in a month', unit: '0: no target', most: 6 }, { key: 'fee', label: 'For each order that has arrived', most: 12 }]} />}
            <Tiles tiles={[{ area: 'centres', icon: Truck, value: String(now.orders), label: 'Arrived this month', note: `${p.waiting} on the way or waiting` }, { area: 'store', icon: Target, value: target > 0 ? String(target) : 'None', label: 'Target' }, { area: 'money', icon: Banknote, value: now.earned === null ? 'None' : money(now.earned), label: 'Earned this month' }, { area: 'day', icon: CalendarDays, value: String(p.left), label: 'Days left' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Orders that arrived" note="Last 6 months" first="Month" labels={labels} series={series}><LineChart labels={labels} series={series} target={target > 0 ? { value: target, name: 'Target' } : undefined} label={`Orders that arrived: ${p.months.map((m, i) => `${labels[i]} ${m.orders}`).join(', ')}.`} /></ChartCard>
                <Card area="money" title="By month" note="By the day the centre got it"><List rows={p.months.filter((m, i) => i === p.months.length - 1 || m.orders > 0 || m.target !== null).reverse()} id={(m) => m.month} caption="By month" empty="Nothing yet." columns={[{ title: 'Month', cell: (m) => <b>{month(m.month)}</b> }, { title: 'Orders', right: true, cell: (m) => (m.target ? `${m.orders} of ${m.target}` : m.orders) }, { title: 'Worth', right: true, cell: (m) => money(m.worth) }, { title: 'Earned', right: true, cell: (m) => (m.earned === null ? 'Not agreed' : <b>{money(m.earned)}</b>) }]} /></Card>
            </div>
            <Card area="setup" title="What was agreed" className="mt-4">{p.aims.length === 0 ? <p>Nothing yet. The shop writes it here.</p> : <ul className="grid gap-2">{p.aims.map((a) => <li key={a.id} className="border-b border-line pb-2 last:border-0"><b>From {month(a.from)}</b><span className="block">{a.target > 0 ? `${a.target} orders in a month` : 'No target'}, {money(a.fee)} for each order</span><span className="block text-mute">{a.by}</span></li>)}</ul>}</Card>
        </VendorShell>
    );
}
