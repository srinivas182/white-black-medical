import { land } from '@bwm/domain/place';
import { plain } from '@bwm/domain/place';
import { quoteWords, type VendorQuotes } from '@bwm/domain/quotes';
import { router, useForm } from '@inertiajs/react';
import { BadgePercent, Check, Eye, Hourglass, PencilLine, TrendingUp } from 'lucide-react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

export default function Quotes({ numbers: n, quotes, months, head, discount, maySetDiscount, ...frame }: VendorFrame & VendorQuotes) {
    const form = useForm({ percent: String(discount) });
    const first = quotes.find((q) => q.stage === 'check' && head && !q.mine) ?? quotes.filter((q) => q.stage === 'asked').at(-1);
    const share = n.closed === 0 ? null : Math.round((100 * n.won) / n.closed);
    return (
        <VendorShell at="quotes" title="Prices" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.check > 0 ? `${n.check} ${n.check === 1 ? 'price needs' : 'prices need'} your yes` : n.answer > 0 ? `${n.answer} ${n.answer === 1 ? 'centre asks' : 'centres ask'} for a price` : n.open > 0 ? `${n.open} with the centres` : 'Nobody asks now'}</h2><p className="mt-1 text-lg">{head ? 'A yes of the centre makes the order. We take no part of it.' : 'You see your own, and those that nobody has taken.'}</p></div>
                {first && <Button icon={PencilLine} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/vendor/quotes/${first.id}`)}>{first.stage === 'check' ? 'Look at it' : 'Write a price'}</Button>}
            </section>
            <Tiles tiles={[{ area: 'day', icon: PencilLine, value: String(n.answer), label: 'To write' }, { area: 'store', icon: Hourglass, value: String(n.open), label: 'The centre decides' }, { area: 'money', icon: Check, value: String(n.won), label: 'They said yes' }, { area: 'centres', icon: TrendingUp, value: share === null ? 'None' : `${share}%`, label: 'Of all answers a yes' }]} />
            <Card title="Prices" className="mt-4"><List rows={quotes} id={(q) => q.id} caption="Prices" empty="When a centre asks for a price, it stands here." columns={[
                { title: 'Centre', cell: (q) => <span><b className="font-head text-lg break-words">{q.centre}</b><span className="block text-mute">Number {q.number}, {q.at}</span></span> }, { title: 'What', cell: (q) => <span className="break-words">{q.need}</span> },
                { title: 'State', cell: (q) => <span className="flex flex-wrap gap-1.5"><Pill area={quoteWords[q.stage].area}>{quoteWords[q.stage].vendor}</Pill>{q.late && <Pill area="support">Late</Pill>}</span> }, { title: 'Who', cell: (q) => (q.owner ? (q.mine ? 'You' : q.owner.name) : <span className="text-mute">Nobody yet</span>) },
                { title: 'Price', cell: (q) => (q.version === 0 ? <span className="text-mute">Not written</span> : <span><b className="num">{money(q.total!)}</b>{q.stage === 'sent' && q.until && <span className="block text-mute">Until {day(q.until)}</span>}</span>) },
                { title: '', right: true, cell: (q) => <Button quiet icon={Eye} className="!min-h-11" aria-label={`Open price ${q.number}`} onClick={() => router.visit(`/vendor/quotes/${q.id}`)}>Open</Button> },
            ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {months.values.every((v) => v === 0) ? <Card title="Sold with a price of yours"><p>The chart starts with the first yes.</p></Card> : <ChartCard title="Sold with a price of yours" note="Last 6 months" first="Month" labels={months.labels} series={[{ name: 'Sold', values: months.values }]} format={money}><ColumnChart labels={months.labels} series={[{ name: 'Sold', values: months.values }]} label="Sold per month" format={money} axis={(v) => `${land().sign}${plain(Math.round(v / 100))}`} /></ChartCard>}
                {maySetDiscount && <Card area="setup" title="What a sales agent can give alone" note="More off than this needs a yes of head office. One product counts, not the sum"><form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.put('/vendor/quotes/discount', { preserveScroll: true }); }}><div className="min-w-40 flex-1"><Field label="Percent off" unit="0 to 90" htmlFor="percent" error={form.errors.percent}><input id="percent" inputMode="numeric" value={form.data.percent} onChange={(e) => form.setData('percent', e.target.value.replace(/\D/g, ''))} /></Field></div><Button type="submit" quiet icon={BadgePercent} disabled={form.processing}>Save</Button></form></Card>}
            </div>
        </VendorShell>
    );
}
