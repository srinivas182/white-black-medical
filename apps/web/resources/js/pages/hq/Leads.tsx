import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, Check, Clock, PhoneCall, Plus, Target, Trophy } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { kindNames, sources, stageOf, stages, type LeadRow, type Stage } from '@/kit/leads';
import { day } from '@/kit/money';
import { taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Hours { days: number[]; from: string; until: string; atOnce: number }
interface Page { show: 'open' | 'mine' | 'done'; today: string; hours: Hours; rows: LeadRow[]; talks: LeadRow[]; stages: Record<Stage, number>; numbers: { waiting: number; open: number; came: number; won: number } }
const week = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function Add({ onDone }: { onDone: () => void }) {
    const form = useForm({ name: '', phone: '', kind: '', place: '', town: '', units: '' });
    const box = (k: 'name' | 'phone' | 'place' | 'town' | 'units') => ({ id: `l-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/leads'); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Name" htmlFor="l-name" error={form.errors.name}><input {...box('name')} maxLength={120} /></Field><Field label="Phone number" htmlFor="l-phone" error={form.errors.phone}><input {...box('phone')} type="tel" maxLength={30} /></Field>
                <Field label="What is it?" htmlFor="l-kind" error={form.errors.kind}><select id="l-kind" value={form.data.kind} onChange={(e) => { form.setData('kind', e.target.value); form.clearErrors('kind'); }}><option value="">Choose</option>{Object.entries(kindNames).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field><Field label="Name of the place" unit="if you know it" htmlFor="l-place"><input {...box('place')} maxLength={120} /></Field>
                <Field label="Town" unit="if you know it" htmlFor="l-town"><input {...box('town')} maxLength={80} /></Field><Field label="Doctors, places or beds" unit="if you know it" htmlFor="l-units" error={form.errors.units}><input {...box('units')} inputMode="numeric" maxLength={4} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Put it on the list</Button></div>
        </form>
    );
}

function Times({ hours }: { hours: Hours }) {
    const form = useForm({ ...hours, atOnce: String(hours.atOnce) });
    const error = Object.values(form.errors)[0];
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.put('/hq/leads/times', { preserveScroll: true, onSuccess: (x) => { taken(x); } }); }}>
            <fieldset><legend className="mb-2 font-semibold">On which days?</legend><div className="flex flex-wrap gap-2">{week.map((d, i) => <label key={d} className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-2xl border-[1.5px] px-3 font-semibold ${form.data.days.includes(i + 1) ? 'border-k bg-k-tint' : 'border-line'}`}><input type="checkbox" className="!size-5" checked={form.data.days.includes(i + 1)} onChange={(e) => form.setData('days', e.target.checked ? [...form.data.days, i + 1] : form.data.days.filter((x) => x !== i + 1))} />{d}</label>)}</div></fieldset>
            <div className="grid grid-cols-2 gap-3 [&>*:last-child]:col-span-2"><Field label="From" htmlFor="t-from"><input id="t-from" type="time" value={form.data.from} onChange={(e) => form.setData('from', e.target.value)} /></Field><Field label="Until" htmlFor="t-until"><input id="t-until" type="time" value={form.data.until} onChange={(e) => form.setData('until', e.target.value)} /></Field><Field label="How many of you can call at the same time?" htmlFor="t-once"><input id="t-once" inputMode="numeric" maxLength={2} value={form.data.atOnce} onChange={(e) => form.setData('atOnce', e.target.value)} /></Field></div>
            {error && <p role="alert" className="font-semibold text-bad">{error}</p>}
            <div><Button type="submit" quiet icon={Check} disabled={form.processing}>Save the times</Button></div>
        </form>
    );
}

export default function Leads({ page: p, ...frame }: HqFrame & { page: Page }) {
    const [adding, setAdding] = useState(false);
    const late = (r: LeadRow) => r.next !== null && r.next < p.today;
    return (
        <HqShell at="leads" title="Leads" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.numbers.waiting === 0 ? 'Nobody waits for a call' : `${p.numbers.waiting} ${p.numbers.waiting === 1 ? 'waits' : 'wait'} for you today`}</h2><p className="mt-1 max-w-[62ch] text-lg">Everybody who asks on the website stands here. Call, show it, send the price, make the order.</p>{!adding && <Button icon={Plus} className="mt-3 max-sm:w-full" onClick={() => setAdding(true)}>Add somebody</Button>}</section>
            {adding && <div className="mt-4"><Add onDone={() => setAdding(false)} /></div>}
            <Tiles tiles={[{ area: 'store', icon: PhoneCall, value: String(p.numbers.waiting), label: 'To do today' }, { area: 'centres', icon: Target, value: String(p.numbers.open), label: 'Open' }, { area: 'day', icon: Clock, value: String(p.numbers.came), label: 'Came in 90 days' }, { area: 'money', icon: Trophy, value: String(p.numbers.won), label: 'Customers of these' }]} />
            <ol aria-label="Where they stand" className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-7">{stages.map((s) => <li key={s.key} data-area={s.area} className="rounded-2xl bg-k-tint p-3"><b className="num block font-head text-2xl text-k-ink">{p.stages[s.key]}</b>{s.title}</li>)}</ol>
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1fr_22rem]">
                <Card area="centres" title="Who it is">
                    <div role="group" aria-label="Show" className="mb-3 flex flex-wrap gap-2">{([['open', 'Open'], ['mine', 'Mine'], ['done', 'Closed']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={p.show === k} onClick={() => router.get('/hq/leads', k === 'open' ? {} : { show: k }, { preserveScroll: true })} className={`min-h-11 rounded-full border-[1.5px] px-4 font-semibold ${p.show === k ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{t}</button>)}</div>
                    {p.rows.length === 0 ? <p>Nobody is here.</p> : <ul className="grid gap-2.5 lg:grid-cols-2">{p.rows.map((r) => <li key={r.id} data-testid="lead"><button type="button" aria-label={`Open ${r.name}`} onClick={() => router.visit(`/hq/leads/${r.id}`)} className="grid h-full w-full content-start gap-1 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:border-k">
                        <span className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{r.place || r.name}</b><Pill area={stageOf(r.stage).area}>{stageOf(r.stage).title}</Pill></span>
                        <span className="break-words">{r.place && `${r.name}, `}{kindNames[r.kind]}{r.town && `, ${r.town}`}</span>
                        {r.meet && r.meet.day >= p.today && <span className="flex items-center gap-1.5 font-semibold"><CalendarCheck size={18} aria-hidden />Talk on {day(r.meet.day)} at {r.meet.time}</span>}
                        {r.next && <span className={late(r) ? 'font-semibold text-bad' : ''}>{late(r) ? 'Was due on' : 'Next step on'} {day(r.next)}</span>}
                        <span className="text-mute">{sources[r.source]}, {r.owner ?? 'nobody looks after it yet'}</span></button></li>)}</ul>}
                </Card>
                <div className="grid gap-4"><Card area="support" title="Booked talks">{p.talks.length === 0 ? <p>No talk is booked.</p> : <ul className="grid gap-2">{p.talks.map((r) => <li key={r.id} className="flex items-center justify-between gap-2"><span><b className="num">{r.meet!.day === p.today ? 'Today' : day(r.meet!.day)}, {r.meet!.time}</b><span className="block">{r.name}</span></span><a href={`tel:${r.phone}`} aria-label={`Call ${r.name}`} className="grid size-11 shrink-0 place-items-center rounded-full bg-k text-white"><PhoneCall size={20} /></a></li>)}</ul>}</Card>
                    <Card area="setup" title="When we can call" note="The website offers these times"><Times hours={p.hours} /></Card></div>
            </div>
        </HqShell>
    );
}
