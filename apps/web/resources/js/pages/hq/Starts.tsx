import type { StartBoard, StartRow } from '@bwm/domain/start';
import { useForm } from '@inertiajs/react';
import { CircleAlert, Clock, HeartPulse, PartyPopper, Sprout } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const long = (hours: number | null) => (hours === null ? 'Not yet' : hours < 48 ? `${hours} h` : `${Math.round(hours / 24)} days`);

function Note({ r, today, onDone }: { r: StartRow; today: string; onDone: () => void }) {
    const form = useForm({ note: r.note, next: r.next && r.next >= today ? r.next : '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/starts/${r.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What did you agree?" unit="nothing about patients" htmlFor="s-note" error={form.errors.note}><input id="s-note" maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => { form.setData('note', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="Call again on" htmlFor="s-next" error={form.errors.next}><input id="s-next" type="date" min={today} value={form.data.next} onChange={(e) => { form.setData('next', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

export default function Starts({ board: b, ...frame }: HqFrame & { board: StartBoard }) {
    const [only, setOnly] = useState<'stuck' | 'all'>(b.numbers.stuck ? 'stuck' : 'all');
    const [open, setOpen] = useState<string | null>(null);
    const rows = b.rows.filter((r) => only === 'all' || r.stuck || r.late);
    const series = [{ name: 'Opened', values: b.weeks.opened }, { name: 'Saw the first patient', values: b.weeks.ready }];
    return (
        <HqShell at="starts" title="New centres" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{b.numbers.stuck ? `${b.numbers.stuck} ${b.numbers.stuck === 1 ? 'centre stands' : 'centres stand'} still` : 'Every new centre moves on'}</h2><p className="mt-1 text-lg">A call at the right step helps more than a long training. You see the step, never what is inside.</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: Sprout, value: String(b.numbers.fresh), label: 'New in 30 days' }, { area: 'support', icon: CircleAlert, value: String(b.numbers.stuck), label: 'Need a call' },
                { area: 'money', icon: PartyPopper, value: String(b.numbers.ready), label: 'Ready' }, { area: 'day', icon: HeartPulse, value: long(b.numbers.hours), label: 'To the first patient', note: 'The middle one. Aim: a day' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Centres" note="Who waits for a call stands first">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['stuck', 'Need a call'], ['all', 'All new ones']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k text-white' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{rows.map((r) => (
                        <li key={r.id} className={`rounded-2xl border-[1.5px] p-3.5 ${r.stuck || r.late ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
                            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.name}</b>{r.ready ? <Pill area="money">Ready</Pill> : r.late ? <Pill area="support" icon={Clock}>Call today</Pill> : r.stuck ? <Pill area="day" icon={CircleAlert}>Quiet for {r.quiet} days</Pill> : r.next ? <Pill area="setup">Call on {day(r.next)}</Pill> : <Pill area="centres">On the way</Pill>}</div>
                            <p className="text-mute">{r.package}, opened {day(r.opened)}{!r.came && '. Nobody has signed in yet'}</p>
                            <div className="mt-2 h-2.5 overflow-hidden rounded-full bg-k-tint" aria-hidden><div className="h-full rounded-full bg-k" style={{ width: `${(100 * r.done) / r.of}%` }} /></div>
                            <p className="mt-1.5">{r.done} of {r.of} steps{r.step && <>. Next: <b>{r.step}</b></>}{r.patients > 0 && `. ${r.patients} ${r.patients === 1 ? 'patient' : 'patients'}`}{r.hours !== null && `. First patient after ${long(r.hours)}`}</p>
                            {r.note && <p className="mt-1 break-words">{r.note}</p>}
                            {open === r.id ? <Note r={r} today={b.today} onDone={() => setOpen(null)} /> : !r.ready && <Button quiet className={`${small} mt-2.5`} aria-label={`Write down a call with ${r.name}`} onClick={() => setOpen(r.id)}>I called them</Button>}
                        </li>))}</ul> : <p>{only === 'stuck' ? 'Nobody needs a call now.' : 'No centre was opened in the last months.'}</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Where they stand" note="The next step of each centre that is not ready">{b.where.length ? <BarList rows={b.where} /> : <p>Nobody is on the way.</p>}</Card>
                    <ChartCard title="Per week" note="Last 8 weeks" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="Opened and ready per week" labels={b.weeks.labels} series={series} /></ChartCard>
                </div>
            </div>
        </HqShell>
    );
}
