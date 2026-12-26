import { launchHead, share, troubles, type DayRow, type FirstDays, type LaunchCheck, type LaunchDoor, type LaunchPage } from '@bwm/domain/launch';
import { router, useForm } from '@inertiajs/react';
import { Bot, CalendarCheck2, Check, CircleAlert, DoorClosed, DoorOpen, Eye, Hand, Sprout } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

function Mark({ item, onDone }: { item: LaunchCheck; onDone: () => void }) {
    const form = useForm({ done: !item.done, note: '' });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/launch/checks/${item.key}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {!item.done && <Field label="Who confirmed it, and when?" htmlFor={`note-${item.key}`} error={form.errors.note}><input id={`note-${item.key}`} maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => { form.setData('note', e.target.value); form.clearErrors(); }} placeholder="Name, date, where the paper is" /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{item.done ? 'Yes, open it again' : 'Tick it'}</Button></div>
        </form>
    );
}

function Yes({ d, onDone }: { d: LaunchDoor; onDone: () => void }) {
    const form = useForm({ sure: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/launch/${d.key}/yes`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <label className="flex min-h-11 items-center gap-3 font-semibold"><input type="checkbox" className="!size-6 shrink-0" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors(); }} />I have read all {d.of} points, and I stand behind them.</label>
            {wrong(form.errors.sure)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Say yes</Button></div>
        </form>
    );
}

function Door({ d, checks, may }: { d: LaunchDoor; checks: LaunchCheck[]; may: boolean }) {
    const [open, setOpen] = useState<string | null>(null);
    const [act, setAct] = useState<'yes' | 'stop' | null>(null);
    const [shown, setShown] = useState(!d.open && d.waits !== 'The door before this one is not open yet.');
    return (
        <article data-area={d.fell.length ? 'support' : d.open ? 'money' : 'day'} className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start gap-3">
                <IconBox icon={d.open ? DoorOpen : DoorClosed} />
                <div className="min-w-48 flex-1"><h2 className="text-xl">{d.title}</h2><p className="text-mute">{d.note}</p></div>
                <Pill area={d.open ? 'money' : 'setup'} icon={d.open ? DoorOpen : DoorClosed}>{d.open ? 'Open' : 'Shut'}</Pill>
            </div>
            <p className="mt-3 font-semibold">{d.says}{d.since && ` Since ${d.since}.`}</p>
            <div className="mt-2 h-2.5 overflow-hidden rounded-full bg-k-tint" aria-hidden><div className="h-full rounded-full bg-k" style={{ width: `${(100 * d.done) / d.of}%` }} /></div>
            <p className="mt-1.5">{d.done} of {d.of} points are true. {d.yes.length} of {d.needs} people have said yes{d.yes.length > 0 && `: ${d.yes.map((y) => `${y.name}, ${y.at}`).join(' and ')}`}.</p>
            {d.fell.length > 0 && <div role="alert" className="mt-2 rounded-2xl bg-[#fde7ea] p-3"><b>Not true now:</b><ul className="list-disc pl-5">{d.fell.slice(0, 3).map((f) => <li key={f}>{f}</li>)}</ul>{d.fell.length > 3 && <p>And {d.fell.length - 3} more on the list.</p>}</div>}
            {d.stopped && !d.open && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3 break-words"><b>Stopped</b> by {d.stopped.by}, {d.stopped.at}: {d.stopped.words}</p>}
            {!d.open && d.waits && <p className="mt-2 text-mute">{d.waits} Nobody can say yes before.</p>}
            {act === 'yes' && <Yes d={d} onDone={() => setAct(null)} />}
            {act === 'stop' && <WordsForm path={`/hq/launch/${d.key}/stop`} label="Why do we stop?" button="Stop now" onDone={() => setAct(null)} extra={<p>Centres that are open go on. To open the door again, two people have to say yes.</p>} />}
            <div className="mt-3 flex flex-wrap gap-2.5">
                {!act && may && !d.open && !d.waits && !d.mine && <Button icon={Check} aria-label={`Say yes: ${d.title}`} onClick={() => setAct('yes')}>Say yes</Button>}
                {!act && may && d.yes.length > 0 && <Button quiet icon={Hand} aria-label={`Stop: ${d.title}`} onClick={() => setAct('stop')}>Stop</Button>}
                <Button quiet aria-expanded={shown} aria-label={`${shown ? 'Hide' : 'Show'} the list: ${d.title}`} onClick={() => setShown(!shown)}>{shown ? 'Hide the list' : 'Show the list'}</Button>
            </div>
            {!d.open && d.mine && <p className="mt-2 font-semibold">You have said yes. Now somebody else has to.</p>}
            {shown && <ul className="mt-3 grid items-start gap-2.5 lg:grid-cols-2">{checks.map((i) => (
                <li key={i.key} className="rounded-2xl border-[1.5px] border-line p-3.5">
                    <div className="flex flex-wrap items-center gap-3">
                        <span className={`grid size-9 shrink-0 place-items-center rounded-xl border-2 ${i.done ? 'border-[#0b6b45] bg-[#e2f5ec] text-[#0b6b45]' : 'border-line'}`}>{i.done && <Check size={20} aria-hidden />}</span>
                        <div className="min-w-48 flex-1"><b className="font-head text-lg">{i.title}<span className="sr-only">{i.done ? ', done' : ', open'}</span></b><span className="block break-words text-mute">{i.note}</span>{i.by && <span className="block text-mute">{i.by}</span>}</div>
                        {i.auto ? <Pill area="setup" icon={Bot}>Checked for you</Pill> : may && open !== i.key && <Button quiet className={`${small} max-sm:w-full`} onClick={() => setOpen(i.key)} aria-label={`${i.done ? 'Open again' : 'Tick'}: ${i.title}`}>{i.done ? 'Open again' : 'Tick'}</Button>}
                    </div>
                    {open === i.key && <Mark item={i} onDone={() => setOpen(null)} />}
                </li>))}</ul>}
        </article>
    );
}

function Row({ r }: { r: DayRow }) {
    const bad = r.troubles.length > 0;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${bad ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.name}</b>{bad ? <Pill area="day" icon={CircleAlert}>Needs a call</Pill> : <Pill area="money" icon={Check}>Goes well</Pill>}</div>
            <p className="text-mute">Opened {day(r.opened)}</p>
            <dl className="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">{([['Looked', r.looked], ['Booked', r.booked], ['Came', r.came], ['Missed', r.missed]] as const).map(([k, v]) => <div key={k} className="flex justify-between gap-2 sm:block"><dt className="text-mute">{k}</dt><dd className="font-head text-lg font-bold">{v}</dd></div>)}</dl>
            {bad && <ul className="mt-2 grid gap-1.5">{r.troubles.map((t) => <li key={t}><b>{troubles[t].title}{t === 'none' && `: ${r.none}`}{t === 'failed' && `: ${r.failed}`}{t === 'unsent' && `: ${r.unsent}`}.</b> {troubles[t].todo}</li>)}</ul>}
        </li>
    );
}

function First({ f }: { f: FirstDays }) {
    const [only, setOnly] = useState<'bad' | 'all'>(f.numbers.troubles ? 'bad' : 'all');
    const rows = f.rows.filter((r) => only === 'all' || r.troubles.length > 0);
    const [all, setAll] = useState(false);
    const shown = all ? rows : rows.slice(0, 8);
    const more = only === 'all' ? f.more : f.numbers.troubles - rows.length;
    const series = [{ name: 'Opened the page', values: f.days.looked }, { name: 'Booked', values: f.days.booked }];
    return (
        <section aria-labelledby="first" className="mt-7">
            <h2 id="first" className="text-2xl">First days</h2>
            <p className="mb-3 text-mute">Bookings of patients in new centres, last 7 days. Only how many: HQ does not see who books, nor for what.</p>
            <Tiles tiles={[
                { area: 'centres', icon: Sprout, value: String(f.numbers.centres), label: 'New centres' }, { area: 'day', icon: Eye, value: String(f.numbers.looked), label: 'Opened the page' },
                { area: 'money', icon: CalendarCheck2, value: String(f.numbers.booked), label: 'Booked', note: share(f.numbers.booked, f.numbers.looked) }, { area: 'support', icon: CircleAlert, value: String(f.numbers.troubles), label: 'Need a call' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="New centres" note="Who needs a call stands first" action={<Button quiet className={small} onClick={() => router.visit('/hq/starts')}>First steps</Button>}>
                    <div role="group" aria-label="Which centres" className="mb-3 flex flex-wrap gap-2">{([['bad', 'Need a call'], ['all', 'All of them']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k-tint' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{shown.map((r) => <Row key={r.id} r={r} />)}</ul> : <p>{only === 'bad' ? 'Nobody needs a call now.' : 'No new centre yet.'}</p>}
                    {shown.length < rows.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {rows.length - shown.length} more</Button>}
                    {all && more > 0 && <p className="mt-3 text-mute">And {more} more.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="How far people come" note="All new centres, last 7 days">{f.numbers.looked ? <BarList rows={f.way} /> : <p>Nobody has opened a booking page yet.</p>}</Card>
                    <ChartCard title="Per day" note="Last 14 days" first="Day" labels={f.days.labels} series={series}><LineChart label="Opened and booked per day" labels={f.days.labels} series={series} /></ChartCard>
                </div>
            </div>
        </section>
    );
}

export default function Launch({ page: p, ...frame }: HqFrame & { page: LaunchPage }) {
    const head = launchHead(p.doors);
    return (
        <HqShell at="launch" title="Launch" frame={frame}>
            <section data-area={head.area} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></section>
            <div className="mt-4 grid gap-4">{p.doors.map((d) => <Door key={`${d.key}${d.open}${d.done}`} d={d} checks={p.checks.filter((c) => c.door === d.key)} may={p.maySign} />)}</div>
            <First f={p.first} />
        </HqShell>
    );
}
