import { newKey } from '@bwm/domain/bill';
import { boardHead, rowState, spell, ways, type Coming, type HourBoard, type Way } from '@bwm/domain/first-hour';
import { sexWords, type Sex } from '@bwm/domain/trips';
import { router, useForm } from '@inertiajs/react';
import { Ambulance, BedDouble, ClipboardList, LayoutGrid, Plus, ReceiptText, Siren, Timer, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { FreshLine } from '@/kit/beds';
import { NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** Two answers start the clock. Everything else can wait. */
function Come({ onDone }: { onDone: () => void }) {
    const form = useForm<{ name: string; age: string; sex: Sex; what: string; way: Way | ''; ago: string; key: string }>({ name: '', age: '', sex: 'unknown', what: '', way: '', ago: '0', key: newKey() });
    const d = form.data;
    return (
        <Card area="store" title="Somebody has come" note="Name and age can stay empty" className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/first-hour'); }}>
                <Field label="Why does the person come?" unit="a few words" htmlFor="come-what" error={form.errors.what}><input id="come-what" autoFocus maxLength={300} autoComplete="off" value={d.what} onChange={(e) => { form.setData('what', e.target.value); form.clearErrors('what'); }} /></Field>
                <Chips label="How?" options={Object.entries(ways) as [Way, string][]} value={d.way} onPick={(v) => { form.setData('way', v); form.clearErrors('way'); }} error={form.errors.way} />
                <Chips label="When did the person come in?" options={[['0', 'Now'], ['5', '5 min ago'], ['10', '10 min ago'], ['20', '20 min ago'], ['40', '40 min ago'], ['60', '1 hour ago']]} value={d.ago} onPick={(v) => form.setData('ago', v)} error={form.errors.ago} />
                <Chips label="Sex" options={Object.entries(sexWords) as [Sex, string][]} value={d.sex} onPick={(v) => form.setData('sex', v)} />
                <div className="grid gap-3 sm:grid-cols-[2fr_1fr]"><Field label="Name" unit="if you know it" htmlFor="come-name"><input id="come-name" maxLength={100} autoComplete="off" value={d.name} onChange={(e) => form.setData('name', e.target.value)} /></Field><Field label="Age, about" htmlFor="come-age"><input id="come-age" maxLength={20} autoComplete="off" value={d.age} onChange={(e) => form.setData('age', e.target.value)} /></Field></div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Timer} className="min-h-14 flex-1" disabled={form.processing}>Start the clock</Button></div>
            </form>
        </Card>
    );
}

const comingText = (c: Coming) => (c.over ? 'Handed over at our door, and not on this page yet' : c.due ? (c.due.minutes > 0 ? `Here in about ${spell(c.due.minutes)}, says the crew` : 'Should be here by now') : c.here ? 'In the car with the crew' : 'The ambulance is not with the patient yet');

/** Who is in the emergency department now, and what waits. No order of how ill somebody is: that comes from people. */
export default function FirstHour({ board: b, ...frame }: CentreFrame & { board: HourBoard }) {
    const { stale } = useLive('board', b, 15);
    const [comes, setComes] = useState(() => new URLSearchParams(window.location.search).has('come'));
    const [busy, setBusy] = useState('');
    const head = boardHead(b);
    const late = b.open.reduce((n, r) => n + r.tasks.late, 0);
    const waits = b.open.filter((r) => r.hand || r.crew).length;
    const series = [{ name: 'Came', values: b.weeks.values }];
    const here = (c: Coming) => router.post('/centre/first-hour/here', { kind: c.kind, id: c.id, key: newKey() }, { onStart: () => setBusy(c.id), onFinish: () => setBusy('') });
    return (
        <CentreShell at="firstHour" title="First hour" frame={frame}>
            <div className="mb-4"><NotTheAlarm /></div>
            {b.board && <Button quiet icon={LayoutGrid} className="mb-4 max-sm:w-full" onClick={() => router.visit('/centre/emergency-board')}>Board with colours and bays</Button>}
            {comes ? <Come onDone={() => setComes(false)} /> : <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></div><Button icon={Plus} className="min-h-16 text-xl max-sm:w-full" onClick={() => setComes(true)}>Somebody has come</Button></section>}
            <Tiles tiles={[{ area: 'centres', icon: BedDouble, value: String(b.open.length), label: 'Here now', note: b.open.length ? `The longest: ${spell(Math.max(...b.open.map((r) => r.minutes)))}` : undefined }, { area: 'store', icon: TriangleAlert, value: String(late), label: 'Lines are late', note: 'By your signed minutes' }, { area: 'day', icon: Siren, value: String(waits), label: 'Wait for a takeover' }, { area: 'control', icon: Ambulance, value: String(b.coming.filter((c) => !c.over).length), label: 'On the way' }]} />
            {b.coming.length > 0 && <Card area="control" title="On the way, or at the door" note="Tap when the patient is here. What the crew wrote comes along" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{b.coming.map((c) => <li key={c.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-2 border-line p-4"><div className="min-w-48 flex-1"><h3 className="text-xl break-words">{c.name}{c.age && `, about ${c.age}`}</h3><p>{comingText(c)}</p><p className="text-mute">{c.kind === 'trip' ? 'Own crew, trip' : 'Ambulance request'} {c.number}</p></div><Button className="min-h-14 max-sm:w-full" disabled={!c.here || busy === c.id} aria-label={`Is here: ${c.name}, number ${c.number}`} onClick={() => here(c)}>Is here</Button></li>)}</ul></Card>}
            {b.open.length > 0 && <Card area="centres" title="Here now" note="Late lines first, then who has to be taken over, then who came first" className="mt-4"><ol className="grid gap-3 lg:grid-cols-2">{b.open.map((r) => { const s = rowState(r); return (
                <li key={r.id} className={`grid content-start gap-3 rounded-2xl border-2 p-4 ${r.tasks.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
                    <div className="flex items-start justify-between gap-3"><h3 className="min-w-0 text-xl break-words">{r.name}{r.age && `, about ${r.age}`}<span className="block font-body text-base font-normal text-mute">Number {r.number}. {r.what}</span></h3><b className="num shrink-0 text-2xl" aria-label={`Here since ${spell(r.minutes)}`}>{spell(r.minutes)}</b></div>
                    <div className="flex flex-wrap items-center gap-2"><Pill area={s.area}>{s.words}</Pill>{!r.crew && <span>With <b className="break-words">{r.with}</b></span>}</div>
                    {r.next && <p className={`break-words ${r.next.minutes !== null && r.next.minutes < 0 ? 'font-semibold text-bad' : ''}`}>Next: {r.next.words}{r.next.minutes !== null && (r.next.minutes < 0 ? `, late by ${spell(-r.next.minutes)}` : `, ${spell(r.next.minutes)} left`)}</p>}
                    {r.hand && <p className="break-words">{r.hand.by} wants to hand over{r.hand.goes && `, to ${r.hand.goes}`}</p>}
                    <Button className={`${small} justify-self-start max-sm:w-full`} aria-label={`Open number ${r.number}, ${r.name}`} onClick={() => router.visit(`/centre/first-hour/${r.id}`)}>Open</Button>
                </li>); })}</ol></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Who came each week" note="8 weeks" first="Week" labels={b.weeks.labels} series={series}><ColumnChart label="Who came each week" labels={b.weeks.labels} series={series} /></ChartCard>
                <Card area="control" title="Minutes after the door" note="The middle of 30 days. We say no aim for it">{b.parts.length === 0 ? <p>Nobody has left yet.</p> : <BarList rows={b.parts} />}</Card>
            </div>
            <Card area="centres" title="Before" note="30 days" className="mt-4"><List rows={b.old} id={(r) => r.id} caption="Patients before" empty="Nobody yet." columns={[
                { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Number {r.number}, {day(r.came.slice(0, 10))}, {r.came.slice(11)}</span></span> },
                { title: 'Here for', cell: (r) => spell(r.minutes) }, { title: 'How it ended', cell: (r) => <span className="break-words"><Pill area={r.state === 'over' ? 'money' : 'setup'}>{r.ended?.why}</Pill>{r.ended?.words && <span className="block">{r.ended.words}</span>}</span> },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open number ${r.number}`} onClick={() => router.visit(`/centre/first-hour/${r.id}`)}>Open</Button> }]} /></Card>
            {b.after !== null && b.after > 0 && <Card area="money" title="What was done, for the bill" note="Only after the emergency. The desk sees services, and no illness" className="mt-4"><div className="flex flex-wrap items-center gap-3"><p className="min-w-48 flex-1">{b.after === 1 ? 'One patient waits' : `${b.after} patients wait`} for your words.</p><Button quiet icon={ReceiptText} className="max-sm:w-full" onClick={() => router.visit('/centre/after-care')}>Write what was done</Button></div></Card>}
            {b.forms && <Card area="setup" title="Sets and handover" note="Your hospital writes them, a doctor signs" className="mt-4"><div className="flex flex-wrap items-center gap-3"><p className="min-w-48 flex-1">{b.sets === 0 ? 'No set is signed yet.' : `${b.sets} ${b.sets === 1 ? 'set' : 'sets'} can be used.`} {b.handover ? 'The order of the handover is signed.' : 'No order of the handover is signed yet.'}</p><Button quiet icon={ClipboardList} className="max-sm:w-full" onClick={() => router.visit('/centre/first-hour/forms')}>Sets and handover</Button></div></Card>}
            <p className="mt-4 text-mute">The program does not say who is most ill. {b.board ? 'The colours on the board come from your team.' : 'Your own sorting counts, on paper or on the wall.'}</p>
        </CentreShell>
    );
}
