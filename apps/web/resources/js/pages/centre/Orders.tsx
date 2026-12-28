import { land } from '@bwm/domain/place';
import type { OrdersPage } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Check, Hourglass, Store, TrendingUp, Truck } from 'lucide-react';
import { BuyBar } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { OrderPill, PayPill } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

export default function Orders({ numbers: n, requests, orders, months, vendors, all, limit, basket, ...frame }: CentreFrame & OrdersPage) {
    const form = useForm({ limit: limit === null ? '' : String(limit / 100) });
    const todo = orders.filter((o) => o.todo);
    const answer = requests.filter((r) => r.mayAnswer);
    const first = answer[0] ? `/centre/store/requests/${answer[0].id}` : todo[0] ? `/centre/store/orders/${todo[0].id}` : null;
    const waiting = answer.length + todo.length;
    return (
        <CentreShell at="store" title="Orders" frame={frame}>
            <BuyBar count={basket} inOrders><Button quiet icon={Store} onClick={() => router.visit('/centre/store')}>Store</Button></BuyBar>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{waiting === 0 ? 'Nothing waits for you' : `${waiting} ${waiting === 1 ? 'thing waits' : 'things wait'} for you`}</h2><p className="mt-1 text-lg">{waiting === 0 ? 'You get a message when a vendor answers.' : 'First the yes or no, then what is late or to pay.'}</p></div>
                {first && <Button icon={Check} className="min-h-14 max-sm:w-full" onClick={() => router.visit(first)}>Open the first one</Button>}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.asked), label: 'Waiting for a yes', note: 'Inside your centre' }, { area: 'store', icon: Truck, value: String(n.running), label: 'On their way', note: 'Ordered, not here yet' },
                { area: 'support', icon: Banknote, value: money(n.toPay), label: 'To pay', note: 'Straight to the vendors' }, { area: 'money', icon: TrendingUp, value: money(n.month), label: 'Bought this month', trend: months.values },
            ]} />
            {requests.length > 0 && <Card area="day" title="Asked to buy" className="mt-4"><List rows={requests} id={(r) => r.id} caption="Asked to buy" empty="" columns={[
                { title: 'Who', cell: (r) => <span><b className="font-head text-lg">{r.asker}</b><span className="block text-mute">{r.at}</span></span> }, { title: 'Why', cell: (r) => <span className="break-words">{r.why || 'Not said'}</span> }, { title: 'Total', right: true, cell: (r) => <b className="num">{money(r.total)}</b> },
                { title: '', right: true, cell: (r) => <Button quiet={!r.mayAnswer} className="!min-h-11" aria-label={`${r.mayAnswer ? 'Answer' : 'Open'} the request of ${r.asker}, ${money(r.total)}`} onClick={() => router.visit(`/centre/store/requests/${r.id}`)}>{r.mayAnswer ? 'Answer' : 'Open'}</Button> },
            ]} /></Card>}
            <Card title="Orders" note={all ? 'The last 100' : 'What is open, and the last 30 days'} className="mt-4" action={<Button quiet className="!min-h-11" aria-pressed={all} onClick={() => router.get('/centre/store/orders', all ? {} : { all: 1 }, { preserveScroll: true })}>{all ? 'Only new ones' : 'Show all'}</Button>}><List rows={orders} id={(o) => o.id} caption="Orders" empty="No orders yet. Open the store and put something in the basket." columns={[
                { title: 'Order', cell: (o) => <span><b className="font-head text-lg">{o.vendor}</b><span className="block text-mute">Number {o.number}, {o.at}</span></span> },
                { title: 'State', cell: (o) => <span className="flex flex-wrap gap-1.5"><OrderPill o={o} /><PayPill o={o} /></span> }, { title: 'For you', cell: (o) => (o.todo ? <Pill area="support">{o.todo}</Pill> : <span className="text-mute">Nothing</span>) },
                { title: 'Total', right: true, cell: (o) => <b className="num">{money(o.total)}</b> }, { title: '', right: true, cell: (o) => <Button quiet className="!min-h-11" aria-label={`Open order ${o.number}`} onClick={() => router.visit(`/centre/store/orders/${o.id}`)}>Open</Button> },
            ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {months.values.every((v) => v === 0) ? <Card title="Bought per month"><p>Nothing was bought yet. The chart starts with your first order.</p></Card> : <ChartCard title="Bought per month" note="Without cancelled orders" first="Month" labels={months.labels} series={[{ name: 'Bought', values: months.values }]} format={money}><ColumnChart label="Bought per month" labels={months.labels} series={[{ name: 'Bought', values: months.values }]} format={money} /></ChartCard>}
                <Card title="Where the money goes" note="Last 6 months">{vendors.length === 0 ? <p>Nothing was bought yet.</p> : <BarList rows={vendors} format={money} />}</Card>
            </div>
            {limit !== null && <Card area="setup" title="What your practice manager can buy alone" note="More than this needs your yes. R0 means that you say yes to everything." className="mt-4"><form noValidate className="flex max-w-md flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); form.put('/centre/store/limit', { preserveScroll: true }); }}><div className="min-w-40 flex-1"><Field label="Up to" unit={`${land().moneyName}, each time`} htmlFor="limit" error={form.errors.limit}><input id="limit" inputMode="decimal" autoComplete="off" value={form.data.limit} onChange={(e) => { form.setData('limit', e.target.value); form.clearErrors(); }} /></Field></div><Button type="submit" quiet icon={Check} disabled={form.processing}>Save</Button></form></Card>}
        </CentreShell>
    );
}
