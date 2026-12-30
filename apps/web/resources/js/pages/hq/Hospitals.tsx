import { careFirst, careHead, careNeeds, clock, dutyWords, emptyHours, emptyMinutes, emptyWords, waitWords, weekdays, type CareBoard, type CareRow } from '@bwm/domain/hospital-care';
import { router, useForm } from '@inertiajs/react';
import { Building2, CalendarPlus, Check, Clock, HeartHandshake, MessageCircleQuestion, Moon, Plus, Siren, X } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Row({ r, today }: { r: CareRow; today: string }) {
    const needs = careNeeds(r, today);
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${needs.length ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.name}</b>{r.alarm ? <Pill area="store" icon={Siren}>Calls now</Pill> : needs.length ? <Pill area="day" icon={Clock}>Needs us</Pill> : <Pill area="money" icon={Check}>Nothing waits</Pill>}</div>
            {needs.length > 0 && <p className="mt-1 font-semibold">{needs.join('. ')}.</p>}
            <dl className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-4">
                {([['Who cares', r.care ?? 'Nobody yet'], ['Wards live', r.wards ? `${r.wards.live} of ${r.wards.of}` : 'Not counted'], ['Questions', waitWords(r)], ['Next talk', r.next && r.next >= today ? day(r.next) : 'None']] as const).map(([k, v]) => <div key={k} className="flex justify-between gap-2 sm:block"><dt className="text-mute">{k}</dt><dd className="text-right font-semibold break-words sm:text-left">{v}</dd></div>)}
            </dl>
            <Button quiet className={`${small} mt-2.5`} aria-label={`Open ${r.name}`} onClick={() => router.visit(`/hq/hospitals/${r.id}`)}>Open</Button>
        </li>
    );
}

function AddTime({ people, onDone }: { people: CareBoard['people']; onDone: () => void }) {
    const form = useForm<{ days: number[]; from: string; until: string; who: string }>({ days: [], from: '', until: '', who: '' });
    const turn = (d: number) => { form.setData('days', form.data.days.includes(d) ? form.data.days.filter((x) => x !== d) : [...form.data.days, d]); form.clearErrors('days'); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/hospitals/times', { preserveScroll: true, onSuccess: (page) => { if (taken(page)) onDone(); } }); }}>
            <fieldset><legend className="mb-1.5 font-semibold">Days</legend><div className="flex flex-wrap gap-2">{weekdays.map((w, i) => <button key={w} type="button" aria-pressed={form.data.days.includes(i + 1)} className={chip(form.data.days.includes(i + 1))} onClick={() => turn(i + 1)}>{w}</button>)}</div>{form.errors.days && <p role="alert" className="mt-1 font-semibold text-bad">{form.errors.days}</p>}</fieldset>
            <div className="grid grid-cols-2 gap-3">
                <Field label="From" htmlFor="s-from" error={form.errors.from}><input id="s-from" type="time" value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors('from'); }} /></Field>
                <Field label="Until" htmlFor="s-until" error={form.errors.until}><input id="s-until" type="time" value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors('until'); }} /></Field>
            </div>
            <Field label="Who answers" htmlFor="s-who" error={form.errors.who}><select id="s-who" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }}><option value="">Choose</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
            <p className="text-mute">Until earlier than from: it goes over midnight.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Put it in the plan</Button></div>
        </form>
    );
}

/** Who answers when. Empty hours are shown, and no person is counted. */
function Plan({ b }: { b: CareBoard }) {
    const [add, setAdd] = useState(false);
    const [open, setOpen] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    return (
        <Card title="Who answers when" note={dutyWords(b.plan.duty)}>
            <ul className="grid gap-2.5">{weekdays.map((w, i) => {
                const times = b.plan.times.filter((t) => t.day === i + 1);
                const gaps = emptyHours(b.plan.times, i + 1);
                return (
                    <li key={w} className="rounded-2xl border-[1.5px] border-line p-3">
                        <div className="flex flex-wrap items-baseline justify-between gap-x-3"><b className="font-head">{w}</b><span className={gaps.length ? 'font-semibold' : 'text-good'}>{emptyWords(gaps)}</span></div>
                        <div aria-hidden="true" className="relative mt-1.5 h-3 overflow-hidden rounded-full bg-line">{times.map((t) => <span key={t.id} className="absolute inset-y-0 bg-k" style={{ left: `${(t.from / 1440) * 100}%`, width: `${((t.until - t.from) / 1440) * 100}%` }} />)}</div>
                        {times.length > 0 && <Button quiet className={`${small} mt-2`} aria-expanded={open === i} aria-label={`${open === i ? 'Close' : 'Who is there'} on ${w}`} onClick={() => setOpen(open === i ? null : i)}>{open === i ? 'Close' : 'Who is there'}</Button>}
                        {open === i && <ul className="mt-2 grid gap-2">{times.map((t) => <li key={t.id} className="flex flex-wrap items-center justify-between gap-2"><span><b className="num">{clock(t.from)} to {clock(t.until)}</b> {t.who}</span>{b.mayPlan && <Button quiet icon={X} className={small} disabled={busy} aria-label={`Take out ${t.who}, ${w} ${clock(t.from)}`} onClick={() => router.post(`/hq/hospitals/times/${t.id}/off`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Take out</Button>}</li>)}</ul>}
                    </li>
                );
            })}</ul>
            {b.mayPlan && (add ? <AddTime people={b.people} onDone={() => setAdd(false)} /> : <Button quiet icon={CalendarPlus} className="mt-3 w-full" onClick={() => setAdd(true)}>Add hours</Button>)}
        </Card>
    );
}

export default function Hospitals({ board: b, ...frame }: HqFrame & { board: CareBoard }) {
    const [find, setFind] = useState('');
    const [most, setMost] = useState(6);
    const [other, setOther] = useState('');
    const all = careFirst(b.rows, b.today);
    const rows = all.filter((r) => r.name.toLowerCase().includes(find.trim().toLowerCase()));
    const empty = Math.round(emptyMinutes(b.plan.times) / 60);
    const needs = [{ name: 'Call for help now', value: b.rows.filter((r) => r.alarm).length }, { name: 'Have an urgent question', value: b.rows.filter((r) => r.urgent > 0).length }, { name: 'Wait for a promise of ours', value: b.rows.filter((r) => r.late > 0).length }, { name: 'Have nobody who cares', value: b.rows.filter((r) => r.care === null).length }];
    return (
        <HqShell at="care" title="Hospitals" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{careHead(b.rows, b.today)}</h2><p className="mt-1 text-lg">Hospitals in their first weeks. One of us cares for each, talks with it, and keeps what we promise.</p><p className="mt-2 text-mute">You see numbers. No patient, no name of a ward and nobody of the staff.</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: Building2, value: String(b.rows.length), label: 'Hospitals' }, { area: 'support', icon: MessageCircleQuestion, value: String(b.rows.reduce((n, r) => n + r.open, 0)), label: 'Questions wait' },
                { area: 'store', icon: Moon, value: String(b.calls), label: 'Calls for help', note: 'Last 28 days' }, { area: empty ? 'day' : 'money', icon: Clock, value: `${empty} h`, label: 'Nobody is planned', note: 'Of 168 hours in a week' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="Hospitals" note="Who needs us stands on top, then by name">
                        {b.rows.length > 6 && <div className="mb-3"><Field label="Find a hospital" htmlFor="h-find"><input id="h-find" type="search" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>}
                        {rows.length ? <ul className="grid gap-3">{rows.slice(0, most).map((r) => <Row key={r.id} r={r} today={b.today} />)}</ul> : <p>{b.rows.length ? 'No hospital has this name.' : 'A hospital comes here when its first ward works with the program, or when you put it here.'}</p>}
                        {rows.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 12)}>Show more</Button>}
                    </Card>
                    {b.others.length > 0 && <Card title="Another hospital begins soon?" note="Open it, and say who cares for it. Then it stands on the list">
                        <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); if (other) router.visit(`/hq/hospitals/${other}`); }}><div className="min-w-0 flex-1 basis-52"><Field label="Hospital" htmlFor="h-other"><select id="h-other" value={other} onChange={(e) => setOther(e.target.value)}><option value="">Choose</option>{b.others.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select></Field></div><Button type="submit" quiet icon={Plus} disabled={!other}>Open it</Button></form>
                    </Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Plan b={b} />
                    {b.rows.length > 0 && <ChartCard title="What waits for us" note="Hospitals now. One can stand in two lines" first="What" labels={needs.map((n) => n.name)} series={[{ name: 'Hospitals', values: needs.map((n) => n.value) }]}><BarList rows={needs} /></ChartCard>}
                    <Card title="Good to know"><p className="flex gap-2.5"><HeartHandshake size={20} aria-hidden="true" className="mt-0.5 shrink-0" />A hospital that is quiet is not always fine. Call it on the day you agreed, also when nothing waits.</p></Card>
                </div>
            </div>
        </HqShell>
    );
}
