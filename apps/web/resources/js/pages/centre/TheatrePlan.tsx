import { newKey } from '@bwm/domain/bill';
import { theatreSides } from '@bwm/domain/theatre';
import { hoursOf, lengthOf, nextFree, placeOf, planHead, slotLook, type Place, type PlanPage, type PlanRow, type PlanWait } from '@bwm/domain/theatre-count';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, ChevronLeft, ChevronRight, CircleAlert, Clock, DoorOpen, OctagonX, Siren } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { loud } from '@/kit/scan';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Errors = Record<string, string | undefined>;
type Pick = { id: string; name: string; what: string; row?: PlanRow; wait?: PlanWait };
const next = (d: string, by: number) => new Date(Date.parse(`${d}T12:00:00Z`) + by * 86_400_000).toISOString().slice(0, 10);

function Put({ p, x, onDone }: { p: PlanPage; x: Pick; onDone: () => void }) {
    const rooms = p.places.filter((r) => r.kind === 'room');
    const tools = p.places.filter((r) => r.kind === 'tool');
    const own = x.wait?.at && x.wait.at.slice(0, 10) === p.day ? x.wait.at.slice(11) : '';
    const form = useForm({ case: x.id, room: x.row?.room ?? '', day: p.day, time: x.row?.from.slice(11) ?? own, minutes: x.row ? String(lengthOf(x.row)) : '', team: x.row?.team ?? [] as string[], tools: x.row?.tools ?? [] as string[], anyway: '', key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    const set = (more: Partial<typeof d>) => { form.setData((o) => ({ ...o, ...more })); form.clearErrors(); };
    const flip = (k: 'team' | 'tools', id: string) => set({ [k]: d[k].includes(id) ? d[k].filter((i) => i !== id) : [...d[k], id] });
    return (
        <Card area="support" title={`Plan: ${x.name}`} note={x.what} className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((o) => ({ ...o, from: o.day && o.time ? `${o.day} ${o.time}` : null }) as never); form.post('/centre/theatre/plan', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); }, onError: (err) => { if (err.clash) loud(); } }); }}>
                <Chips label="Which room?" about="Room" options={rooms.map((r) => [r.id, r.name])} value={d.room} onPick={(room) => set({ room, ...(d.time ? {} : { time: nextFree(p, room) }) })} error={e.room} />
                <div className="grid gap-3 sm:grid-cols-3"><Field label="Day" htmlFor="p-day"><input id="p-day" type="date" value={d.day} onChange={(ev) => set({ day: ev.target.value })} /></Field><Field label="Begins" htmlFor="p-time" error={e.from}><input id="p-time" type="time" value={d.time} onChange={(ev) => set({ time: ev.target.value })} /></Field><Field label="Minutes in the room" htmlFor="p-min" error={e.minutes}><input id="p-min" inputMode="numeric" maxLength={4} autoComplete="off" value={d.minutes} onChange={(ev) => set({ minutes: ev.target.value.replace(/\D/g, '') })} /></Field></div>
                <fieldset><legend className="mb-1.5 font-semibold">Who is there besides {x.row?.surgeon ?? x.wait?.surgeon}?</legend><div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">{p.people.filter((m) => m.name !== (x.row?.surgeon ?? x.wait?.surgeon)).map((m) => <Tick key={m.id} on={d.team.includes(m.id)} onFlip={() => flip('team', m.id)}>{m.name}{m.away && ' (away on this day)'}</Tick>)}</div>{wrong(e.team)}</fieldset>
                {tools.length > 0 && <fieldset><legend className="mb-1.5 font-semibold">What is needed, and there is only one of it?</legend><div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">{tools.map((t) => <Tick key={t.id} on={d.tools.includes(t.id)} onFlip={() => flip('tools', t.id)}>{t.name}</Tick>)}</div>{wrong(e.tools)}</fieldset>}
                {x.wait?.told && <p className="rounded-2xl bg-[#e8ecff] p-3.5">This person waits at home. A new time goes out as a message, with the new hours without food.</p>}
                {e.clash && <div role="alert" className="rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4"><p className="flex items-center gap-2 font-head text-xl font-bold text-bad"><OctagonX size={26} aria-hidden />This does not fit</p><p className="mt-1 break-words">{e.clash}</p><div className="mt-3 grid gap-3"><Field label="Does it have to be then all the same? Why?" htmlFor="p-anyway"><input id="p-anyway" maxLength={200} autoComplete="off" value={d.anyway} onChange={(ev) => form.setData('anyway', ev.target.value)} /></Field></div></div>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>{e.clash ? (d.anyway.trim().length >= 5 ? 'Put it in all the same' : 'Try again') : 'Put it into the plan'}</Button></div>
            </form>
        </Card>
    );
}

function PlaceForm({ x, onDone }: { x: Place | null; onDone: () => void }) {
    const form = useForm({ id: x?.id ?? null, kind: x?.kind ?? ('' as 'room' | 'tool' | ''), name: x?.name ?? '', minutes: String(x?.minutes ?? 0) });
    const e = form.errors as Errors;
    return <form noValidate className="mt-2 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/theatre/plan/places', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>{!x && <Chips label="What is it?" about="Kind" options={[['room', 'A room'], ['tool', 'A tool, and there is only one']]} value={form.data.kind} onPick={(kind) => { form.setData('kind', kind); form.clearErrors(); }} error={e.kind} />}<Field label="Name" htmlFor="pl-name" error={e.name}><input id="pl-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(ev) => { form.setData('name', ev.target.value); form.clearErrors(); }} /></Field><Field label="Minutes between two operations" unit="for cleaning. Your hospital says it" htmlFor="pl-min" error={e.minutes}><input id="pl-min" inputMode="numeric" maxLength={3} autoComplete="off" value={form.data.minutes} onChange={(ev) => form.setData('minutes', ev.target.value.replace(/\D/g, ''))} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => onDone()}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button>{x && <Button quiet onClick={() => router.post(`/centre/theatre/plan/places/${x.id}/off`, {}, { preserveScroll: true, onSuccess: () => onDone() })}>Off the list</Button>}</div></form>;
}

function Places({ p }: { p: PlanPage }) {
    const [open, setOpen] = useState<string | null>(null);
    return <Card title="Rooms and tools" note="Tools only when there is one of them">{p.places.length > 0 && <ul className="grid gap-2">{p.places.map((x) => <li key={x.id} className="border-b border-line pb-2 last:border-0"><div className="flex flex-wrap items-center gap-2"><p className="min-w-40 flex-1 break-words"><b>{x.name}</b><span className="block text-mute">{x.kind === 'room' ? 'Room' : 'Tool'}, {x.minutes} min between</span></p>{open !== x.id && <Button quiet className={small} aria-label={`Change ${x.name}`} onClick={() => setOpen(x.id)}>Change</Button>}</div>{open === x.id && <PlaceForm x={x} onDone={() => setOpen(null)} />}</li>)}</ul>}{open === 'new' ? <PlaceForm x={null} onDone={() => setOpen(null)} /> : <Button quiet className="mt-3" onClick={() => setOpen('new')}>Add a room or a tool</Button>}</Card>;
}

/** Rooms from top to bottom, hours from left to right. The same stands below as a list. */
function Lanes({ p, onOpen }: { p: PlanPage; onOpen: (r: PlanRow) => void }) {
    const rooms = p.places.filter((x) => x.kind === 'room');
    const h = hoursOf(p.day, p.rows);
    const hours = Array.from({ length: h.last - h.first + 1 }, (_, i) => h.first + i);
    const colours = { planned: 'bg-[#e8ecff] border-[#3d55e0]', late: 'bg-[#fff1cf] border-[#8f6400]', in: 'bg-[#ffe4f0] border-[#c2246f]', over: 'bg-[#ffe8dc] border-[#bf4a0c]', out: 'bg-[#e2f5ec] border-[#0c7a54]' };
    return (
        <div className="hidden lg:block"><div className="mr-3 ml-32 flex justify-between text-[0.95rem] text-mute" aria-hidden>{hours.map((x) => <span key={x} className="num w-0 -translate-x-1/2">{String(x).padStart(2, '0')}</span>)}</div>
            {rooms.map((r) => <div key={r.id} className="flex items-stretch border-t border-line"><p className="w-32 shrink-0 self-center py-2 pr-2 font-head font-bold break-words">{r.name}</p><div className="relative mr-3 h-20 min-w-0 flex-1" style={{ backgroundImage: 'linear-gradient(to right, var(--color-line) 1px, transparent 1px)', backgroundSize: `${100 / (h.last - h.first)}% 100%` }}>{p.rows.filter((x) => x.room === r.id).map((x) => { const at = placeOf(p.day, x, h); return <button key={x.id} type="button" title={`${x.name}, ${x.from.slice(11)} to ${x.till.slice(11)}`} aria-label={`Show ${x.name}, ${x.from.slice(11)} to ${x.till.slice(11)}${x.clashes.length ? ', does not fit' : ''}`} onClick={() => onOpen(x)} style={{ left: `${at.left}%`, width: `${at.width}%` }} className={`absolute inset-y-1.5 overflow-hidden rounded-xl border-2 px-2 text-left ${colours[x.state]} ${x.clashes.length ? '!border-[3px] !border-bad' : ''}`}><b className="flex items-center gap-1 truncate">{x.clashes.length > 0 && <CircleAlert size={16} aria-hidden className="shrink-0 text-bad" />}{x.name}</b><span className="block truncate text-[0.95rem]">{x.from.slice(11)} to {x.till.slice(11)}</span></button>; })}</div></div>)}
        </div>
    );
}

export default function TheatrePlan({ plan: p, ...frame }: CentreFrame & { plan: PlanPage }) {
    const [pick, setPick] = useState<Pick | null>(null);
    const head = planHead(p);
    const rooms = p.places.filter((r) => r.kind === 'room');
    const name = (id: string) => p.people.find((m) => m.id === id)?.name ?? p.places.find((t) => t.id === id)?.name ?? 'Somebody who is not here any more';
    const go = (d: string) => router.get('/centre/theatre/plan', { day: d }, { preserveState: false });
    const show = (r: PlanRow) => document.getElementById(`row-${r.id}`)?.scrollIntoView({ block: 'center' });
    const take = (x: Pick) => { setPick(x); window.scrollTo(0, 0); };
    const minutes = p.rows.reduce((n, r) => n + lengthOf(r), 0);
    const series = [{ name: 'Planned', values: p.chart.planned }, { name: 'Real', values: p.chart.real }];
    return (
        <CentreShell at="theatre" title="Plan of the rooms" frame={frame}>
            <div className="mb-4 flex flex-wrap items-end gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button><Button quiet icon={ChevronLeft} aria-label="Day before" onClick={() => go(next(p.day, -1))} /><input type="date" aria-label="Day of the plan" className="!w-auto" value={p.day} onChange={(e) => e.target.value && go(e.target.value)} /><Button quiet icon={ChevronRight} aria-label="Next day" onClick={() => go(next(p.day, 1))} />{p.day !== p.today && <Button quiet onClick={() => go(p.today)}>Today</Button>}</div>
            {pick ? <Put key={pick.id} p={p} x={pick} onDone={() => setPick(null)} /> : <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><p>{day(p.day)}</p><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>}
            <Tiles tiles={[{ area: 'centres', icon: CalendarClock, value: String(p.rows.length), label: 'Planned' }, { area: 'store', icon: CircleAlert, value: String(p.rows.filter((r) => r.clashes.length).length), label: 'Do not fit' }, { area: 'day', icon: Clock, value: String(p.waits.length), label: 'Without a room' }, { area: 'support', icon: DoorOpen, value: `${Math.floor(minutes / 60)} h ${minutes % 60} min`, label: 'Planned time', note: rooms.length === 1 ? '1 room' : `${rooms.length} rooms` }]} />
            {rooms.length > 0 && <Card title="The day" className="mt-4">{p.rows.length > 0 && <Lanes p={p} onOpen={show} />}
                <div className="grid gap-5 lg:mt-5 lg:grid-cols-2">{rooms.map((r) => { const rows = p.rows.filter((x) => x.room === r.id); return <section key={r.id} className="min-w-0"><h3 className="mb-2 text-xl">{r.name}</h3>{rows.length === 0 ? <p className="text-mute">Free the whole day.</p> : <ol className="grid gap-3">{rows.map((x) => { const s = slotLook[x.state]; return <li key={x.id} id={`row-${x.id}`} className={`rounded-2xl border-[1.5px] p-3.5 ${x.clashes.length ? 'border-[3px] border-bad' : 'border-line'}`}><div className="flex flex-wrap items-start justify-between gap-2"><p className="num font-head text-xl font-bold">{x.from.slice(11)} to {x.till.slice(11)}</p><span className="flex flex-wrap gap-1.5">{x.urgent && <Pill area="store" icon={Siren}>Emergency</Pill>}<Pill area={s.area}>{s.words}</Pill></span></div><p className="break-words"><b className="font-head text-lg">{x.name}</b>{x.open && <span className="block">{x.what}, <b>{theatreSides[x.side]}</b></span>}</p><p className="break-words text-mute">{[x.surgeon, ...x.team.map(name)].join(', ')}{x.tools.length > 0 && `. With: ${x.tools.map(name).join(', ')}`}</p>{x.began && <p>In the room {x.began.slice(11)}{x.ended && `, out ${x.ended.slice(11)}`}</p>}
                    {x.clashes.length > 0 && <div className="mt-2 rounded-2xl bg-[#fff5f6] p-3"><ul className="grid gap-1 font-semibold text-bad">{x.clashes.map((c) => <li key={c} className="break-words">{c}</li>)}</ul>{x.anyway && <p className="break-words">All the same: {x.anyway}</p>}</div>}
                    {x.open && <div className="mt-2 flex flex-wrap gap-2"><Button quiet className={small} aria-label={`Open ${x.name}`} onClick={() => router.visit(`/centre/theatre/${x.id}`)}>Open</Button>{p.can.plan && x.state !== 'out' && <><Button quiet={x.clashes.length === 0} className={small} aria-label={`Move ${x.name}`} onClick={() => take({ id: x.id, name: x.name, what: x.what, row: x })}>Move</Button><Button quiet className={small} aria-label={`Out of the plan: ${x.name}`} onClick={() => router.post(`/centre/theatre/plan/${x.id}/off`, {}, { preserveScroll: true })}>Out of the plan</Button></>}</div>}</li>; })}</ol>}</section>; })}</div></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Without a room" note="Emergencies first">{p.waits.length === 0 ? <p>Nobody waits.</p> : <ul className="grid gap-3">{[...p.waits].sort((a, b) => Number(b.urgent) - Number(a.urgent)).map((w) => <li key={w.id} className="flex flex-wrap items-center gap-2 border-b border-line pb-3 last:border-0"><div className="min-w-44 flex-1 break-words"><p><b className="font-head text-lg">{w.name}</b>{w.urgent && <span className="ml-2 inline-block"><Pill area="store" icon={Siren}>Emergency</Pill></span>}</p><p>{w.what}, <b>{theatreSides[w.side]}</b></p><p className="text-mute">{w.surgeon}, {day(w.day)}{w.at && `, ${w.at.slice(11)}`}</p></div>{p.can.plan && rooms.length > 0 && <Button quiet={!w.urgent} className={small} aria-label={`Plan ${w.name}`} onClick={() => take({ id: w.id, name: w.name, what: w.what, wait: w })}>Plan</Button>}</li>)}</ul>}</Card>
                <div className="grid min-w-0 gap-4">{p.can.places && <Places p={p} />}<ChartCard title="Planned and real time" note="Minutes in the rooms, last 14 days. Only operations with both times" labels={p.chart.labels} series={series}><ColumnChart side label="Planned and real time" labels={p.chart.labels} series={series} /></ChartCard></div>
            </div>
        </CentreShell>
    );
}
