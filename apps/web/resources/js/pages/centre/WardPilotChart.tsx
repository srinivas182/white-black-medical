import { newKey } from '@bwm/domain/bill';
import { itemTitle, itemValue, pilotReasons, rowLook, type ChartRow, type PilotChart, type PilotReason } from '@bwm/domain/ward-pilot';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, PenLine, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Found } from '@/kit/pilot';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface File { pilot: { id: string; system: string; ward: string; minutes: number; live: boolean }; chart: PilotChart }

function Why({ chart, r, onDone }: { chart: string; r: ChartRow; onDone: () => void }) {
    const form = useForm<{ line: number; reason: PilotReason | ''; care: boolean | null; words: string; key: string }>({ line: r.line, reason: '', care: null, words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/pilot/charts/${chart}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Why are they different?" options={Object.entries(pilotReasons).map(([k, w]) => [k, w.title] as [PilotReason, string])} value={form.data.reason} onPick={(k) => { form.setData('reason', k); form.clearErrors('reason'); }} error={form.errors.reason} />
            <Chips label="Could it have harmed this patient?" options={[['no', 'No'], ['yes', 'Yes, or I am not sure']]} value={form.data.care === null ? '' : form.data.care ? 'yes' : 'no'} onPick={(k) => { form.setData('care', k === 'yes'); form.clearErrors('care'); }} error={form.errors.care} />
            {form.data.care && <p className="rounded-2xl bg-[#fde7ea] p-3.5"><b>Tell the doctor of this patient first,</b> then write it down here.</p>}
            <Field label="What did you find?" htmlFor="w-words" error={form.errors.words}><input id="w-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

const Side = ({ title, kind, s }: { title: string; kind: ChartRow['kind']; s: ChartRow['ours'] }) => <div className="min-w-0"><dt className="text-mute break-words">{title}</dt><dd>{s ? <><b className="num text-xl break-words">{itemValue(kind, s.value)}</b>{s.at && <span className="block">{s.at}</span>}</> : <span className="text-mute">Not there</span>}</dd></div>;

function Line({ f, r, may, mayGive, team }: { f: File; r: ChartRow; may: boolean; mayGive: boolean; team: { id: string; name: string }[] }) {
    const [open, setOpen] = useState(false);
    const look = rowLook[r.state];
    return (
        <li data-testid="pilot-line" className={`rounded-2xl border-2 p-3.5 ${r.waits ? 'border-bad bg-[#fff5f6]' : r.open ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-lg break-words">{itemTitle(r)}</h3><div className="flex flex-wrap gap-1.5">{r.waits && <Pill area="store" icon={TriangleAlert}>A lead has to look</Pill>}<Pill area={look.area} icon={r.state === 'same' ? CircleCheck : undefined}>{look.words}</Pill></div></div>
            <dl className="mt-1.5 grid grid-cols-2 gap-3"><Side title="Ours" kind={r.kind} s={r.ours} /><Side title={f.pilot.system} kind={r.kind} s={r.theirs} /></dl>
            {r.state === 'time' && <p className="mt-1">{r.minutes} minutes lie between. Your hospital allows {f.pilot.minutes}.</p>}
            {r.answer && <p className="mt-2 break-words"><b>{pilotReasons[r.answer.reason].title}.</b> {r.answer.words} <span className="text-mute">{r.answer.by}{r.answer.lead && ', lead'}, {at(r.answer.at)}</span></p>}
            {r.state !== 'same' && may && (open ? <Why chart={f.chart.id} r={r} onDone={() => setOpen(false)} /> : <Button quiet={!r.open} icon={PenLine} className={`${small} mt-2.5`} aria-label={`${r.answer ? 'Say something else' : 'Say why'}: ${itemTitle(r)}`} onClick={() => setOpen(true)}>{r.answer ? 'Say something else' : 'Say why'}</Button>)}
            {r.answer && (r.task || mayGive) && <Found pilot={f.pilot.id} line={`a${r.answer.id}`} about={r.answer.words ?? itemTitle(r)} task={r.task} team={team} may={mayGive} />}
        </li>
    );
}

/** One day of one patient in both systems. */
export default function WardPilotChart({ file: f, gives, team, mayGive, ...frame }: CentreFrame & { file: File; gives: boolean; team: { id: string; name: string }[]; mayGive: boolean }) {
    const c = f.chart;
    const [same, setSame] = useState(false);
    const off = c.rows.filter((r) => r.state !== 'same');
    const good = c.rows.filter((r) => r.state === 'same');
    return (
        <CentreShell at="beds" title="Both charts" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/pilot/${f.pilot.id}`)}>All charts</Button></div>
            <section data-area={c.care ? 'store' : c.open ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold break-words">{c.name}{c.bed && `, ${f.pilot.ward}, bed ${c.bed}`}, {day(c.day)}</p><h2 className="text-3xl break-words">{off.length === 0 ? 'Every line says the same' : c.care ? 'Something could have harmed' : c.open ? `${c.open} ${c.open === 1 ? 'line needs' : 'lines need'} a reason` : 'Every difference is explained'}</h2><p className="mt-1 text-lg">{c.same} of {c.all} lines are the same. Typed by {c.by}, {at(c.at)}.</p></section>
            {c.mine && c.open > 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>You typed this chart.</b> Somebody else looks why something is different.</p>}
            {off.length > 0 && <Card area="store" title="Different" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{off.map((r) => <Line key={r.line} f={f} r={r} may={!c.mine && f.pilot.live} mayGive={mayGive && gives && f.pilot.live} team={team} />)}</ul></Card>}
            <Card area="money" title="The same" note={`${good.length} ${good.length === 1 ? 'line' : 'lines'}`} className="mt-4" action={good.length > 0 ? <Button quiet className={small} aria-expanded={same} onClick={() => setSame(!same)}>{same ? 'Hide' : 'Show'}</Button> : undefined}>{good.length === 0 ? <p>None.</p> : same && <ul className="grid gap-3 lg:grid-cols-2">{good.map((r) => <Line key={r.line} f={f} r={r} may={false} mayGive={false} team={[]} />)}</ul>}</Card>
            <p className="mt-4 text-mute">Not compared here: notes, how awake somebody is, and extra oxygen. They are written in other words in each system, so a person has to read both.</p>
        </CentreShell>
    );
}
