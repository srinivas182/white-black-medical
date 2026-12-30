import { newKey } from '@bwm/domain/bill';
import { shortTime } from '@bwm/domain/bed-board';
import { leaveHead, leaveLook, leaveOpen, leaveOrder, leavesSoon, rideKinds, type LeavePage, type LeaveRow, type RideKind } from '@bwm/domain/hospital-jobs';
import { router, useForm } from '@inertiajs/react';
import { Car, Check, DoorOpen, Hand, Hourglass, House, LogOut, Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { AskJob, JobTabs } from '@/kit/jobs';
import { List } from '@/kit/List';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Few } from '@/kit/review';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Hold({ r, reasons, onDone }: { r: LeaveRow; reasons: LeavePage['reasons']; onDone: () => void }) {
    const form = useForm({ reason: '', words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/jobs/leaving/${r.id}/hold`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What holds this person back?" options={reasons.map((x) => [x.id, x.name] as [string, string])} value={form.data.reason} onPick={(v) => { form.setData('reason', v); form.clearErrors(); }} error={form.errors.reason} />
            <Field label="What has to happen?" unit="can stay empty" htmlFor="h-words" error={form.errors.words}><input id="h-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div></form>
    );
}

function Ride({ r, onDone }: { r: LeaveRow; onDone: () => void }) {
    const form = useForm({ kind: r.ride?.kind ?? ('' as RideKind | ''), words: r.ride?.words ?? '', at: r.ride?.at?.replace(' ', 'T') ?? '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, at: d.at ? d.at.replace('T', ' ') : null } as never)); form.post(`/centre/jobs/leaving/${r.id}/ride`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="How does this person come home?" options={Object.entries(rideKinds) as [RideKind, string][]} value={form.data.kind} onPick={(v) => { form.setData('kind', v); form.clearErrors(); }} error={form.errors.kind} />
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Who comes, and which number?" unit="can stay empty" htmlFor="r-words" error={form.errors.words}><input id="r-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field><Field label="When?" unit="can stay empty" htmlFor="r-at" error={form.errors.at}><input id="r-at" type="datetime-local" value={form.data.at} onChange={(e) => form.setData('at', e.target.value)} /></Field></div>
            <p className="text-mute">Nobody is called or booked by this. A person does that.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div></form>
    );
}

function One({ r, b }: { r: LeaveRow; b: LeavePage }) {
    const [does, setDoes] = useState<'' | 'hold' | 'ride' | 'job'>('');
    const look = leaveLook(r);
    const open = leaveOpen(r);
    const done = () => setDoes('');
    return (
        <li aria-label={r.name} data-area={look.area} className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2.5"><div className="min-w-52 flex-1"><h3 className="text-2xl break-words">{r.name}</h3><p className="text-mute">File {r.number}{r.place && `, ${r.place}`}</p></div><Pill area={look.area}>{look.words}</Pill></div>
            <p className="mt-2 text-lg font-semibold">{r.may ? `May go since ${when(r.may)}, that is ${shortTime(r.waits ?? 0)}` : r.likely ? `Most likely ${day(r.likely)}. A doctor has not said it yet` : 'No doctor has said "may go" yet'}</p>
            {r.holds.length > 0 && <ul className="mt-3 grid gap-2">{r.holds.map((h) => <li key={h.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#fff1cf] p-3.5"><TriangleAlert size={22} aria-hidden className="shrink-0" /><div className="min-w-48 flex-1 break-words"><b>{h.name}</b>{h.words && <p>{h.words}</p>}<p className="text-mute">Since {shortTime(h.minutes)}, {h.by}{h.who && `. ${h.who} can solve it`}</p></div>{b.can.write && <Button quiet icon={Check} className={small} aria-label={`Solved for ${r.name}: ${h.name}`} onClick={() => router.post(`/centre/jobs/holds/${h.id}/solved`, {}, { preserveScroll: true })}>Solved</Button>}</li>)}</ul>}
            {open.length > 0 && <ul className="mt-3 grid gap-1">{open.map((o) => <li key={o} className="flex items-start gap-2"><Hourglass size={18} aria-hidden className="mt-1 shrink-0 text-mute" />{o}</li>)}</ul>}
            {r.ride && <p className="mt-3 flex items-start gap-2 break-words"><Car size={20} aria-hidden className="mt-0.5 shrink-0 text-k" /><span><b>{rideKinds[r.ride.kind]}</b>{r.ride.at && `, ${when(r.ride.at)}`}{r.ride.words && `. ${r.ride.words}`}</span></p>}
            {r.jobs.map((j, i) => <p key={i} className="mt-2 flex items-center gap-2"><Hand size={20} aria-hidden className="shrink-0 text-k" />{j.kind}: {j.state === 'open' ? 'nobody has taken it yet' : 'somebody has it'}</p>)}
            {does === 'hold' ? <Hold r={r} reasons={b.reasons} onDone={done} /> : does === 'ride' ? <Ride r={r} onDone={done} /> : does === 'job' ? <AskJob kinds={b.kinds} people={[]} stay={r} onDone={done} /> : <div className="mt-3 flex flex-wrap gap-2.5">
                {b.can.write && b.reasons.length > 0 && <Button quiet icon={Plus} className={small} aria-label={`Something holds back: ${r.name}`} onClick={() => setDoes('hold')}>Something holds back</Button>}
                {b.can.write && <Button quiet icon={Car} className={small} aria-label={`The way home: ${r.name}`} onClick={() => setDoes('ride')}>{r.ride ? 'Change the way home' : 'The way home'}</Button>}
                {b.can.ask && b.kinds.length > 0 && <Button quiet icon={Hand} className={small} aria-label={`Ask a porter: ${r.name}`} onClick={() => setDoes('job')}>Ask a porter</Button>}
                {b.can.paper && <Button quiet icon={House} className={small} aria-label={`Page for home: ${r.name}`} onClick={() => router.visit(`/centre/going-home/${r.id}`)}>Page for home</Button>}</div>}
        </li>
    );
}

/** Who may go, and what holds them back. It solves nothing by itself, and nobody is sent home by it. */
export default function Leaving({ board: b, ...frame }: CentreFrame & { board: LeavePage }) {
    const { stale } = useLive('board', b, 30);
    const [show, setShow] = useState<'soon' | 'held' | 'all'>('soon');
    const rows = leaveOrder(b.rows).filter((r) => show === 'all' || (show === 'held' ? r.holds.length > 0 : leavesSoon(r, b.today)));
    const head = leaveHead(b.rows);
    const may = b.rows.filter((r) => r.may);
    const series = [{ name: 'Hours', values: b.chart.hours }];
    return (
        <CentreShell at="leaving" title="Who can go home" frame={frame}>
            <JobTabs at="leaving" can={{ jobs: frame.jobs != null, setup: b.can.setup }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></section>
            <Tiles tiles={[{ area: 'money', icon: DoorOpen, value: String(may.length), label: 'May go now' }, { area: 'store', icon: TriangleAlert, value: String(b.rows.filter((r) => r.holds.length > 0).length), label: 'Something holds back' }, { area: 'support', icon: Hourglass, value: may.length ? shortTime(Math.max(...may.map((r) => r.waits ?? 0))) : 'None', label: 'Waits longest' }, { area: 'centres', icon: LogOut, value: String(b.gone), label: 'Went home today' }]} />
            {b.reasons.length === 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>No reasons yet.</b> Your hospital writes what can hold people back, and who can solve it. None come from us.</p>}
            <div className="mt-4"><Chips label="Show" options={[['soon', 'Now or soon'], ['held', 'Something holds back'], ['all', 'Everybody here']] as ['soon' | 'held' | 'all', string][]} value={show} onPick={setShow} /></div>
            <div className="mt-4">{rows.length === 0 ? <Card title="Nobody here"><p>Choose another button.</p></Card> : <Few key={show} all={rows} most={8} what="people">{(r) => <One key={r.id} r={r} b={b} />}</Few>}</div>
            {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more in wards where you do not work now.</p>}
            <div className="mt-6 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="From may go to gone" note="Hours, the middle of each day" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="Hours from may go to gone" labels={b.chart.labels} series={series} /></ChartCard>
                <Card area="store" title="What held people back" note="In 28 days. Two reasons at the same time both count"><List rows={b.why} id={(w) => w.name} caption="What held people back" empty="Nothing yet." columns={[{ title: 'Why', cell: (w) => <b className="break-words">{w.name}</b> }, { title: 'People', right: true, cell: (w) => w.people }, { title: 'Hours', right: true, cell: (w) => w.hours }]} /></Card></div>
            <p className="mt-4 text-mute">"May go" is only said by whoever treats. This page hurries nobody.</p>
        </CentreShell>
    );
}
