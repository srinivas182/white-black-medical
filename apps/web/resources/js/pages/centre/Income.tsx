import { router } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, Banknote, Hourglass, Landmark, Minus, Printer, ReceiptText, Stethoscope } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

interface Pair { now: number; before: number; percent: number | null }
interface Row { name: string; value: number; note?: string }
type Period = 'day' | 'week' | 'month';
interface Props extends CentreFrame {
    period: Period; before: string; from: string; to: string; received: Pair; billed: Pair; visits: Pair; ways: Row[]; doctors: Row[]; services: Row[];
    line: { labels: string[]; now: number[]; before: number[] | null };
    open: { total: number; count: number; ages: Row[]; payers: Row[]; oldest: { id: string; number: number; patient: string; day: string; days: number; open: number }[] };
}
const periods: Record<Period, string> = { day: 'Today', week: 'This week', month: 'This month' };
const rand = (v: number) => money(Math.round(v * 100));

/** Words, an arrow and a number: never only a colour. */
function Compared({ pair, words, format = money }: { pair: Pair; words: string; format?: (n: number) => string }) {
    const up = pair.now > pair.before;
    const Icon = pair.now === pair.before ? Minus : up ? ArrowUpRight : ArrowDownRight;
    return <span className="inline-flex flex-wrap items-center gap-x-1.5"><Icon size={20} aria-hidden className="shrink-0" />{pair.now === pair.before ? 'The same' : `${format(Math.abs(pair.now - pair.before))} ${up ? 'more' : 'less'}`}{pair.percent !== null && pair.percent !== 0 && ` (${Math.abs(pair.percent)}%)`}. {words}: {format(pair.before)}</span>;
}

export default function Income({ period, before, from, to, received, billed, visits, ways, doctors, services, line, open, ...frame }: Props) {
    const series = [{ name: periods[period === 'day' ? 'week' : period], values: line.now.map((v) => v / 100) }, ...(line.before ? [{ name: before, values: line.before.map((v) => v / 100) }] : [])];
    const count = (n: number) => String(n);
    return (
        <CentreShell at="income" title="Income" frame={frame}>
            <div role="group" aria-label="Which days?" className="mb-4 flex flex-wrap gap-2">{(Object.keys(periods) as Period[]).map((p) => <button key={p} type="button" aria-pressed={p === period} onClick={() => router.get('/centre/income', { period: p }, { preserveScroll: true })} className={`min-h-12 rounded-full border-2 px-5 font-semibold ${p === period ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{periods[p]}</button>)}</div>
            <section className="hero flex flex-wrap items-center gap-5 rounded-3xl p-5 lg:p-8">
                <div className="min-w-60 flex-1">
                    <p className="text-lg">Received, {from === to ? day(from) : `${day(from)} to ${day(to)}`}</p>
                    <h2 className="num text-5xl lg:text-7xl">{money(received.now)}</h2>
                    <p className="mt-2 text-lg"><Compared pair={received} words={before} /></p>
                </div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto"><Button quiet icon={Landmark} onClick={() => router.visit('/centre/safe')}>Safe and bank</Button><Button quiet icon={Printer} onClick={() => router.visit('/centre/cash/paper')}>Print the day</Button></div>
            </section>
            <Tiles tiles={[
                { area: 'money', icon: Banknote, value: money(open.payers[1]?.value ?? 0), label: 'Medical aids owe', note: 'Of all days' },
                { area: 'day', icon: ReceiptText, value: money(billed.now), label: 'Billed', note: `${before}: ${money(billed.before)}` },
                { area: 'support', icon: Stethoscope, value: count(visits.now), label: 'Visits done', note: `${before}: ${visits.before}` },
                { area: 'store', icon: Hourglass, value: money(open.total), label: 'Still open', note: `${open.count} ${open.count === 1 ? 'bill' : 'bills'}, all days` },
            ]} />
            <ChartCard className="mt-4" title={line.before ? 'Received so far' : 'Received per day'} note={line.before ? 'Added up day by day' : 'Last 7 days'} labels={line.labels} series={series} format={rand}>
                {line.before ? <LineChart label="Received so far, next to the days before" labels={line.labels} series={series} format={rand} /> : <ColumnChart label="Received per day" labels={line.labels} series={series} format={rand} />}
            </ChartCard>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-3">
                <Card title="How it came in" note="Received"><BarList rows={ways} format={money} /></Card>
                <Card title="By doctor" note="Received, by the doctor on the bill">{doctors.length ? <BarList rows={doctors} format={money} /> : <p>Nothing received in these days.</p>}</Card>
                <Card title="By service" note="Billed">{services.length ? <BarList rows={services} format={money} /> : <p>Nothing billed in these days.</p>}</Card>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.5fr]">
                <Card title="How old are open bills?" note="Of all days">{open.count === 0 ? <p>Everything is paid. Well done.</p> : <><BarList rows={open.ages} format={money} /><dl className="mt-5 grid gap-2 border-t border-line pt-4">{open.payers.map((p) => <div key={p.name} className="flex justify-between gap-4"><dt>Open at {p.name.toLowerCase()}</dt><dd className="font-semibold tabular-nums">{money(p.value)}</dd></div>)}</dl></>}</Card>
                <Card title="Ask about these first" note="The oldest open bills" action={open.count > 5 ? <Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit('/centre/bills?open=1')}>All open</Button> : undefined}>
                    {open.oldest.length === 0 && <p>No open bills.</p>}
                    <ul className="grid gap-2">{open.oldest.map((b) => <li key={b.id}><button type="button" onClick={() => router.visit(`/centre/bills/${b.id}`)} aria-label={`Open bill ${b.number} of ${b.patient}`} className="flex min-h-14 w-full items-center gap-4 rounded-2xl border-[1.5px] border-line px-3.5 py-2 text-left hover:border-k-light"><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{b.patient}</b><span className="text-mute">Bill {b.number}, {b.days} {b.days === 1 ? 'day' : 'days'} old</span></span><b className="num text-lg">{money(b.open)}</b></button></li>)}</ul>
                </Card>
            </div>
            <p className="mt-5 text-mute">Received and billed are different: a bill of today can be paid next month. Cancelled bills and money given back are taken out. This page helps you run the centre. It is not a statement for the tax office.</p>
        </CentreShell>
    );
}
