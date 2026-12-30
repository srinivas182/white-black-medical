import { newKey } from '@bwm/domain/bill';
import { missingWords, pilotHead, pointKinds, sameShare, type PilotBoard } from '@bwm/domain/ward-pilot';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleCheckBig, CirclePlay, FileText, GitCompareArrows, MessagesSquare, PenLine, Plus, Scale, Trash2, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Found } from '@/kit/pilot';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Row = PilotBoard['charts'][number];
type Board = PilotBoard & { print?: string };

/** The hospital writes what has to be ready, how many charts, and how many minutes. We have no numbers. */
function Plan({ b, onDone }: { b: Board; onDone?: () => void }) {
    const form = useForm({ ward: b.wards.length === 1 ? b.wards[0]!.id : '', system: '', from: b.today, least: '', minutes: '', ready: [''], words: '', doctor: '', nurse: '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const put = <K extends keyof typeof form.data>(k: K, v: (typeof form.data)[K]) => { form.setData((d) => ({ ...d, [k]: v })); form.clearErrors(); };
    const text = (k: 'system' | 'words', label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`p-${k}`} error={errors[k]}><input id={`p-${k}`} maxLength={k === 'system' ? 80 : 200} autoComplete="off" value={form.data[k]} onChange={(e) => put(k, e.target.value)} /></Field>;
    const number = (k: 'least' | 'minutes', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`p-${k}`} error={errors[k]}><input id={`p-${k}`} inputMode="numeric" maxLength={3} value={form.data[k]} onChange={(e) => put(k, e.target.value.replace(/\D/g, ''))} /></Field>;
    const person = (k: 'doctor' | 'nurse', label: string, list: Board['doctors']) => <Field label={label} htmlFor={`p-${k}`} error={errors[k]}><select id={`p-${k}`} value={form.data[k]} onChange={(e) => put(k, e.target.value)}><option value="">Choose a person</option>{list.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/pilot', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            <Chips label="Which ward?" options={b.wards.map((w) => [w.id, w.name] as [string, string])} value={form.data.ward} onPick={(v) => put('ward', v)} error={errors.ward} />
            <div className="grid gap-4 sm:grid-cols-2">{text('system', 'Name of the old system', 'it leads')}<Field label="First day" unit="14 days from then" htmlFor="p-from" error={errors.from}><input id="p-from" type="date" min={b.today} value={form.data.from} onChange={(e) => put('from', e.target.value)} /></Field></div>
            <div className="grid gap-4 sm:grid-cols-2">{person('doctor', 'Who looks at it for the doctors?', b.doctors)}{person('nurse', 'Who looks at it for the nurses?', b.nurses)}</div>
            <div className="grid gap-4 sm:grid-cols-2">{number('least', 'How many charts have to be compared?', 'your hospital decides it')}{number('minutes', 'How many minutes may lie between the two?', 'for the same thing')}</div>
            <fieldset className="grid gap-2.5"><legend className="mb-1.5 font-semibold">What has to be ready before the first day?</legend>
                {form.data.ready.map((r, i) => <Field key={i} label={`Thing ${i + 1}`} htmlFor={`r-${i}`} error={errors[`ready.${i}`]}><div className="flex gap-2"><input id={`r-${i}`} className="min-w-0 flex-1" maxLength={160} autoComplete="off" value={r} onChange={(e) => put('ready', form.data.ready.map((x, n) => (n === i ? e.target.value : x)))} /><Button quiet icon={Trash2} className={small} disabled={form.data.ready.length === 1} aria-label={`Take out thing ${i + 1}`} onClick={() => put('ready', form.data.ready.filter((_, n) => n !== i))} /></div></Field>)}
                {wrong(errors.ready)}<Button quiet icon={Plus} className="justify-self-start" onClick={() => put('ready', [...form.data.ready, ''])}>One more thing</Button></fieldset>
            {text('words', 'Who decided these numbers?')}
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" disabled={form.processing}>Plan the pilot</Button></div>
        </form>
    );
}

/** Own words, and only for the numbers that stand here now. */
function Sign({ b }: { b: Board }) {
    const form = useForm({ print: b.print ?? '', words: '' });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, print: b.print ?? '' })); form.post(`/centre/pilot/${b.pilot!.id}/sign`, { preserveScroll: true }); }}>
            <p><b>{b.may.sign === 'doctor' ? 'You look at it for the doctors.' : 'You look at it for the nurses.'}</b> Read every difference and every talk first. The page does not know if the ward is ready. You say it.</p>
            <Field label="What did you look at, and what do you think?" htmlFor="s-words" error={form.errors.words}><textarea id="s-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Button type="submit" icon={PenLine} className="justify-self-start max-sm:w-full" disabled={form.processing}>Put my name under it</Button>
        </form>
    );
}

const columns = [
    { title: 'Patient', cell: (c: Row) => <span><b className="font-head text-lg break-words">{c.name}</b><span className="block text-mute">{c.bed && `Bed ${c.bed}, `}{day(c.day)}</span></span> },
    { title: 'The same', cell: (c: Row) => `${c.same} of ${c.all} lines` },
    { title: 'Now', cell: (c: Row) => <Pill area={c.care ? 'store' : c.open ? 'day' : 'money'}>{c.care ? 'Could have harmed' : c.open ? `${c.open} without a reason` : c.same === c.all ? 'The same' : 'Explained'}</Pill> },
    { title: 'Typed by', cell: (c: Row) => <span>{c.by}<span className="block text-mute">{at(c.at)}{c.picked && ', chosen by hand'}</span></span> },
    { title: '', right: true, cell: (c: Row) => <Button quiet={!c.open} className={small} aria-label={`Open the chart of ${c.name}, ${day(c.day)}`} onClick={() => router.visit(`/centre/pilot/charts/${c.id}`)}>Open</Button> },
];

/** One ward works in two systems. The program counts, people decide. */
export default function WardPilot({ board: b, gives, ...frame }: CentreFrame & { board: Board; gives: boolean }) {
    const p = b.pilot;
    const head = pilotHead(b);
    const [does, setDoes] = useState<'' | 'plan' | 'stop'>('');
    const [all, setAll] = useState(false);
    const [who, setWho] = useState(false);
    const live = !!p?.begun && !p.stopped;
    const base = `/centre/pilot/${p?.id}`;
    const go = (path: string, data = {}) => router.post(`${base}/${path}`, data, { preserveScroll: true });
    const series = [{ name: 'The same', values: b.days.same }, { name: 'Different', values: b.days.differs }];
    const talked = b.days.talks.filter(Boolean).length;
    const shown = all ? b.charts : b.charts.filter((c) => c.open > 0);
    return (
        <CentreShell at="beds" title="Beside the old system" frame={frame}>
            <BedTabs at="pilot" can={{ ask: false, setup: false }} />
            {b.pilots.length > 1 && <div className="mb-4"><Chips label="Which pilot?" options={b.pilots.map((x) => [x.id, `${x.ward}, ${day(x.from)}${x.live ? '' : ', stopped'}`] as [string, string])} value={p?.id ?? ''} onPick={(id) => router.visit(`/centre/pilot/${id}`)} /></div>}
            <section data-area={head.area} className="hero rounded-3xl p-5 lg:p-7">{p && <p className="font-semibold break-words">{p.ward}</p>}<h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                <div className="mt-4 flex flex-wrap gap-2.5">
                    {live && b.may.compare && <Button quiet={!!b.talk} icon={MessagesSquare} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`${base}/talk`)}>{b.talk ? 'Talk once more' : 'Begin the talk of today'}</Button>}
                    {live && !p.paused && b.next && <Button quiet={!b.talk} icon={GitCompareArrows} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`${base}/people/${b.next!.stay}`)}>Compare {b.next.name}, bed {b.next.bed}</Button>}
                    {p && !p.begun && !p.stopped && b.may.run && b.ready.every((r) => r.done) && <Button icon={CirclePlay} className="min-h-14 max-sm:w-full" onClick={() => go('begin')}>Begin the pilot</Button>}
                    {p?.begun && <Button quiet icon={FileText} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`${base}/paper`)}>Report</Button>}
                </div></section>
            {!p && <Card area="centres" title="Plan it" note="Nothing is switched off, and nothing begins by itself" className="mt-4">{b.may.run ? <Plan b={b} /> : <p>Your ward manager can plan it.</p>}</Card>}
            {p && <>
                {p.begun && <Tiles tiles={[
                    { area: 'centres', icon: Scale, value: `${b.counts.charts} of ${p.least}`, label: 'Charts compared', note: `${b.counts.lines} lines` },
                    { area: 'money', icon: CircleCheckBig, value: sameShare(b.counts.same, b.counts.lines), label: 'Lines that say the same' },
                    { area: 'store', icon: TriangleAlert, value: String(b.counts.open), label: 'Without a good reason', note: b.counts.care ? `${b.counts.care} could have harmed` : undefined },
                    { area: 'support', icon: MessagesSquare, value: `${talked} of ${b.days.talks.length}`, label: 'Days with a talk' },
                ]} />}
                {!p.begun && !p.stopped && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card area="day" title="What has to be ready" note={`Written by ${p.by}. ${p.words}`}><div className="grid gap-2">{b.ready.map((r) => <div key={r.key}><Tick on={!!r.done} off={!b.may.run} onFlip={() => go('ready', { ready: r.key, done: !r.done })}>{r.words}</Tick>{r.done && <p className="mt-1 pl-2 text-mute">{r.done.by}, {at(r.done.at)}</p>}</div>)}</div></Card>
                    <Card area="setup" title="What the program knows" note="It holds nobody back. Look at it all the same"><ul className="grid gap-2">{b.facts.map((f) => <li key={f.words} className="flex gap-2.5">{f.ok ? <Check size={20} aria-label="Yes" className="mt-0.5 shrink-0 text-good" /> : <X size={20} aria-label="Not yet" className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 break-words"><b>{f.words}</b><span className="block text-mute">{f.note}</span></span></li>)}</ul></Card>
                </div>}
                {live && <Card area="control" title="What the two leads say" note={`${p.doctor} for the doctors, ${p.nurse} for the nurses. The program never signs`} className="mt-4">
                    {b.missing.length > 0 && <><p className="font-semibold">Before they can look at it:</p><ul className="mt-1.5 mb-3 grid gap-1.5">{b.missing.map((m) => <li key={m} className="flex gap-2.5"><X size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" />{missingWords[m]}</li>)}</ul></>}
                    {b.signs.length > 0 && <ul className="mb-3 grid gap-2.5 lg:grid-cols-2">{b.signs.map((s) => <li key={s.kind} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{s.name}</b><Pill area={s.old ? 'day' : 'money'}>{s.old ? 'Something is new since' : 'Counts'}</Pill></p><p className="break-words">{s.words}</p><p className="text-mute">For the {s.kind === 'doctor' ? 'doctors' : 'nurses'}, {at(s.at)}, after {s.charts} charts</p></li>)}</ul>}
                    {b.may.sign && b.missing.length === 0 && !b.signs.some((s) => s.kind === b.may.sign && !s.old) && <Sign b={b} />}
                    <p className="mt-3 text-mute">Two names open nothing. Your hospital decides in writing if {p.system} still leads.</p>
                </Card>}
                {p.begun && <Card area="centres" title="Charts" note="Typed from the old system by one person, explained by another one" className="mt-4" action={live && !p.paused && b.people.length > 0 ? <Button quiet className={small} aria-expanded={who} onClick={() => setWho(!who)}>Another patient</Button> : undefined}>
                    {who && <div className="mb-4 rounded-2xl bg-k-tint p-3.5"><p className="mb-2">The program goes from patient to patient, so that nobody only takes the easy ones. If you choose yourself, it stands beside the chart.</p><div className="flex flex-wrap gap-2">{b.people.map((x) => <Button key={x.stay} quiet className={small} onClick={() => router.visit(`${base}/people/${x.stay}`)}>{x.name}, bed {x.bed}</Button>)}</div></div>}
                    <div className="mb-3"><Chips label="Which ones?" options={[['open', `To do (${b.charts.filter((c) => c.open > 0).length})`], ['all', `All (${b.charts.length})`]] as ['open' | 'all', string][]} value={all ? 'all' : 'open'} onPick={(v) => setAll(v === 'all')} /></div>
                    <List rows={shown} id={(c) => c.id} caption="Charts in both systems" empty={b.charts.length ? 'Every difference has a reason.' : 'No chart was compared yet.'} columns={columns} />
                </Card>}
                {p.begun && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <ChartCard title="Lines compared each day" note="The same, and different" first="Day" labels={b.days.labels.map(day)} series={series}><ColumnChart label="Lines compared each day" labels={b.days.labels.map((d) => day(d).replace(/ \d{4}$/, ''))} series={series} /></ChartCard>
                    <Card area="store" title="Why they were different" note="All differences until now">{b.reasons.length ? <BarList rows={b.reasons} /> : <p>No difference yet.</p>}</Card>
                </div>}
                {p.begun && <Card area="support" title="The talks" note="What was said, never by whom" className="mt-4">{b.talks.length === 0 ? <p>None yet.</p> : <ul className="grid gap-3">{b.talks.map((t) => <li key={t.id} className="border-b border-line pb-3 break-words last:border-0 last:pb-0"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{day(t.day)}</b>{t.go === 'pause' && <Pill area="store">Paused</Pill>}<span className="text-mute">{t.people.length} {t.people.length === 1 ? 'person' : 'people'}, {t.minutes} min</span></p>{t.words && <p>{t.words}</p>}{t.points.length === 0 ? <p className="text-mute">Nothing special.</p> : <ul className="mt-1 grid gap-2">{t.points.map((x) => <li key={x.key}><p><b>{pointKinds[x.kind].title}</b> {x.words}</p>{x.kind !== 'good' && live && <Found pilot={p.id} line={x.key} about={x.words} task={x.task} team={[...b.doctors, ...b.nurses.filter((n) => !b.doctors.some((d) => d.id === n.id))]} may={b.may.run && gives} />}</li>)}</ul>}</li>)}</ul>}</Card>}
                {b.may.run && !p.stopped && (does === 'stop' ? <Card area="store" title="Stop the pilot" note="The ward works only in the old system again. What was compared stays" className="mt-4"><WordsForm path={`${base}/stop`} name="words" label="Why do you stop?" button="Stop the pilot" onDone={() => setDoes('')} /></Card> : <div className="mt-4 flex flex-wrap gap-2.5">{live && b.today >= p.to && <Button quiet className={small} onClick={() => go('longer')}>14 more days</Button>}<Button quiet className={small} onClick={() => setDoes('stop')}>Stop the pilot</Button></div>)}
                {b.may.run && b.wards.length > 0 && (does === 'plan' ? <Card area="centres" title="Another ward" className="mt-4"><Plan b={b} onDone={() => setDoes('')} /></Card> : <div className="mt-3"><Button quiet className={small} onClick={() => setDoes('plan')}>Plan another ward</Button></div>)}
            </>}
            <p className="mt-4 text-mute">Something went wrong with a patient? That is a report under Safety, not a line here.</p>
        </CentreShell>
    );
}
