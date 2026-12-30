import { dayState, keeps, moneyHero, percent, type CentreWayRow, type LocalMoneyPage } from '@bwm/domain/local-money';
import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Hand, ListChecks, Percent, Smartphone, Tag, Wallet } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Ask({ w, onDone }: { w: CentreWayRow; onDone: () => void }) {
    const form = useForm({ number: '', name: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/local-money/${w.id}/number`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={w.numberName} unit={`for example ${w.numberHint}`} htmlFor="w-number" error={form.errors.number}><input id="w-number" maxLength={40} autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field>
            <Field label="In whose name is it?" unit="as patients see it when they pay" htmlFor="w-name" error={form.errors.name}><input id="w-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            {w.now && <p>Another number needs a yes by somebody else, and 24 hours. Until then the old one goes on.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save my number</Button></div>
        </form>
    );
}

function Compare({ w, d, onDone }: { w: CentreWayRow; d: CentreWayRow['days'][number]; onDone: () => void }) {
    const form = useForm({ day: d.day, there: '', words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/local-money/${w.id}/days`, { preserveScroll: true, onSuccess: () => onDone() }); }}>
            <Field label={`What does the list of ${w.title} show for this day?`} unit={land().moneyName} htmlFor="d-there" error={form.errors.there}><input id="d-there" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.there} onChange={(e) => { form.setData('there', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="Words" unit="needed when it is not the same" htmlFor="d-words" error={form.errors.words}><input id="d-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Compare</Button></div>
        </form>
    );
}

function Way({ w, p }: { w: CentreWayRow; p: LocalMoneyPage }) {
    const [open, setOpen] = useState('');
    const [busy, setBusy] = useState(false);
    const answer = (id: string, step: 'yes' | 'stop') => router.post(`/centre/local-money/numbers/${id}/${step}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setOpen(''); } });
    return (
        <Card area="day" title={w.title} note={w.now ? 'Stands on your bills' : 'Not on your bills yet'}>
            {w.now && <p className="break-words"><span className="block text-mute">{w.numberName}</span><b className="num text-3xl">{w.now.number}</b><span className="block">{w.now.name}</span></p>}
            {w.coming && <section className="mt-3 rounded-2xl border-[1.5px] border-k p-3.5" aria-label={`New number for ${w.title}`}><b className="font-head text-lg break-words">New: {w.coming.number}, {w.coming.name}</b><p>{w.coming.asker} asked for it. {w.coming.starts ? `It starts on ${w.coming.starts}.` : 'It starts 24 hours after a yes by somebody else.'}</p>
                {w.coming.mayAgree && <p className="mt-2 font-semibold">Call {w.coming.asker} before you say yes. Do not trust a message only.</p>}
                {(p.maySet || p.mayAgree) && <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Hand} className={small} disabled={busy} aria-label={`Stop the new number for ${w.title}`} onClick={() => answer(w.coming!.id, 'stop')}>Stop it</Button>{w.coming.mayAgree && <Button icon={Check} className={small} disabled={busy} aria-label={`Yes to the new number for ${w.title}`} onClick={() => answer(w.coming!.id, 'yes')}>Yes, I know about it</Button>}</div>}</section>}
            {open === 'number' ? <Ask w={w} onDone={() => setOpen('')} /> : open === 'end' ? <div className="mt-3 rounded-2xl bg-k-tint p-3.5"><p>Patients do not see your number any more. To use one again, somebody else has to say yes.</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen('')}>Keep it</Button><Button disabled={busy} onClick={() => answer(w.now!.id, 'stop')}>Take it off the bills</Button></div></div>
                : p.maySet && <div className="mt-3 flex flex-wrap gap-2">{!w.coming && <Button quiet={!!w.now} icon={Smartphone} className={small} aria-label={`${w.now ? 'Another number' : 'Type my number'}: ${w.title}`} onClick={() => setOpen('number')}>{w.now ? 'Another number' : 'Type my number'}</Button>}{w.now && <Button quiet className={small} aria-label={`Do not use it any more: ${w.title}`} onClick={() => setOpen('end')}>Do not use it any more</Button>}</div>}
            {w.days.length > 0 && <><h3 className="mt-5 text-lg">Compare with the list of {w.title}</h3><ul className="mt-2 grid gap-3">{w.days.map((d) => { const s = dayState(d); return (
                <li key={d.day} data-testid="way-day" className="border-t border-line pt-3"><div className="flex flex-wrap items-center gap-x-3 gap-y-1"><span className="min-w-32 flex-1"><b>{day(d.day)}</b><span className="block text-mute">{d.count} {d.count === 1 ? 'payment' : 'payments'}</span></span><b className="num text-xl">{money(d.here)}</b><Pill area={s === 'same' ? 'money' : s === 'open' ? 'day' : 'store'}>{s === 'same' ? 'The same' : s === 'open' ? 'Not compared' : 'Not the same'}</Pill></div>
                    {d.by && <p className="text-mute break-words">{d.by} read {money(d.there!)} there{d.words && `: ${d.words}`}</p>}
                    {open === d.day ? <Compare w={w} d={d} onDone={() => setOpen('')} /> : p.mayWrite && s !== 'same' && <Button quiet icon={ListChecks} className={`${small} mt-2`} aria-label={`Compare ${day(d.day)}: ${w.title}`} onClick={() => setOpen(d.day)}>Compare</Button>}</li>); })}</ul></>}
        </Card>
    );
}

/** Other ways to pay that people use in this country, straight to the centre, and a tax that changes. */
export default function LocalMoney({ page: p, ...frame }: CentreFrame & { page: LocalMoneyPage }) {
    const hero = moneyHero(p, day);
    const all = p.chart.series.map((s) => s.values.reduce((a, b) => a + b, 0)).reduce((a, b) => a + b, 0);
    const toCompare = p.ways.reduce((n, w) => n + w.days.filter((d) => dayState(d) !== 'same').length, 0);
    const example = 100_000;
    return (
        <CentreShell at="bills" title={`Money in ${p.country}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bills')}>Bills</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{hero.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{hero.text}</p></section>
            <Tiles tiles={[
                { area: 'day', icon: Smartphone, value: String(p.ways.filter((w) => w.now).length), label: 'More ways to pay', note: `Of ${p.ways.length} in ${p.country}` }, { area: 'money', icon: Wallet, value: money(all), label: 'Came in this way', note: `Last ${p.chart.labels.length} days` },
                { area: 'store', icon: ListChecks, value: String(toCompare), label: 'Days to compare', note: 'With the list of the service' }, { area: 'setup', icon: Percent, value: p.registered ? percent(p.rate) : 'No', label: 'Tax today', note: p.registered ? (p.next ? `${percent(p.next.rate)} from ${day(p.next.from)}` : 'No change is known') : 'You are not registered' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">{p.ways.length === 0 ? <Card area="day" title="More ways to pay"><p>HQ has written none for {p.country} yet. Tell us how people pay, with the button Ask me.</p></Card> : p.ways.map((w) => <Way key={w.id} w={w} p={p} />)}</div>
                <div className="grid min-w-0 gap-4">
                    {p.chart.series.length > 0 && <ChartCard title="Money per day" note="As written down here" labels={p.chart.labels} series={p.chart.series} format={money}><ColumnChart label="Money per day" labels={p.chart.labels} series={p.chart.series} format={money} /></ChartCard>}
                    <Card area="setup" title="Tax" note="An accountant decides which of your services are with tax">
                        {!p.registered ? <p>You are not registered for the tax, so a change does nothing to your prices.</p> : <>
                            <dl className="grid gap-2"><div className="flex justify-between gap-3"><dt>Today</dt><dd className="num text-xl font-bold">{percent(p.rate)}</dd></div>{p.next && <div className="flex justify-between gap-3"><dt>From {day(p.next.from)}</dt><dd className="num text-xl font-bold">{percent(p.next.rate)}</dd></div>}</dl>
                            {p.next ? <><p className="mt-3">Your prices have the tax inside, and stay as they are. For a price of {money(example)} you keep {money(keeps(example, p.rate))} now, and <b>{money(keeps(example, p.next.rate))}</b> after that day.</p><p className="mt-2">{p.standard} of your services {p.standard === 1 ? 'is' : 'are'} with tax. A bill uses the tax of the day it is written.</p>{p.mayPrices && <Button quiet icon={Tag} className="mt-3" onClick={() => router.visit('/centre/prices')}>Look at my prices</Button>}</> : <p className="mt-3">No change is known. When one is checked, you see it here.</p>}</>}
                    </Card>
                </div>
            </div>
        </CentreShell>
    );
}
