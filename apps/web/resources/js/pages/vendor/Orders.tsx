import type { OrderRow } from '@bwm/domain/order';
import { router } from '@inertiajs/react';
import { Check, Hourglass, RotateCcw, Send, TrendingUp } from 'lucide-react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { OrderPill, PayPill } from '@/kit/order';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Props extends VendorFrame { numbers: { answer: number; send: number; back: number; month: number }; orders: (OrderRow & { branch: string | null; branchBy: string | null })[]; branches: boolean; all: boolean; weeks: { labels: string[]; values: number[] }; most: { name: string; value: number }[] }

export default function Orders({ numbers: n, orders, branches, all, weeks, most, ...frame }: Props) {
    const todo = orders.filter((o) => o.todo);
    return (
        <VendorShell at="orders" title="Orders" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{todo.length === 0 ? 'Everything is done' : `${todo.length} ${todo.length === 1 ? 'order waits' : 'orders wait'} for you`}</h2><p className="mt-1 text-lg">{todo.length === 0 ? 'You get a message with each new order.' : 'Answer in time. After that the centre can cancel free.'}</p></div>
                {todo[0] && <Button icon={Check} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/vendor/orders/${todo[0]!.id}`)}>Open the first one</Button>}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.answer), label: 'Need your yes' }, { area: 'store', icon: Send, value: String(n.send), label: 'To send', note: 'You said yes' },
                { area: 'support', icon: RotateCcw, value: String(n.back), label: 'Come back', note: 'To answer or solve' }, { area: 'money', icon: TrendingUp, value: money(n.month), label: 'Sold this month', trend: weeks.values },
            ]} />
            <Card title="Orders" note={all ? 'The last 100' : 'What is open, and the last 30 days'} className="mt-4" action={<Button quiet className="!min-h-11" aria-pressed={all} onClick={() => router.get('/vendor/orders', all ? {} : { all: 1 }, { preserveScroll: true })}>{all ? 'Only new ones' : 'Show all'}</Button>}><List rows={orders} id={(o) => o.id} caption="Orders" empty="No orders yet." columns={[
                { title: 'Order', cell: (o) => <span><b className="font-head text-lg">{o.centre}</b><span className="block text-mute">Number {o.number}, {o.at}</span></span> },
                ...(branches && !frame.me.branch ? [{ title: 'Branch', cell: (o: Props['orders'][number]) => <span className="break-words">{o.branch ?? 'Head office'}{o.branchBy && <span className="block text-mute">until {o.branchBy}</span>}</span> }] : []),
                { title: 'State', cell: (o) => <span className="flex flex-wrap gap-1.5"><OrderPill o={o} /><PayPill o={o} /></span> }, { title: 'For you', cell: (o) => (o.todo ? <Pill area="support">{o.todo}</Pill> : <span className="text-mute">Nothing</span>) },
                { title: 'Total', right: true, cell: (o) => <b className="num">{money(o.total)}</b> }, { title: '', right: true, cell: (o) => <Button quiet className="!min-h-11" aria-label={`Open order ${o.number}`} onClick={() => router.visit(`/vendor/orders/${o.id}`)}>Open</Button> },
            ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {weeks.values.every((v) => v === 0) ? <Card title="Sold per week"><p>Nothing was sold yet. The chart starts with your first order.</p></Card> : <ChartCard title="Sold per week" note="Orders that you said yes to, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Sold', values: weeks.values }]} format={money}><ColumnChart label="Sold per week" labels={weeks.labels} series={[{ name: 'Sold', values: weeks.values }]} format={money} /></ChartCard>}
                <Card title="Sold most" note="Pieces, last 8 weeks">{most.length === 0 ? <p>Nothing was sold yet.</p> : <BarList rows={most} />}</Card>
            </div>
        </VendorShell>
    );
}
