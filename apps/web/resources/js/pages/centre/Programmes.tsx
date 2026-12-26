import { lateWords, planRows, type PlanBoard, type PlanRow } from '@bwm/domain/programmes';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, CalendarHeart, CalendarPlus, Phone, PhoneCall, Search, Timer, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { PlanPill, Sources } from '@/kit/plans';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Only = 'all' | 'call' | 'late' | 'due' | 'booklet';
const names: Record<Only, string> = { all: 'All', call: 'To call', late: 'Late', due: 'Due now', booklet: 'Copy the booklet' };

function CallForm({ row, calls, onDone }: { row: PlanRow; calls: Record<string, string>; onDone: () => void }) {
    const form = useForm({ result: '', words: '' });
    return (
        <Card area="money" className="mt-4" title={`Call ${row.patient}`} note={`${row.title}: ${row.step}`}>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/programmes/${row.id}/call`, { preserveScroll: true, onSuccess: onDone }); }}>
                {row.phone ? <a href={`tel:${row.phone}`} className="inline-flex min-h-12 items-center gap-2 justify-self-start rounded-2xl border-[1.5px] border-line px-5 font-head text-lg font-bold"><Phone size={20} aria-hidden />{row.phone}</a> : <p>There is no phone number in the file.</p>}
                <p>Ask who is speaking before you say why you call. Be kind: a visit is easily forgotten.</p>
                <fieldset><legend className="mb-1.5 font-semibold">What came of it?</legend><div className="flex flex-wrap gap-2">{Object.entries(calls).map(([k, t]) => <button key={k} type="button" aria-pressed={form.data.result === k} className={chip(form.data.result === k)} onClick={() => { form.setData('result', k); form.clearErrors(); }}>{t}</button>)}</div>{form.errors.result && <p role="alert" className="mt-1.5 font-semibold text-bad">{form.errors.result}</p>}</fieldset>
                <Field label="More about it" unit="if you want" htmlFor="call-words"><input id="call-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

export default function Programmes({ board: b, ...frame }: CentreFrame & { board: PlanBoard }) {
    const n = b.numbers;
    const [only, setOnly] = useState<Only>('all');
    const [kind, setKind] = useState('');
    const [calling, setCalling] = useState<string | null>(null);
    const rows = planRows(b.rows, only, kind);
    const toCall = planRows(b.rows, 'call', '');
    const row = b.rows.find((r) => r.id === calling);
    const call = (id: string) => { setCalling(id); window.scrollTo({ top: 0 }); };
    return (
        <CentreShell at="programmes" title="Care programmes" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{toCall.length ? `${toCall.length} ${toCall.length === 1 ? 'patient needs' : 'patients need'} a call` : 'Nobody is forgotten'}</h2><p className="mt-1 text-lg">{toCall.length ? 'They are late and have no visit booked.' : 'Who is late has a visit already.'} {n.on} on a programme.</p></div>
                {toCall[0] ? <Button icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => call(toCall[0]!.id)}>Call the first</Button> : <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>}
            </section>
            {row && <CallForm key={row.id} row={row} calls={b.calls} onDone={() => setCalling(null)} />}
            <Tiles tiles={[
                { area: 'day', icon: CalendarClock, value: String(n.due), label: 'Due now' }, { area: 'support', icon: TriangleAlert, value: String(n.late), label: 'Late', note: n.lost ? `${n.lost} for over ${b.lostAfter} days` : 'None for long' },
                { area: 'centres', icon: CalendarHeart, value: String(n.booked), label: 'Have a visit' }, { area: 'money', icon: Timer, value: n.inTime === null ? 'None yet' : `${n.inTime}%`, label: 'Done in time', note: 'Last 6 months' },
            ]} />
            <Card title="Who needs somebody" note={b.full ? 'Only the first ones. Work from the top.' : 'The latest first'} className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{(Object.keys(names) as Only[]).filter((k) => k !== 'booklet' || n.booklet > 0).map((k) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{names[k]}</button>)}</div>
                <div className="mb-4 max-w-sm"><Field label="Programme" htmlFor="kind"><select id="kind" value={kind} onChange={(e) => setKind(e.target.value)}><option value="">All programmes</option>{b.kinds.map((k) => <option key={k.key} value={k.key}>{k.title}</option>)}</select></Field></div>
                <List rows={rows} id={(r) => r.id} caption="Patients" empty={b.rows.length ? 'Nobody here. Good.' : 'Nobody is due. Put a patient on a programme from the file of the patient.'} columns={[
                    { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block text-mute">{r.title}: {r.step}{r.more > 0 && `, and ${r.more} more`}</span></span> },
                    { title: 'When', cell: (r) => <span className="flex flex-wrap gap-1.5"><PlanPill state={r.state} words={r.state === 'late' ? lateWords(r.days) : undefined} />{r.booked && <Pill area="centres" icon={CalendarPlus}>{day(r.booked)}</Pill>}</span> },
                    { title: 'Last call', cell: (r) => (r.called ? <span className="break-words">{r.called.words}<span className="block text-mute">{day(r.called.at)}, {r.called.by}</span></span> : <span className="text-mute">None</span>) },
                    { title: '', right: true, cell: (r) => <span className="flex flex-wrap justify-end gap-2 max-sm:*:flex-1">{r.state === 'late' && !r.booked && <Button quiet icon={Phone} className="!min-h-11 !px-3.5 !text-base" aria-label={`Call ${r.patient}`} onClick={() => call(r.id)}>Call</Button>}<Button quiet className="!min-h-11 !px-3.5 !text-base" aria-label={`Open ${r.title} of ${r.patient}`} onClick={() => router.visit(`/centre/programmes/${r.id}`)}>Open</Button></span> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-3">
                <ChartCard title="Next 8 weeks" note="Steps that become due" first="Week of" labels={b.weeks.labels} series={[{ name: 'Steps', values: b.weeks.values }]}><ColumnChart label="Steps that become due per week" labels={b.weeks.labels} series={[{ name: 'Steps', values: b.weeks.values }]} /></ChartCard>
                <ChartCard title="What was done" note="Per month" first="Month" labels={b.months.labels} series={[{ name: 'In time', values: b.months.inTime }, { name: 'Later', values: b.months.after }]}><ColumnChart label="Steps done per month" labels={b.months.labels} series={[{ name: 'In time', values: b.months.inTime }, { name: 'Later', values: b.months.after }]} /></ChartCard>
                <Card title="On a programme" note="Patients now"><BarList rows={b.kinds.map((k) => ({ name: k.title, value: k.value }))} /></Card>
            </div>
            <div className="mt-4"><Sources sources={[]} version={b.version} approved={b.approved} /></div>
        </CentreShell>
    );
}
