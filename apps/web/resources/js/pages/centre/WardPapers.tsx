import { newKey } from '@bwm/domain/bill';
import { drillSteps, gapWhys, paperHead, type DrillStep, type GapWhy, type PaperBoard } from '@bwm/domain/ward-paper';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, ClipboardPenLine, FileClock, Phone, Printer, WifiOff } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { WardReady } from '@/kit/wardready';

type Does = '' | 'gap' | 'drill' | 'rule' | 'number';
const opened = { preserveScroll: true } as const;

function GapForm({ b, onDone }: { b: PaperBoard; onDone: () => void }) {
    const form = useForm<{ ward: string; from: string; until: string; why: GapWhy | ''; words: string; key: string }>({ ward: b.wards.length === 1 ? b.wards[0]!.id : '', from: '', until: '', why: '', words: '', key: newKey() });
    const time = (k: 'from' | 'until', label: string) => <Field label={label} htmlFor={`gap-${k}`} error={form.errors[k]}><input id={`gap-${k}`} type="datetime-local" max={b.now} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="day" title="There was no network" note="Then the page shows whose papers have to be typed in" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/paper/gaps'); }}>
                <Chips label="Which ward?" options={b.wards.map((w) => [w.id, w.name] as [string, string])} value={form.data.ward} onPick={(v) => { form.setData('ward', v); form.clearErrors('ward'); }} error={form.errors.ward} />
                <div className="grid gap-4 sm:grid-cols-2">{time('from', 'From')}{time('until', 'Until')}</div>
                <Chips label="What was it?" options={Object.entries(gapWhys) as [GapWhy, string][]} value={form.data.why} onPick={(v) => { form.setData('why', v); form.clearErrors('why'); }} error={form.errors.why} />
                <Field label="Something to know?" unit="can stay empty" htmlFor="gap-words" error={form.errors.words}><input id="gap-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Begin to type it in</Button></div>
            </form>
        </Card>
    );
}

function DrillForm({ b, onDone }: { b: PaperBoard; onDone: () => void }) {
    const form = useForm<{ ward: string; day: string; people: string[]; steps: DrillStep[]; minutes: string; words: string; key: string }>({ ward: b.wards.length === 1 ? b.wards[0]!.id : '', day: b.today, people: [], steps: [], minutes: '', words: '', key: newKey() });
    const flip = <K extends 'people' | 'steps'>(k: K, v: string) => { const now = form.data[k] as string[]; form.setData(k, (now.includes(v) ? now.filter((x) => x !== v) : [...now, v]) as never); form.clearErrors(k); };
    return (
        <Card area="support" title="We have practised" note="Use the practice hospital for typing in. Never write something untrue about a real patient" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, minutes: d.minutes || null })); form.post('/centre/beds/paper/drills', { ...opened, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="Which ward?" options={b.wards.map((w) => [w.id, w.name] as [string, string])} value={form.data.ward} onPick={(v) => { form.setData('ward', v); form.clearErrors('ward'); }} error={form.errors.ward} />
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Which day?" htmlFor="drill-day" error={form.errors.day}><input id="drill-day" type="date" max={b.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field><Field label="Minutes until the list was in the hand" unit="can stay empty" htmlFor="drill-minutes" error={form.errors.minutes}><input id="drill-minutes" inputMode="numeric" maxLength={3} value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value.replace(/\D/g, '')); form.clearErrors('minutes'); }} /></Field></div>
                <fieldset><legend className="mb-1.5 font-semibold">What worked?</legend><div className="grid gap-2 sm:grid-cols-2">{(Object.entries(drillSteps) as [DrillStep, string][]).map(([k, words]) => <Tick key={k} on={form.data.steps.includes(k)} onFlip={() => flip('steps', k)}>{words}</Tick>)}</div>{wrong(form.errors.steps)}</fieldset>
                <fieldset><legend className="mb-1.5 font-semibold">Who took part?</legend><div className="grid gap-2 sm:grid-cols-2">{b.team.map((m) => <Tick key={m.id} on={form.data.people.includes(m.id)} onFlip={() => flip('people', m.id)}>{m.name}</Tick>)}</div>{wrong(form.errors.people)}</fieldset>
                <Field label="What went wrong, and what do you change?" htmlFor="drill-words" error={form.errors.words}><textarea id="drill-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

function Two({ path, title, note, first, second, button, onDone }: { path: string; title: string; note?: string; first: [string, string, string?]; second: [string, string, string?]; button: string; onDone: () => void }) {
    const form = useForm<Record<string, string>>({ [first[0]]: '', [second[0]]: '', key: newKey() });
    const field = ([k, label, unit]: [string, string, string?]) => <Field label={label} unit={unit} htmlFor={`two-${k}`} error={form.errors[k]}><input id={`two-${k}`} inputMode={k === 'days' ? 'numeric' : k === 'phone' ? 'tel' : undefined} maxLength={k === 'phone' ? 30 : k === 'words' ? 200 : 80} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return <Card area="setup" title={title} note={note} className="mt-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(path, { ...opened, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}><div className="grid gap-4 sm:grid-cols-2">{field(first)}{field(second)}</div><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{button}</Button></div></form></Card>;
}

/** Before, during and after a time without network. */
export default function WardPapers({ board: b, mayPrint, ...frame }: CentreFrame & { board: PaperBoard; mayPrint: boolean }) {
    const [does, setDoes] = useState<Does>('');
    const head = paperHead(b);
    const open = b.gaps.filter((g) => !g.checked);
    const over = b.gaps.filter((g) => g.checked);
    const next = b.wards.flatMap((w) => (w.next ? [w.next] : [])).sort()[0];
    const back = () => setDoes('');
    const series = [{ name: 'Hours without network', values: b.chart.hours }];
    return (
        <CentreShell at="beds" title="Without network" frame={frame}>
            <BedTabs at="paper" can={{ ask: false, setup: b.can.setup }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p>
                <div className="mt-4 flex flex-wrap gap-2.5">{mayPrint && does !== 'gap' && b.wards.length > 0 && <Button icon={WifiOff} className="min-h-14 max-sm:w-full" onClick={() => setDoes('gap')}>There was no network</Button>}{does !== 'drill' && b.wards.length > 0 && <Button quiet icon={CalendarClock} className="min-h-14 max-sm:w-full" onClick={() => setDoes('drill')}>We have practised</Button>}<Button quiet icon={Phone} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/beds/paper/card')}>Card for the wall</Button></div></section>
            {does === 'gap' && <GapForm b={b} onDone={back} />}{does === 'drill' && <DrillForm b={b} onDone={back} />}
            {does === 'rule' && <Two path="/centre/beds/paper/rule" title="How often do the wards practise?" note="Your hospital decides it. We have no number" first={['days', 'Each ward again after', 'days']} second={['words', 'Who decided it?']} button="Save it" onDone={back} />}
            {does === 'number' && <Two path="/centre/beds/paper/numbers" title="A number for the card" note="Everybody on the wards reads it. No private numbers without a yes" first={['title', 'Who answers there?', 'for example: doctor at night']} second={['phone', 'Phone number']} button="Put it on the card" onDone={back} />}
            <Tiles tiles={[
                { area: 'store', icon: ClipboardPenLine, value: String(open.reduce((n, g) => n + g.left, 0)), label: 'Patients whose paper is missing' },
                { area: 'centres', icon: FileClock, value: String(open.filter((g) => !g.left).length), label: 'Wait for a second look' },
                { area: 'day', icon: WifiOff, value: `${b.chart.hours.at(-1)} h`, label: 'Without network this month', note: b.chart.times.at(-1) ? `${b.chart.times.at(-1)} ${b.chart.times.at(-1) === 1 ? 'time' : 'times'}` : undefined },
                { area: 'support', icon: CalendarClock, value: b.wards.some((w) => w.due) ? 'Now' : next ? day(next).replace(/ \d{4}$/, '') : 'No rule', label: 'Next practice', note: b.rule ? `Every ${b.rule.days} days for each ward` : 'Your hospital decides it' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title="The wards" note={mayPrint ? 'Print a list before each shift, or when the lines are bad' : undefined}>
                    {b.wards.length === 0 ? <p>You work on no ward now, so there is no list for you.</p> : <ul className="grid gap-3">{b.wards.map((w) => <li key={w.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0 flex-1 basis-48 break-words"><b className="font-head text-lg">{w.name}</b> <span>{w.people} {w.people === 1 ? 'patient' : 'patients'}</span><p className="text-mute">{w.printed ? `Printed ${at(w.printed.at)}, ${w.printed.by}${w.printed.kept ? ', without network' : ''}` : 'Never printed'}</p><p className="mt-1 flex flex-wrap items-center gap-1.5 text-mute">{w.drill ? `Practised ${day(w.drill)}` : 'Never practised'}{w.due && <Pill area="store">Practise now</Pill>}</p></div>{mayPrint && <Button quiet={!w.people} icon={Printer} className={small} aria-label={`Print the list of ${w.name}`} onClick={() => router.visit(`/centre/beds/paper/${w.id}`)}>Print</Button>}</li>)}</ul>}
                </Card>
                {mayPrint && <WardReady me={frame.me.id} />}
            </div>
            {(open.length > 0 || over.length > 0) && <Card area="day" title="Times without network" className="mt-4"><ul className="grid gap-3">{[...open, ...over.slice(0, 8)].map((g) => <li key={g.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3 last:border-0 last:pb-0"><div className="min-w-0 break-words"><b className="font-head text-lg">{g.ward}, {at(g.from)}</b><p>Until {at(g.until)}. {gapWhys[g.why]}</p><Pill area={g.checked ? 'money' : g.left ? 'store' : 'centres'}>{g.checked ? `Compared by ${g.checked.by}` : g.left ? `${g.left} of ${g.all} missing` : 'Waits for a second look'}</Pill></div>{mayPrint && <Button quiet={!!g.checked} className={small} aria-label={`Open ${g.ward}, ${at(g.from)}`} onClick={() => router.visit(`/centre/beds/paper/gaps/${g.id}`)}>{g.checked ? 'Read' : g.left ? 'Type it in' : 'Compare'}</Button>}</li>)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Hours without network" note="All your wards together, last 6 months" labels={b.chart.labels} series={series}><ColumnChart label="Hours without network" labels={b.chart.labels.map((l) => l.slice(0, 3))} series={series} /></ChartCard>
                <Card area="setup" title="Phone numbers" note="On each list, and on the card for the wall" action={b.can.set && does !== 'number' ? <Button quiet className={small} onClick={() => { setDoes('number'); window.scrollTo({ top: 0 }); }}>Add a number</Button> : undefined}>{b.numbers.length === 0 ? <p>None yet. When the program is gone, nobody can look up a number.</p> : <ul>{b.numbers.map((n, i) => <li key={n.id || `next-${i}`} className="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 last:border-0"><span className="min-w-0 break-words">{n.title}<b className="num block text-lg">{n.phone}</b></span>{b.can.set && n.id !== '' && <Button quiet className={small} aria-label={`Take off ${n.title}`} onClick={() => router.post(`/centre/beds/paper/numbers/${n.id}/off`, {}, opened)}>Take off</Button>}</li>)}</ul>}</Card>
            </div>
            <Card area="support" title="Practice" note={b.rule ? `Every ${b.rule.days} days. ${b.rule.words}. Written by ${b.rule.by}, ${day(b.rule.at)}` : 'Nobody has decided yet how often'} className="mt-4" action={b.can.set && does !== 'rule' ? <Button quiet className={small} onClick={() => { setDoes('rule'); window.scrollTo({ top: 0 }); }}>{b.rule ? 'Change how often' : 'Decide how often'}</Button> : undefined}>
                {b.drills.length === 0 ? <p>No ward has practised yet.</p> : <ul className="grid gap-3">{b.drills.map((d) => <li key={d.id} className="border-b border-line pb-3 break-words last:border-0 last:pb-0"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{d.ward}, {day(d.day)}</b><Pill area={d.steps.length === Object.keys(drillSteps).length ? 'money' : 'day'}>{d.steps.length} of {Object.keys(drillSteps).length} worked</Pill>{d.minutes !== null && <Pill area="centres">List after {d.minutes} min</Pill>}</p><p>{d.words}</p>{d.steps.length < Object.keys(drillSteps).length && <p className="text-mute">Did not work: {(Object.entries(drillSteps) as [DrillStep, string][]).filter(([k]) => !d.steps.includes(k)).map(([, w]) => w.toLowerCase()).join('; ')}</p>}<p className="text-mute">{d.people.join(', ')}. Written by {d.by}</p></li>)}</ul>}
            </Card>
        </CentreShell>
    );
}
