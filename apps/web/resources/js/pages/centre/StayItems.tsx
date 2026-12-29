import { amountWords, useDays, type StayItems as Items } from '@bwm/domain/ward-stock';
import { money } from '@bwm/domain/place';
import { router } from '@inertiajs/react';
import { ArrowLeft, Banknote, CalendarDays, Hand, Layers, Signature, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { LockPill, NotGiving, TakeForm } from '@/kit/cupboards';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** What was used for one patient, day by day. */
export default function StayItems({ items: s, ...frame }: CentreFrame & { items: Items }) {
    const [takes, setTakes] = useState(false);
    const [box, setBox] = useState(s.cupboards[0]?.id ?? '');
    const [undo, setUndo] = useState('');
    const cupboard = s.cupboards.find((c) => c.id === box);
    const live = s.uses.filter((u) => !u.undone);
    const days = useDays(s.uses);
    const today = live.filter((u) => u.day === s.today);
    const past = [...new Set(live.map((u) => u.day))].sort().slice(-14);
    const series = [{ name: 'Lines', values: past.map((d) => live.filter((u) => u.day === d).length) }];
    return (
        <CentreShell at="beds" title="Used for this patient" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5">{frame.can.cupboards && <Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/cupboards')}>Cupboards</Button>}{frame.can.wardShift && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/chart`)}>Tasks and measurements</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1">Born {day(s.patient.birthDate)}, {s.patient.age} years old, file {s.patient.number}</p><p className="mt-1 font-head text-xl font-bold">{s.place ?? (s.open ? 'No bed' : 'This stay is over')}</p></div>
                {s.can.use && s.open && !takes && s.cupboards.length > 0 && <Button icon={Hand} className="min-h-14 max-sm:w-full" onClick={() => setTakes(true)}>Take something</Button>}</section>
            {takes && <Card area="support" title="Take something" note="Tap what you hold in your hand" className="mt-4"><div className="grid gap-4">
                {s.cupboards.length > 1 && <Chips label="Out of which cupboard?" options={s.cupboards.map((c) => [c.id, c.name])} value={box} onPick={setBox} />}{cupboard?.locked && <p><LockPill /></p>}
                {cupboard && <TakeForm key={cupboard.id} stay={s.id} cupboard={cupboard.id} locked={cupboard.locked} stock={cupboard.stock} name={s.patient.name} onDone={() => setTakes(false)} />}
            </div></Card>}
            <Tiles tiles={[
                { area: 'support', icon: Hand, value: String(today.length), label: 'Lines today' }, { area: 'centres', icon: Layers, value: String(new Set(live.map((u) => u.item)).size), label: 'Different things' },
                { area: 'control', icon: Signature, value: String(live.filter((u) => u.waits).length), label: 'Need a second name' },
                s.costs ? { area: 'money', icon: Banknote, value: money(s.costs.cents), label: 'With a price', note: s.costs.without ? `${s.costs.without} without a price` : undefined } : { area: 'money', icon: CalendarDays, value: String(past.length), label: 'Days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="Used" note="A mistake is taken back, never wiped out">{days.length === 0 ? <p>Nothing written down yet.</p> : <div className="grid gap-4">{days.map((d) => <section key={d.day}><h3 className="mb-2 text-lg">{d.day === s.today ? 'Today' : day(d.day)}</h3><ul className="grid gap-2">{d.rows.map((u) => <li key={u.id} className={`rounded-2xl border-2 border-line p-3 ${u.undone ? 'text-mute' : ''}`}>
                    <div className="flex items-start justify-between gap-3"><p className={`min-w-0 break-words ${u.undone ? 'line-through' : ''}`}><b>{u.name}</b></p><b className="num shrink-0 text-lg">{amountWords(u.amount, u.unit)}</b></div>
                    <p className="text-mute">{u.at.slice(11)}, {u.by}{u.batch && `, batch ${u.batch}`}</p>
                    {u.undone ? <p className="break-words"><b>Taken back.</b> {u.undone.by}: {u.undone.words}</p> : <div className="mt-1.5 flex flex-wrap items-center gap-2">{u.waits && <Pill area="day">Second name is missing</Pill>}{s.can.use && undo !== u.id && <Button quiet icon={Undo2} className={small} aria-label={`Take back: ${u.name}, ${u.at.slice(11)}`} onClick={() => setUndo(u.id)}>Take back</Button>}</div>}
                    {undo === u.id && <WordsForm path={`/centre/stays/${s.id}/items/${u.id}/undo`} name="words" label="Why was it wrong?" button="Take it back" onDone={() => setUndo('')} />}
                </li>)}</ul></section>)}</div>}</Card>
                <div className="grid gap-4">
                    {s.costs && <Card area="money" title="What it costs" note={s.costs.list ? `Prices: ${s.costs.list}` : 'No price list fits this patient'}>{s.costs.without > 0 && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>{s.costs.without} without a price.</b> The sum is not complete.</p>}
                        {s.costs.days.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-3">{s.costs.days.map((d) => <li key={d.day}><details open={d.day === s.today}><summary className="flex min-h-11 cursor-pointer items-center justify-between gap-3 font-semibold"><span className="underline">{d.day === s.today ? 'Today' : day(d.day)}</span><span className="num">{money(d.cents)}{d.without > 0 && ' and more'}</span></summary><dl className="grid gap-1.5 pt-1">{d.lines.map((l) => <div key={l.name} className="flex justify-between gap-3"><dt className="min-w-0 break-words">{l.count} × {l.name}</dt><dd className={`shrink-0 ${l.cents === null ? 'font-semibold text-[#8a5200]' : 'num'}`}>{l.cents === null ? 'No price' : l.free ? 'Not charged' : money(l.cents)}</dd></div>)}</dl></details></li>)}</ul>}
                        <p className="mt-3 text-mute">Nothing is billed by itself. A person counts the costs of the stay.</p></Card>}
                    {past.length > 1 && <ChartCard title="Lines for each day" note="Without what was taken back" first="Day" labels={past.map((d) => day(d).slice(0, 6))} series={series}><ColumnChart label="Lines for each day" labels={past.map((d) => day(d).slice(0, 6))} series={series} /></ChartCard>}
                </div>
            </div>
            <NotGiving />
        </CentreShell>
    );
}
