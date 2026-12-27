import { examWords, freeTimes, imageKinds, imagingHead, type ImageBoard, type ImageMachine, type ImageRow } from '@bwm/domain/imaging';
import { router, useForm } from '@inertiajs/react';
import { BookOpenCheck, CalendarClock, ChevronLeft, ChevronRight, ClipboardList, Hand, Image, RotateCcw, ScanEye, ScanLine, Settings2, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { ImageStatePill, ImageWords, when } from '@/kit/imaging';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const other = (d: string, n: number): string => { const x = new Date(`${d}T12:00:00Z`); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
const go = (d: string) => router.get('/centre/imaging', { day: d }, { preserveScroll: true, preserveState: true });

/** Gives a time on the day that is open. The free times are counted from the list of the machine. */
function Plan({ r, b, onDone }: { r: ImageRow; b: ImageBoard; onDone: () => void }) {
    const fit = b.machines.filter((m) => m.active && m.kind === r.kind);
    const form = useForm({ machine: fit[0]?.id ?? '', at: '' });
    const machine = fit.find((m) => m.id === form.data.machine);
    const past = b.day < b.today;
    const free = machine && !past ? freeTimes(machine, [...b.planned, ...b.before].filter((x) => x.id !== r.id), r.minutes, b.day === b.today ? b.now.slice(11) : '') : [];
    if (fit.length === 0) return <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5">There is no machine for {imageKinds[r.kind].title.toLowerCase()} on the list.</p>;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/imaging/orders/${r.id}/plan`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {fit.length > 1 && <Field label="Machine" htmlFor={`m-${r.id}`} error={form.errors.machine}><select id={`m-${r.id}`} value={form.data.machine} onChange={(e) => { form.setData({ machine: e.target.value, at: '' }); form.clearErrors(); }}>{fit.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>}
            <Field label={`Time on ${day(b.day)}`} unit={`${r.minutes} minutes`} htmlFor={`t-${r.id}`} error={form.errors.at}><select id={`t-${r.id}`} value={form.data.at} onChange={(e) => { form.setData('at', e.target.value); form.clearErrors('at'); }}><option value="">{free.length ? 'Choose a time' : 'Nothing is free on this day'}</option>{free.map((t) => <option key={t} value={`${b.day} ${t}`}>{t}</option>)}</select></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button>{free.length > 0 ? <Button type="submit" disabled={form.processing}>Give this time</Button> : <Button onClick={() => go(other(b.day < b.today ? b.today : b.day, 1))}>Look at the next day</Button>}</div>
        </form>
    );
}

function Waiting({ r, b }: { r: ImageRow; b: ImageBoard }) {
    const [open, setOpen] = useState(false);
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${r.urgent ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-40 flex-1"><ImageWords r={r} /><span className="text-mute">Since {when(r.since)}</span></div>
                <span className="flex flex-wrap gap-2">{b.may.plan && !open && <Button className={small} aria-label={`Give a time: ${r.patient}, ${r.exam}`} onClick={() => setOpen(true)}>Give a time</Button>}<Button quiet className={small} aria-label={`Open ${r.patient}, ${r.exam}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)}>Open</Button></span></div>
            {open && <Plan r={r} b={b} onDone={() => setOpen(false)} />}
        </li>
    );
}

function MachineDay({ m, b }: { m: ImageMachine; b: ImageBoard }) {
    const rows = b.planned.filter((r) => r.machineId === m.id);
    const old = m.licenceUntil !== null && m.licenceUntil < b.today;
    const left = rows.filter((r) => r.state !== 'done').length;
    return (
        <Card title={m.name} note={`${imageKinds[m.kind].title}${m.place ? `, ${m.place}` : ''}. ${m.from} to ${m.until}. ${left} to do, ${rows.length - left} made`}>
            {old && <p className="mb-3 rounded-2xl bg-[#fde7ea] p-3.5"><b>The licence of this machine has ended.</b> Without one it may not be used. Ask who looks after it.</p>}
            {rows.length ? <ol className="grid gap-2">{rows.map((r) => <li key={r.id}><button type="button" aria-label={`Open ${r.patient}, ${examWords(r)}, ${r.at!.slice(11)}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)} className="flex min-h-14 w-full flex-wrap items-center gap-x-3 gap-y-1.5 rounded-2xl border-[1.5px] border-line p-3 text-left hover:bg-k-tint"><span className="num w-14 shrink-0 text-lg">{r.at!.slice(11)}</span><span className="min-w-36 flex-1"><ImageWords r={r} /></span><ImageStatePill r={r} /></button></li>)}</ol> : <p>Nobody on this day.</p>}
        </Card>
    );
}

export default function Imaging({ board: b, reading, ...frame }: CentreFrame & { board: ImageBoard; reading: boolean }) {
    const busy = (m: ImageMachine) => b.planned.filter((r) => r.machineId === m.id).length;
    // Machines with people first. An empty one says nothing.
    const live = b.machines.filter((m) => m.active || busy(m) > 0).sort((x, y) => Number(busy(y) > 0) - Number(busy(x) > 0));
    const [only, setOnly] = useState('');
    const [all, setAll] = useState(false);
    const head = imagingHead(b);
    const waiting = all ? b.waiting : b.waiting.slice(0, 8);
    const n = b.numbers;
    const series = [{ name: 'Made', values: n.perMonth }, { name: 'With one made again', values: n.again }];
    const ready = b.machines.length > 0 && b.exams.length > 0;
    return (
        <CentreShell at="imaging" title="Imaging" frame={frame}>
            {reading && <div className="mb-4"><Button icon={ScanEye} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/imaging/reading')}>Read pictures</Button></div>}
            <section data-area={b.stopped.length ? 'store' : undefined} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>
                {b.stopped[0] ? <Button icon={Hand} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/imaging/orders/${b.stopped[0]!.id}`)}>Open {b.stopped[0].patient}</Button> : b.may.order && <Button icon={ScanLine} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>}
            </section>
            {!ready ? <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><Settings2 aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>First the machines, then the pictures.</b> Write down which machines you have, and what you make with them.</p>{b.may.setUp && <Button onClick={() => router.visit('/centre/imaging/setup')}>Set it up</Button>}</div>
                : !b.accepted && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><BookOpenCheck aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>Nobody may go in yet.</b> A radiographer or radiologist of your centre has to read the questions first.</p>{b.may.setUp && <Button onClick={() => router.visit('/centre/imaging/setup')}>Read the questions</Button>}</div>}
            <Tiles tiles={[
                { area: 'day', icon: CalendarClock, value: String(b.waiting.length), label: 'Need a time' }, { area: 'centres', icon: UserCheck, value: String(b.planned.filter((r) => ['here', 'ready'].includes(r.state)).length), label: 'Are here' },
                { area: 'store', icon: Hand, value: String(b.stopped.length), label: 'Wait for a doctor' }, { area: 'control', icon: Image, value: String(b.planned.filter((r) => r.state === 'done').length), label: 'Made', note: b.day === b.today ? 'Today' : day(b.day) },
            ]} />
            {b.stopped.length > 0 && <Card area="store" title="A doctor has to decide" note="They sit and wait" className="mt-4"><ul className="grid gap-2.5">{b.stopped.map((r) => <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><ImageWords r={r} /><Button className={small} aria-label={`Decide: ${r.patient}, ${r.exam}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)}>{b.may.decide ? 'Decide' : 'Open'}</Button></li>)}</ul></Card>}
            <div className="mt-4 flex flex-wrap items-center gap-2.5">
                <Button quiet icon={ChevronLeft} aria-label="Day before" className="!min-h-11 !px-3" onClick={() => go(other(b.day, -1))} />
                <h2 className="text-xl">{b.day === b.today ? `Today, ${day(b.day)}` : day(b.day)}</h2>
                <Button quiet icon={ChevronRight} aria-label="Day after" className="!min-h-11 !px-3" onClick={() => go(other(b.day, 1))} />
                {b.day !== b.today && <Button quiet className="!min-h-11" onClick={() => go(b.today)}>Today</Button>}
            </div>
            {live.length > 1 && <div role="group" aria-label="Which machine" className="mt-3 flex flex-wrap gap-2">{[{ id: '', name: 'All machines' }, ...live].map((m) => <button key={m.id} type="button" aria-pressed={only === m.id} onClick={() => setOnly(m.id)} className={chip(only === m.id)}>{m.name}</button>)}</div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">{live.filter((m) => !only || m.id === only).map((m) => <MachineDay key={m.id} m={m} b={b} />)}</div>
                <Card area="day" title="Need a time" note="Urgent first, then who waits longest">{b.waiting.length ? <><ul className="grid gap-2.5">{waiting.map((r) => <Waiting key={r.id} r={r} b={b} />)}</ul>{waiting.length < b.waiting.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {b.waiting.length - waiting.length} more</Button>}</> : <p>Everybody has a time.</p>}</Card>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Pictures" note="Last 6 months" first="Month" labels={n.labels} series={series}><LineChart label="Pictures" labels={n.labels} series={series} /></ChartCard>
                <Card title="Why one was made again" note={n.pictures ? `${n.repeats} of ${n.pictures} in 6 months. Learn from it, do not look for who` : 'Last 6 months'}>{n.why.length ? <BarList rows={n.why} /> : <p className="flex gap-2.5"><RotateCcw aria-hidden className="shrink-0" />None was made again.</p>}</Card>
            </div>
            <div className="mt-4 flex flex-wrap gap-2.5">{b.may.register && <Button quiet icon={ClipboardList} onClick={() => router.visit('/centre/imaging/register')}>Register of radiation</Button>}{b.may.setUp && <Button quiet icon={Settings2} onClick={() => router.visit('/centre/imaging/setup')}>Machines and pictures</Button>}</div>
            {!b.may.plan && b.waiting.length > 0 && <p className="mt-3 text-mute"><Pill area="setup">Note</Pill> The desk or the radiographer gives the times.</p>}
        </CentreShell>
    );
}
