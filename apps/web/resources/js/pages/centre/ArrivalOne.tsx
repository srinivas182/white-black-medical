import { measuredOver, spell, ways, type ArrivalPage, type HourTask } from '@bwm/domain/first-hour';
import { tripMeasures } from '@bwm/domain/trips';
import { router } from '@inertiajs/react';
import { Ambulance, ArrowLeft, FolderOpen, Gauge, Hospital, LayoutGrid, Phone, Printer, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { CardPart, DoorClock, HandOver, HourLines, Measure, MustNot, Say, StateHere, Tasks, WhoPart } from '@/kit/firsthour';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips } from '@/kit/special';
import { HandoverSheet } from '@/kit/trips';
import { Button, Card } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Numbers({ p }: { p: ArrivalPage }) {
    const of = (key: string) => measuredOver(p.crew?.lines ?? [], p.lines, key);
    const there = tripMeasures.filter((m) => of(m.key).values.length > 1);
    const [key, setKey] = useState('');
    const m = there.find((x) => x.key === key) ?? there.find((x) => x.key === 'pulse') ?? there[0];
    if (!m) return null;
    const { labels, values } = of(m.key);
    const series = [{ name: m.title, values }];
    return <div className="grid gap-3"><Chips label="Which number over time?" options={there.map((x) => [x.key, x.title])} value={m.key} onPick={setKey} /><ChartCard title={m.title} note={`${m.unit}. One point for each time somebody measured, also by the crew`} first="Time" labels={labels} series={series}><LineChart label={m.title} labels={labels} series={series} /></ChartCard></div>;
}

/** One patient in the first hour. The clock, what must not be given, and what has to be done stand on top. */
export default function ArrivalOne({ page: p, ...frame }: CentreFrame & { page: ArrivalPage }) {
    const on = p.state === 'on';
    const { stale } = useLive('page', p, 10, on);
    const [measures, setMeasures] = useState<HourTask | 'free' | null>(null);
    const [busy, setBusy] = useState(false);
    // Whoever is asked to take over reads this first, also on a phone.
    const asked = on && p.hands.some((h) => !h.taken && !h.mine);
    const late = p.tasks.filter((t) => t.late).length;
    const post = (to: string, data: Record<string, string | number>) => router.post(`/centre/first-hour/${p.id}${to}`, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const start = (t: HourTask | 'free') => { setMeasures(t); requestAnimationFrame(() => { document.getElementById('measure-here')?.scrollIntoView({ block: 'start' }); }); };
    return (
        <CentreShell at="firstHour" title={`Number ${p.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/first-hour')}>First hour</Button>{p.board && on && <Button quiet icon={LayoutGrid} onClick={() => router.visit('/centre/emergency-board')}>Board</Button>}{p.patient?.opens && <Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/patients/${p.patient!.id}`)}>File of the patient</Button>}{on && frame.ambulances != null && <Button quiet icon={Ambulance} onClick={() => router.visit(`/centre/ambulances/new${p.patient ? `?file=${p.patient.file}` : ''}`)}>Ask for an ambulance</Button>}{p.after && <Button icon={ReceiptText} onClick={() => router.visit(`/centre/after-care/${p.id}`)}>What was done, for the bill</Button>}{!on && <Button quiet icon={Printer} onClick={() => window.print()}>Print or save</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-x-8 gap-y-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}{p.age && `, about ${p.age}`}</h2><p className="mt-1 text-lg break-words">{p.what}</p><p className="mt-1">Came at {p.came.slice(11)} on {day(p.came.slice(0, 10))}, {ways[p.way].toLowerCase()}{p.patient && `. File ${p.patient.file}, born ${day(p.patient.born)}`}</p><div className="mt-3"><StateHere p={p} /></div>{on && <FreshLine at={p.at.slice(11)} stale={stale} />}</div><DoorClock p={p} /></section>
            <MustNot p={p} />
            {late > 0 && <p role="alert" className="mt-4 rounded-2xl bg-[#fde7ea] p-3.5 text-lg"><b>{late === 1 ? 'One line is late.' : `${late} lines are late.`}</b> By the minutes that your doctors have signed.</p>}
            {p.crew?.mayTake && <Card area="store" title={`${p.crew.crew} still has the patient`} note="Read what the crew wrote, and take over. It works once" className="mt-4"><HandoverSheet lines={p.crew.lines} /><Button icon={Hospital} className="mt-4 min-h-16 text-xl max-sm:w-full" disabled={busy} onClick={() => post('/crew', { read: p.crew!.read })}>I have read it, and I take over</Button></Card>}
            {p.trips.length > 0 && <Card area="control" title="Did one of these crews bring the patient?" note="Then you read here what it wrote" className="mt-4 print:hidden"><ul className="grid gap-2.5">{p.trips.map((t) => <li key={t.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-44 flex-1 break-words"><b className="font-head text-lg">{t.name}{t.age && `, about ${t.age}`}</b><span className="block text-mute">Trip {t.number}</span></span><Button quiet disabled={busy} aria-label={`Yes, trip ${t.number}`} onClick={() => post('/join', { id: t.id })}>Yes</Button></li>)}</ul></Card>}
            {asked && <div className="mt-4"><HandOver p={p} /></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
                <div className="grid min-w-0 gap-4">
                    <Tasks p={p} onMeasure={start} />
                    {on && <div id="measure-here" className="scroll-mt-24">{measures ? <Measure key={measures === 'free' ? 'free' : measures.id} p={p} task={measures === 'free' ? null : measures} onDone={() => setMeasures(null)} /> : <Button quiet icon={Gauge} className="min-h-14 w-full" onClick={() => start('free')}>Write down what you measured</Button>}</div>}
                    <Numbers p={p} />
                    {p.ambulance && <Card area="control" title={`Ambulance request ${p.ambulance.number}`} note={`From ${p.ambulance.from}`}><p className="break-words whitespace-pre-line">{p.ambulance.words}</p><a href={`tel:${p.ambulance.call.phone.replace(/[^\d+]/g, '')}`} className="mt-3 inline-flex min-h-12 items-center gap-2 font-semibold underline"><Phone size={20} aria-hidden />Call {p.ambulance.call.name}</a></Card>}
                    {p.crew && !p.crew.mayTake && <Card area="control" title={`What the crew wrote, trip ${p.crew.number}`} note={p.crew.taken ? `${p.crew.taken.name} took over at ${p.crew.taken.at.slice(11)}` : p.crew.crew}><HandoverSheet lines={p.crew.lines} /></Card>}
                    <HourLines p={p} />
                </div>
                <div className="grid min-w-0 gap-4">{!asked && (on || p.hands.length > 0) ? <HandOver p={p} /> : null}{on && <><Say p={p} /><CardPart p={p} /><WhoPart key={JSON.stringify(p.who)} p={p} /></>}</div>
            </div>
            {!on && <p className="mt-4 text-mute">This page can only be read. {p.name} was here for {spell(p.minutes)}.</p>}
        </CentreShell>
    );
}
