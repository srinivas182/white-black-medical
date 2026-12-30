import type { Area } from '@bwm/design';
import { ago, badMinutesAllowed, goodShare, watchAim, watchHead, type AlarmLine, type CellLine, type DutyWeek, type WatchPage } from '@bwm/domain/watch';
import { router, useForm } from '@inertiajs/react';
import { BellRing, Check, CircleAlert, Clock, Hand, HeartPulse, Moon, Phone, Siren, X } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { CellPill } from '@/kit/cells';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Story({ a }: { a: AlarmLine }) {
    return (
        <ul className="mt-3 grid gap-1.5 border-t border-line pt-3">
            {a.calls.map((c, i) => <li key={`c${i}`}><b>{c.name}</b> {c.arrived ? 'was called' : 'could not be called, the message did not go out'} <span className="text-mute">{c.at}</span></li>)}
            {a.notes.map((n, i) => <li key={`n${i}`} className="break-words"><b>{n.by}</b> {n.words} <span className="text-mute">{n.at}</span></li>)}
            {a.calls.length + a.notes.length === 0 && <li>Nobody was called yet.</li>}
        </ul>
    );
}

/** One alarm that is open. Take it first, then the steps. */
function Open({ a }: { a: AlarmLine }) {
    const [writing, setWriting] = useState(false);
    const [story, setStory] = useState(false);
    const [over, setOver] = useState(false);
    const [busy, setBusy] = useState(false);
    const area: Area = a.level === 'now' ? 'store' : 'day';
    return (
        <li data-area={area} className={`rounded-2xl border-2 p-4 ${a.takenBy ? 'border-line' : 'border-k bg-k-tint'}`}>
            <div className="flex flex-wrap items-center gap-2"><h3 className="min-w-0 flex-1 text-xl break-words">{a.title}</h3><Pill area={area} icon={a.level === 'now' ? Siren : Clock}>{a.level === 'now' ? 'Day and night' : 'In the daytime'}</Pill></div>
            <p className="break-words">{a.words}. <span className="text-mute">Since {a.began}, {ago(a.minutes)}</span></p>
            <p className="mt-1 font-semibold">{a.takenBy ? a.mine ? 'You have it.' : `${a.takenBy} has it.` : 'Nobody has it yet.'}</p>
            {a.hospital && <div className="mt-3 grid gap-1 rounded-2xl bg-white p-3.5 ring-[1.5px] ring-line"><p className="break-words"><b>{a.hospital.by}:</b> {a.hospital.words}</p><a href={`tel:${a.hospital.phone.replace(/[^\d+]/g, '')}`} className="num inline-flex min-h-11 items-center gap-2 text-2xl font-bold"><Phone size={22} aria-hidden />{a.hospital.phone}</a>{!a.hospital.real && <p className="font-semibold">Only practised. Nothing is broken.</p>}{a.hospital.back !== null && <p>The hospital was called back {a.hospital.back < 1 ? 'in less than a minute' : `after ${ago(a.hospital.back)}`}.</p>}</div>}
            <ol className="mt-3 grid gap-2">{a.todo.map((t, i) => <li key={t} className="flex gap-2.5"><span className="grid size-7 shrink-0 place-items-center rounded-lg bg-white font-head font-bold ring-[1.5px] ring-line" aria-hidden>{i + 1}</span><span className="min-w-0">{t}</span></li>)}</ol>
            {over ? <WordsForm path={`/hq/on-call/${a.id}/over`} name="words" label="What was it, and what helped? The hospital reads it" button="It is over" onDone={() => setOver(false)} /> : writing ? <WordsForm path={`/hq/on-call/${a.id}/note`} name="words" label="What did you find?" button="Write it down" onDone={() => setWriting(false)} /> : (
                <div className="mt-4 flex flex-wrap gap-2.5">
                    {!a.mine && <Button icon={Hand} disabled={busy} quiet={a.takenBy !== null} className="max-sm:w-full" aria-label={`${a.takenBy ? 'Take it over' : 'I take it'}: ${a.title}`} onClick={() => router.post(`/hq/on-call/${a.id}/take`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{a.takenBy ? 'Take it over' : 'I take it'}</Button>}
                    <Button quiet aria-label={`Write a note: ${a.title}`} onClick={() => setWriting(true)}>Write a note</Button>
                    {a.hospital && a.takenBy !== null && <Button quiet icon={Check} aria-label={`It is over: ${a.title}`} onClick={() => setOver(true)}>It is over</Button>}
                    <Button quiet aria-expanded={story} aria-label={`What happened: ${a.title}`} onClick={() => setStory(!story)}>{story ? 'Hide what happened' : 'What happened'}</Button>
                </div>
            )}
            {story && <Story a={a} />}
        </li>
    );
}

function Explain({ a }: { a: AlarmLine }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="rounded-2xl border-[1.5px] border-warn bg-[#fffaf0] p-3.5">
            <b className="font-head text-lg">{a.title}</b>
            <p className="break-words">{a.words}. <span className="text-mute">{a.began}, it took {ago(a.minutes)}</span></p>
            {open ? <WordsForm path={`/hq/on-call/${a.id}/explain`} name="words" label="What was it, and what helped?" button="Save" onDone={() => setOpen(false)} /> : <Button quiet className={`${small} mt-2.5`} aria-label={`Say what it was: ${a.title}`} onClick={() => setOpen(true)}>Say what it was</Button>}
        </li>
    );
}

function Past({ a }: { a: AlarmLine }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="flex min-h-11 w-full flex-wrap items-center gap-x-3 gap-y-1 text-left"><b className="min-w-0 flex-1 font-head text-lg break-words">{a.title}</b><span className="text-mute">{a.began}, {ago(a.minutes)}</span></button>
            {a.lesson && <p className="break-words">{a.lesson}</p>}
            <p className="text-mute">{a.takenBy ? `${a.takenBy} took it after ${a.takenAfter === 0 ? 'less than a minute' : ago(a.takenAfter ?? 0)}` : 'It ended by itself'}</p>
            {open && <Story a={a} />}
        </li>
    );
}

function Week({ w, people, may }: { w: DutyWeek; people: WatchPage['people']; may: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ first: w.firstId ?? '', second: w.secondId ?? '' });
    const when = w.now ? 'This week' : `From ${day(w.start)}`;
    const pick = (k: 'first' | 'second', label: string, none: string) => (
        <Field label={label} htmlFor={`${k}-${w.start}`} error={form.errors[k]}><select id={`${k}-${w.start}`} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }}><option value="">{none}</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}, {p.role}{p.nights > 0 ? `, ${p.nights} ${p.nights === 1 ? 'night' : 'nights'} woken` : ''}</option>)}</select></Field>
    );
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${w.first ? 'border-line' : 'border-warn bg-[#fffaf0]'}`}>
            <div className="flex flex-wrap items-center gap-2.5">
                <div className="min-w-40 flex-1"><b className="font-head">{when}</b><span className="block break-words">{w.first ?? 'Nobody yet'}<span className="text-mute">{w.first && (w.second ? `, then ${w.second}` : ', nobody after that')}</span></span></div>
                {may && !open && <Button quiet className={small} aria-label={`${w.first ? 'Change' : 'Plan'}: ${when}`} onClick={() => setOpen(true)}>{w.first ? 'Change' : 'Plan'}</Button>}
            </div>
            {open && <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.put(`/hq/on-call/weeks/${w.start}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); }}>
                {pick('first', 'Is called first', 'Choose a person')}{pick('second', 'Comes next, after 10 minutes', 'Nobody')}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
            </form>}
        </li>
    );
}

const cellWords = (c: CellLine): string => [c.used === null ? null : `${c.used} centres`, c.version && `version ${c.version}`].filter(Boolean).join(', ');

export default function OnCall({ page: p, ...frame }: HqFrame & { page: WatchPage }) {
    const [busy, setBusy] = useState(false);
    const [all, setAll] = useState(false);
    const head = watchHead(p);
    const bad = p.checks.filter((c) => !c.ok);
    const shares = [{ name: 'Broke', values: p.hours.errors }, { name: 'Slow', values: p.hours.slow }];
    const pages = [{ name: 'Pages', values: p.hours.pages }];
    const nights = [{ name: 'At night, 20 to 7', values: p.nights.chart.night }, { name: 'In the daytime', values: p.nights.chart.day }];
    const percent = (n: number) => `${n}%`;
    return (
        <HqShell at="watch" title="On call" frame={frame}>
            <section data-area={head.state === 'good' ? 'money' : head.state === 'bad' ? 'store' : 'day'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>
                <Button quiet icon={BellRing} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => router.post('/hq/on-call/test', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Send a test alarm</Button>
            </section>
            <Tiles tiles={[
                { area: 'store', icon: Siren, value: String(p.open.length), label: 'Alarms now', note: p.toExplain.length ? `${p.toExplain.length} to explain` : undefined },
                { area: p.good.share !== null && p.good.share < watchAim ? 'day' : 'money', icon: HeartPulse, value: goodShare(p.good.share), label: 'Good minutes', note: `30 days. The aim is ${watchAim}%` },
                { area: 'support', icon: Hand, value: p.answered === null ? 'None yet' : ago(p.answered), label: 'Until somebody has it', note: 'Half are faster, 90 days' },
                { area: 'control', icon: Moon, value: String(p.perWeek), label: 'Day and night alarms', note: 'Last 7 days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {(p.open.length > 0 || p.toExplain.length > 0) && <Card title="Now">
                        {p.open.length > 0 && <ul className="grid gap-3">{p.open.map((a) => <Open key={a.id} a={a} />)}</ul>}
                        {p.toExplain.length > 0 && <><h3 className="mt-4 mb-2 text-lg">Over, but what was it?</h3><ul className="grid gap-3">{p.toExplain.map((a) => <Explain key={a.id} a={a} />)}</ul></>}
                    </Card>}
                    <ChartCard title="Pages that broke or were slow" note="Of 100 pages, last 24 hours" first="Hour" labels={p.hours.labels} series={shares} format={percent}><LineChart label="Pages that broke or were slow" labels={p.hours.labels} series={shares} format={percent} /></ChartCard>
                    <ChartCard title="Pages opened" note="By everybody, last 24 hours. Only how many" first="Hour" labels={p.hours.labels} series={pages}><ColumnChart label="Pages opened" labels={p.hours.labels} series={pages} /></ChartCard>
                    <Card title="Earlier alarms" note="What it was, and who had it">{p.past.length ? <ul className="grid gap-3">{(all ? p.past : p.past.slice(0, 5)).map((a) => <Past key={a.id} a={a} />)}</ul> : <p>None yet.</p>}
                        {!all && p.past.length > 5 && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {p.past.length - 5} more</Button>}
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {(p.nights.real > 0 || p.nights.practised > 0) && <ChartCard title="Hospitals that called" note={`${p.nights.real} for real, ${p.nights.practised} practised, in 6 months. Minutes until somebody had it, half are faster`} first="Month" labels={p.nights.chart.labels} series={nights}><ColumnChart label="Minutes until somebody had the call of a hospital" labels={p.nights.chart.labels} series={nights} side />{p.nights.back !== null && <p className="mt-2">Half of them were called back within <b>{ago(p.nights.back)}</b>.</p>}</ChartCard>}
                    <Card title="Who is on call" note="From Monday 08:00. Called first, then after 10 minutes the second, after 20 minutes all super admins">
                        <ul className="grid gap-2.5">{p.weeks.map((w) => <Week key={w.start} w={w} people={p.people} may={p.mayPlan} />)}</ul>
                        <p className="mt-3 text-mute">Woken at night? Then the next day begins later. The law asks for 12 hours of rest.</p>
                    </Card>
                    <Card title="What the program looks at" note={bad.length ? `${bad.length} not fine` : 'Each minute'}>
                        {p.checks.length > 1 ? <ul className="grid gap-2">{p.checks.map((c) => <li key={c.key} className="flex gap-2.5">{c.ok ? <Check size={20} aria-label="Fine" className="mt-0.5 shrink-0 text-good" /> : <X size={20} aria-label="Not fine" className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 break-words"><b>{c.title}</b><span className="block text-mute">{c.words}</span></span></li>)}</ul> : <p className="flex gap-2.5"><CircleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />It has not looked yet. The timer of the server starts it.</p>}
                    </Card>
                    <Card title="Good minutes" note="The last 30 days">
                        {p.good.share === null ? <p>Nothing to count yet.</p> : <p><b>{p.good.bad}</b> bad {p.good.bad === 1 ? 'minute' : 'minutes'}, and <b>{p.good.missing}</b> in which nobody looked. For {watchAim}% there may be {badMinutesAllowed()} in 30 days.</p>}
                    </Card>
                    <Card title="What breaks most" note="Last 90 days">{p.kinds.length ? <BarList rows={p.kinds} /> : <p>Nothing yet.</p>}</Card>
                    <Card title="Cells" action={p.mayPlan ? <Button quiet className="!min-h-11" onClick={() => router.visit('/hq/cells')}>Open cells</Button> : undefined}><ul className="grid gap-3">{p.cells.slice(0, 6).map((c) => <li key={c.name} className="flex flex-wrap items-center gap-2"><span className="min-w-0 flex-1 break-words"><b>{c.title}</b><span className="block text-mute">{cellWords(c)}</span></span><CellPill c={c} /></li>)}</ul></Card>
                </div>
            </div>
        </HqShell>
    );
}
