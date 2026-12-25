import type { OfferFile, OrderRow } from '@bwm/domain/order';
import { router } from '@inertiajs/react';
import { Check, Clock, Hourglass, Phone, Repeat2, Timer, Truck } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { OrderPill } from '@/kit/order';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

interface Row extends OrderRow { days: number; phone: string; branch: string | null; offer: { vendor: string; stage: OfferFile['stage'] } | null }
interface Props extends HqFrame { orders: Row[]; numbers: { answer: number; goods: number; inTime: number | null; offers: number; taken: number }; weeks: { labels: string[]; values: number[] }; slow: { name: string; value: number }[] }
const offers: Record<OfferFile['stage'], string> = { open: 'Centre decides', taken: 'Taken', no: 'Centre said no', ended: 'Offer is over' };

export default function Late({ orders, numbers: n, weeks, slow, ...frame }: Props) {
    const [only, setOnly] = useState<'all' | 'answer' | 'goods'>('all');
    const rows = orders.filter((o) => only === 'all' || (o.stage === 'sent') === (only === 'answer'));
    const first = orders.find((o) => o.offer?.stage !== 'open');
    return (
        <HqShell at="late" title="Late orders" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{orders.length === 0 ? 'No order is late' : `${orders.length} ${orders.length === 1 ? 'order is' : 'orders are'} late`}</h2><p className="mt-1 text-lg">{orders.length === 0 ? 'Orders that are in time do not stand here.' : 'Call first. Then give it to another branch, or find another vendor.'}</p></div>
                {first && <Button icon={Truck} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/hq/late/${first.id}`)}>Open the oldest</Button>}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.answer), label: 'No answer' }, { area: 'support', icon: Truck, value: String(n.goods), label: 'Goods are late' },
                { area: 'money', icon: Timer, value: n.inTime === null ? 'None' : `${n.inTime}%`, label: 'Answered in time', note: 'Last 8 weeks' }, { area: 'centres', icon: Repeat2, value: `${n.taken} of ${n.offers}`, label: 'Offers taken', note: 'Last 30 days' },
            ]} />
            <Card title="Orders" note="Without address and contact. That you open one is written down." className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-4 flex flex-wrap gap-2">{([['all', 'All'], ['answer', 'No answer'], ['goods', 'Goods are late']] as const).map(([k, title]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{title}</button>)}</div>
                <List rows={rows} id={(o) => o.id} caption="Late orders" empty="Nothing here. Good." columns={[
                    { title: 'Order', cell: (o) => <span><b className="font-head text-lg break-words">{o.vendor}</b><span className="block text-mute break-words">Number {o.number}, for {o.centre}{o.branch && `, with ${o.branch}`}</span></span> },
                    { title: 'Late', cell: (o) => <span className="flex flex-wrap gap-1.5"><Pill area={o.days > 2 ? 'support' : 'day'} icon={Clock}>{o.days === 0 ? 'Since today' : `${o.days} ${o.days === 1 ? 'day' : 'days'}`}</Pill><OrderPill o={o} />{o.offer && <Pill area="centres" icon={o.offer.stage === 'taken' ? Check : Repeat2}>{offers[o.offer.stage]}</Pill>}</span> },
                    { title: 'Total', right: true, cell: (o) => <b className="num">{money(o.total)}</b> },
                    { title: '', right: true, cell: (o) => <span className="flex flex-wrap justify-end gap-2"><a href={`tel:${o.phone}`} aria-label={`Call ${o.vendor}`} className="inline-flex min-h-11 items-center gap-2 rounded-2xl border-[1.5px] border-line px-4 font-head font-bold"><Phone size={18} aria-hidden />Call</a><Button quiet className="!min-h-11" aria-label={`Open order ${o.number}`} onClick={() => router.visit(`/hq/late/${o.id}`)}>Open</Button></span> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {weeks.values.every((v) => v === 0) ? <Card title="Late answers per week"><p>None in the last 8 weeks.</p></Card> : <ChartCard title="Late answers per week" note="By the week of the order" first="Week of" labels={weeks.labels} series={[{ name: 'Late', values: weeks.values }]}><ColumnChart label="Late answers per week" labels={weeks.labels} series={[{ name: 'Late', values: weeks.values }]} /></ChartCard>}
                <Card title="Who is late now" note="Orders per vendor">{slow.length === 0 ? <p>Nobody.</p> : <BarList rows={slow} />}</Card>
            </div>
        </HqShell>
    );
}
