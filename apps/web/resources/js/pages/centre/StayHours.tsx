import { balance, everyWords, hourTrend, type HourChart, type HourSlot, type SheetLine, type StayHoursPage } from '@bwm/domain/close-care';
import { newKey } from '@bwm/domain/bill';
import { numberText, shownValues } from '@bwm/domain/vitals';
import { router, useForm } from '@inertiajs/react';
import { Activity, ArrowDownToLine, ArrowLeft, ArrowRight, ArrowUpFromLine, Clock4, Pencil, Printer, Scale, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { at, NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { CloseButtons, DecisionNote } from '@/kit/closecare';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const shown = (l: SheetLine, v: string | undefined) => (v === undefined ? null : l.kind === 'words' ? v : `${numberText(Number(v))}${l.unit && ` ${l.unit}`}`);
const measured = (s: HourSlot) => s.measured.map((m) => `${m.at.slice(11)}: ${shownValues(m.values).map((v) => `${v.title} ${v.text}`).join(', ')}`);

function Begin({ p }: { p: StayHoursPage }) {
    const form = useForm({ sheet: p.sheets.length === 1 ? p.sheets[0]!.id : '', key: newKey() });
    if (p.sheets.length === 0) return <Card title="No sheet is signed"><p>Your hospital writes the lines first, and a doctor signs them.</p><Button quiet className="mt-3" onClick={() => router.visit('/centre/beds/hours/sheets')}>Open the sheets</Button></Card>;
    const pick = p.sheets.find((s) => s.id === form.data.sheet);
    return (
        <Card area="centres" title={p.chart ? 'Begin again' : 'Write by the hour'}><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${p.id}/hours/begin`); }}>
            <Chips label="Which sheet?" options={p.sheets.map((s) => [s.id, s.name])} value={form.data.sheet} onPick={(v) => { form.setData('sheet', v); form.clearErrors(); }} error={form.errors.sheet} />
            {pick && <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{everyWords[String(pick.every)]}:</b> {pick.lines.join(', ')}</p>}
            <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Begin now</Button></form></Card>
    );
}

/** One time, all lines. What stays empty is not written, and nothing is filled in from before. */
function Write({ p, c, slot, onDone }: { p: StayHoursPage; c: HourChart; slot: HourSlot; onDone: () => void }) {
    const old = slot.line;
    const form = useForm({ hour: slot.at, values: { ...old?.values } as Record<string, string>, note: old?.note ?? '', why: '', key: newKey() });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <Card area={old ? 'day' : 'centres'} title={old ? `Correct ${slot.at.slice(11)}` : `Write ${slot.at.slice(11)}`} note={slot.at.slice(0, 10) === p.now.slice(0, 10) ? 'Today' : day(slot.at.slice(0, 10))} className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/stays/${p.id}/hours${old ? `/${old.id}` : ''}`, { onSuccess: (r) => { if (taken(r)) { onDone(); window.scrollTo(0, 0); } } }); }}>
            {measured(slot).length > 0 && <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>Measured in this time.</b> {measured(slot).join('. ')}</p>}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{c.lines.map((l) => <Field key={l.key} label={l.title} unit={l.unit || undefined} htmlFor={`h-${l.key}`} error={e[`values.${l.key}`]}><input id={`h-${l.key}`} inputMode={l.kind === 'words' ? 'text' : 'decimal'} maxLength={l.kind === 'words' ? 200 : 10} autoComplete="off" value={form.data.values[l.key] ?? ''} onChange={(x) => { form.setData('values', { ...form.data.values, [l.key]: x.target.value }); form.clearErrors(); }} /></Field>)}</div>
            <Field label="Something to add?" unit="can stay empty" htmlFor="h-note" error={e.note}><input id="h-note" maxLength={300} autoComplete="off" value={form.data.note} onChange={(x) => form.setData('note', x.target.value)} /></Field>
            {old && <Field label="What was wrong?" htmlFor="h-why" error={e.why}><input id="h-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(x) => { form.setData('why', x.target.value); form.clearErrors(); }} /></Field>}
            {(e.values ?? e.hour) && <p role="alert" className="font-semibold text-bad">{e.values ?? e.hour}</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>{old ? 'Save the correction' : 'Write it down'}</Button></div></form></Card>
    );
}

/** On a phone: one card for each time. An hour without a line is loud. */
function Slots({ c, slots, onOpen }: { c: HourChart; slots: HourSlot[]; onOpen: (s: HourSlot) => void }) {
    return <ul className="grid gap-3 lg:hidden">{slots.map((s) => <li key={s.at} className={`rounded-2xl border-2 p-3.5 ${s.line ? 'border-line' : s.now ? 'border-k' : 'border-bad bg-[#fff5f6]'}`}><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="text-xl">{s.at.slice(11)}</h3>{s.line ? <span className="text-mute">{s.line.by}</span> : <Pill area={s.now ? 'day' : 'store'}>{s.now ? 'Open now' : 'No line'}</Pill>}</div>
        {s.line && <dl className="mt-2 grid gap-1">{c.lines.map((l) => { const v = shown(l, s.line!.values[l.key]); return v && <div key={l.key} className="flex justify-between gap-4 border-b border-line pb-1 last:border-0"><dt className="break-words text-mute">{l.title}</dt><dd className="text-right font-semibold break-words">{v}</dd></div>; })}</dl>}
        {s.line?.note && <p className="mt-2 break-words">{s.line.note}</p>}{measured(s).map((m) => <p key={m} className="mt-2 text-mute break-words">Measured {m}</p>)}<Extra s={s} c={c} />
        {(!c.ended || s.line) && <Button quiet={!!s.line} icon={Pencil} className={`${small} mt-3`} aria-label={`${s.line ? 'Correct' : 'Write'} ${at(s.at)}`} onClick={() => onOpen(s)}>{s.line ? 'Correct' : 'Write'}</Button>}</li>)}</ul>;
}

const Extra = ({ s, c }: { s: HourSlot; c: HourChart }) => <>{s.line?.late && <p className="mt-1 text-mute">Written later, {at(s.line.written)}</p>}{s.before.map((b, i) => <details key={i} className="mt-1"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Corrected: {b.why}</summary><p className="break-words text-mute line-through">{c.lines.map((l) => { const v = shown(l, b.values[l.key]); return v && `${l.title} ${v}`; }).filter(Boolean).join(', ')}{b.note && `. ${b.note}`}</p><p className="text-mute">{b.by}</p></details>)}</>;

/** On a computer: the hours beside each other, as on the big paper. */
function Grid({ c, slots, onOpen }: { c: HourChart; slots: HourSlot[]; onOpen: (s: HourSlot) => void }) {
    const cols = [...slots].reverse();
    const vitals = ['pressure', 'pulse', 'breaths', 'temperature', 'oxygen', 'awake'].map((k) => ({ k, cells: cols.map((s) => s.measured.flatMap((m) => shownValues(m.values)).filter((v) => v.key === k).at(-1)) })).filter((r) => r.cells.some(Boolean));
    const gap = (s: HourSlot) => (s.line ? '' : s.now ? 'bg-k-tint' : 'bg-[#fff5f6]');
    const head = 'w-44 py-2 pr-3 text-left font-semibold break-words';
    return (
        <table className="w-full table-fixed text-base max-lg:hidden"><caption className="sr-only">What was written for each time</caption>
            <thead><tr className="border-b-2 border-line"><th scope="col" className={head}>Line</th>{cols.map((s) => <th key={s.at} scope="col" className={`px-1 py-2 font-head text-lg ${gap(s)}`}>{s.at.slice(11)}</th>)}</tr></thead>
            <tbody>{vitals.map((r) => <tr key={r.k} className="border-b border-line"><th scope="row" className={`${head} text-mute`}>{r.cells.find(Boolean)!.title}</th>{r.cells.map((v, i) => <td key={i} className={`px-1 py-2 text-center break-words text-mute ${gap(cols[i]!)}`}>{v?.text.replace(/ (mmHg|\/min|°C)$/, '') ?? ''}</td>)}</tr>)}
                {c.lines.map((l) => <tr key={l.key} className="border-b border-line"><th scope="row" className={head}>{l.title}{l.unit && <span className="font-normal text-mute"> {l.unit}</span>}</th>{cols.map((s) => <td key={s.at} className={`px-1 py-2 text-center break-words ${gap(s)}`}>{s.line?.values[l.key] === undefined ? '' : l.kind === 'words' ? s.line.values[l.key] : numberText(Number(s.line.values[l.key]))}</td>)}</tr>)}
                <tr><th scope="row" className={head}>Who</th>{cols.map((s) => <td key={s.at} className={`px-1 py-2 text-center align-top text-sm break-words ${gap(s)}`}>{s.line ? s.line.by : s.now ? 'Open now' : <b className="text-bad">No line</b>}{(!c.ended || s.line) && <Button quiet className="mt-1.5 !min-h-11 w-full !px-1 !text-sm print:hidden" aria-label={`${s.line ? 'Correct' : 'Write'} ${at(s.at)}`} onClick={() => onOpen(s)}>{s.line ? 'Correct' : 'Write'}</Button>}</td>)}</tr></tbody></table>
    );
}

export default function StayHours({ page: p, ...frame }: CentreFrame & { page: StayHoursPage }) {
    const c = p.chart;
    const [open, setOpen] = useState<HourSlot | null>(null);
    const [from, setFrom] = useState(0);
    const [ends, setEnds] = useState(false);
    const drawn = c?.lines.filter((l) => l.kind !== 'words' && hourTrend(c, l.key).values.length > 1) ?? [];
    const [line, setLine] = useState('');
    const pick = drawn.find((l) => l.key === line) ?? drawn[0];
    const trend = c && pick ? hourTrend(c, pick.key) : null;
    const sum = c && balance(c);
    const slots = c?.slots.slice(from, from + 8) ?? [];
    const now = c?.slots.find((s) => s.now && !s.line);
    const missing = c?.slots.filter((s) => !s.now && !s.line).length ?? 0;
    const go = (s: HourSlot) => { setOpen(s); window.scrollTo(0, 0); };
    const unit = sum && !sum.mixed ? ` ${sum.unit}` : '';
    return (
        <CentreShell at="beds" title="By the hour" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/hours')}>Everybody</Button>{frame.new.includes('ward-nurse') && <Button quiet icon={Activity} onClick={() => router.visit(`/centre/stays/${p.id}/chart`)}>Measure and tasks</Button>}<CloseButtons id={p.id} here={p.open} fresh={frame.new.filter((k) => k !== 'hour-chart')} />{c && <Button quiet icon={Printer} onClick={() => window.print()}>Print</Button>}</div>
            {p.open && <DecisionNote d={p.decision} id={p.id} />}
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{p.place ?? 'No bed'}</p><p>File {p.patient.number}, {p.patient.age} years, born {day(p.patient.birthDate)}</p>{c && <p className="mt-1">{c.name}. {everyWords[String(c.every)]}, since {at(c.began)}{c.ended && `, ended ${at(c.ended)}`}</p>}
                {now && !open && !c?.ended && <Button icon={Pencil} className="mt-4 min-h-14 max-sm:w-full print:hidden" onClick={() => go(now)}>Write {now.at.slice(11)}</Button>}</section>
            {/* Under the name: whoever writes sees for whom. */}
            {open && c && <div className="mt-4"><Write key={open.at} p={p} c={c} slot={open} onDone={() => setOpen(null)} /></div>}
            {(!c || c.ended) && p.open && <div className="mt-4"><Begin p={p} /></div>}
            {c && <>
                <Tiles tiles={[{ area: 'store', icon: TriangleAlert, value: String(missing), label: 'Without a line', note: 'In 24 hours' }, ...(sum ? [{ area: 'centres', icon: ArrowDownToLine, value: numberText(sum.in), label: `Went in${unit}`, note: '24 hours' }, { area: 'support', icon: ArrowUpFromLine, value: numberText(sum.out), label: `Came out${unit}`, note: '24 hours' }, { area: 'control', icon: Scale, value: `${sum.more > 0 ? '+' : ''}${numberText(sum.more)}`, label: `Difference${unit}`, note: sum.missing > 0 ? 'Hours are missing in it' : 'In minus out' }] as const : [{ area: 'centres', icon: Clock4, value: String(c.slots.filter((s) => s.line).length), label: 'Lines written', note: '24 hours' }] as const)]} />
                {sum?.mixed && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>The units are not the same.</b> The sums add different things. Change the sheet, or do not use them.</p>}
                <Card title="Each time" note={sum && sum.missing > 0 ? `${sum.missing} ${sum.missing === 1 ? 'time has' : 'times have'} no line. The sums count only what was written` : 'Empty means: nobody wrote it'} className="mt-4"><Slots c={c} slots={slots} onOpen={go} /><Grid c={c} slots={slots} onOpen={go} />
                    {c.slots.length > 8 && <div className="mt-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} className={small} disabled={from + 8 >= c.slots.length} onClick={() => setFrom(from + 8)}>Older</Button><Button quiet icon={ArrowRight} className={small} disabled={from === 0} onClick={() => setFrom(Math.max(0, from - 8))}>Newer</Button></div>}</Card>
                {trend && pick && <><div className="mt-4 print:hidden"><Chips label="Show over the time" options={drawn.map((l) => [l.key, l.title])} value={pick.key} onPick={setLine} /></div><ChartCard title={pick.title} note={`${pick.unit ? `In ${pick.unit}. ` : ''}Times without a number are left out`} className="mt-3" first="Time" labels={trend.labels} series={[{ name: pick.title, values: trend.values }]} format={numberText}><LineChart label={pick.title} labels={trend.labels} series={[{ name: pick.title, values: trend.values }]} format={numberText} /></ChartCard></>}
                {!c.ended && p.open && <div className="mt-4 print:hidden">{ends ? <Card area="day" title="End it?"><p className="mb-3">Then nobody is asked for a line any more. What was written stays.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setEnds(false)}>Back</Button><Button onClick={() => router.post(`/centre/stays/${p.id}/hours/end`, {}, { onSuccess: () => setEnds(false) })}>End the chart</Button></div></Card> : <Button quiet onClick={() => setEnds(true)}>By the hour is not needed any more</Button>}</div>}</>}
            <div className="mt-4 print:hidden"><NotTheAlarm /></div>
        </CentreShell>
    );
}
