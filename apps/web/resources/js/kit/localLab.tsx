import { rangeSay, type Beside, type FileAsk, type LocalLabPage, type LocalTest, type OutsideFile } from '@bwm/domain/local-lab';
import { labTrialRules } from '@bwm/domain/lab-trial';
import type { AskColumns } from '@bwm/domain/matching';
import { router, useForm } from '@inertiajs/react';
import { FileUp, Link2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { when } from './lab';
import { ColumnPick } from './matching';
import { day } from './money';
import { small, taken, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

type Errors = Record<string, string | undefined>;

/** This test of one laboratory is that test of the country. Somebody has both handbooks open. */
export function LinkForm({ t, p, onDone }: { t: LocalTest; p: LocalLabPage; onDone: () => void }) {
    const form = useForm({ name: t.link ?? t.maybe ?? '', compared: false as boolean });
    const e = form.errors as Errors;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/tests/local/link/${t.id}`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label={`What is "${t.name}"?`} htmlFor={`l-${t.id}`} error={e.name}><select id={`l-${t.id}`} value={form.data.name} onChange={(x) => { form.setData('name', x.target.value); form.clearErrors(); }}><option value="">Choose</option>{p.names.map((n) => <option key={n.id} value={n.id}>{n.title}{n.names.length ? ` (${n.names.join(', ')})` : ''}</option>)}</select></Field>
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.compared} onChange={(x) => { form.setData('compared', x.target.checked); form.clearErrors('compared'); }} className="!size-6 !min-h-0 shrink-0" />I have compared it with the handbook of {t.lab}</label>{wrong(e.compared)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Link2} disabled={form.processing || !form.data.name}>It is this test</Button></div>
        </form>
    );
}

const titles = Object.fromEntries(Object.entries(labTrialRules.columns).map(([k, v]) => [k, k === 'code' ? 'Our number on the tube' : v.title]));

/** The file of another laboratory. Columns, names, words and units are asked once and kept for this laboratory. */
export function ReadFile({ p, columns, ask }: { p: LocalLabPage; columns: AskColumns | null; ask: FileAsk[] | null }) {
    const form = useForm({ lab: p.labs.length === 1 ? p.labs[0]!.id : '', file: null as File | null, number: '', signed: '', day: p.today, mark: '', chosen: {} as Record<string, string>, names: {} as Record<string, string> });
    const [round, setRound] = useState(0);
    const e = form.errors as Errors;
    const lab = p.labs.find((l) => l.id === form.data.lab);
    const set = (k: 'number' | 'signed' | 'day', v: string) => { form.setData(k, v); form.clearErrors(k); };
    if (p.labs.length === 0) return <p>First add the other laboratory and its tests, under Laboratories and tests.</p>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, mark: columns?.mark ?? '', chosen: columns ? d.chosen : {}, names: Object.entries(d.names).map(([said, to]) => ({ said, to })) } as never)); form.post('/centre/tests/local/read', { preserveScroll: 'errors', forceFormData: true, onSuccess: (r) => { if (taken(r)) { form.reset(); setRound(round + 1); } } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Laboratory" htmlFor="o-lab" error={e.lab}><select id="o-lab" value={form.data.lab} onChange={(x) => { form.setData((d) => ({ ...d, lab: x.target.value, names: {} })); form.clearErrors(); }}><option value="">Choose</option>{p.labs.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</select></Field>
                <Field label="File with results" unit="CSV" htmlFor="o-file" error={e.file}><input key={round} id="o-file" type="file" accept=".csv,.txt" onChange={(x) => { form.setData('file', x.target.files?.[0] ?? null); form.clearErrors(); }} /></Field>
                <Field label="Number of the report" htmlFor="o-number" error={e.number}><input id="o-number" maxLength={60} autoComplete="off" value={form.data.number} onChange={(x) => set('number', x.target.value)} /></Field>
                <Field label="Who signed it there" htmlFor="o-signed" error={e.signed}><input id="o-signed" maxLength={80} autoComplete="off" value={form.data.signed} onChange={(x) => set('signed', x.target.value)} /></Field>
                <Field label="Day of the report" htmlFor="o-day" error={e.day}><input id="o-day" type="date" max={p.today} className="sm:!w-56" value={form.data.day} onChange={(x) => set('day', x.target.value)} /></Field>
            </div>
            {columns && <ColumnPick ask={columns} titles={titles} value={form.data.chosen} onChange={(c) => { form.setData('chosen', c); form.clearErrors(); }} error={e.columns} />}
            {ask && <fieldset className="rounded-2xl bg-[#fff1cf] p-4"><legend className="sr-only">What is what?</legend><p role="alert" className="font-semibold">This laboratory uses words that are new to us. What do they mean? We ask only once.</p>
                <div className="mt-3 grid gap-3 sm:grid-cols-2">{ask.map((a) => <label key={a.key} className="grid content-end gap-1"><span className="font-semibold break-words">{a.kind === 'unit' ? `${a.example} comes in "${a.said}". Here it is "${lab?.parts.find((x) => a.key.startsWith(`unit:${x.key.split(':')[1]}:`))?.unit ?? ''}"` : a.said}{a.kind !== 'unit' && <span className="font-normal text-mute">, {a.kind === 'test' ? `for example ${a.example}` : a.example}</span>}</span>
                    <select value={form.data.names[a.key] ?? ''} onChange={(x) => form.setData('names', { ...form.data.names, [a.key]: x.target.value })}><option value="">Choose</option>{a.kind === 'test' ? <>{(lab?.parts ?? []).map((x) => <option key={x.key} value={x.key}>{x.title}{x.unit && `, ${x.unit}`}</option>)}<option value="skip">Leave it out, we do not have this test</option></> : a.kind === 'unit' ? <><option value="same">The same unit, only written in another way</option><option value="other">Another unit. Do not take it over</option></> : a.options.map((w) => <option key={w} value={w}>{w}</option>)}</select></label>)}</div></fieldset>}
            <Button type="submit" icon={FileUp} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing || !form.data.file || !form.data.lab}>Read the file</Button>
            <p className="text-mute">We match by our number on the tube, never by a name. We never convert a unit. The file is read once and not kept.</p>
        </form>
    );
}

export function FileRow({ f }: { f: OutsideFile }) {
    const [open, setOpen] = useState(false);
    return (
        <li data-testid="file" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{f.lab}, report {f.number}</b>{f.look > 0 ? <Pill area="support" icon={TriangleAlert}>{f.look === 1 ? '1 needs a look' : `${f.look} need a look`}</Pill> : <Pill area="money">All taken over</Pill>}</div>
            <p className="break-words">{f.taken} {f.taken === 1 ? 'result' : 'results'} taken over{f.same > 0 && `, ${f.same} were here already`}.</p><p className="text-mute break-words">Signed there by {f.signed}, {day(f.day)}. Read by {f.by}, {when(f.at)}</p>
            {f.rows.length > 0 && <><Button quiet className={`${small} mt-2`} aria-expanded={open} aria-label={`${open ? 'Close' : 'What needs a look'}: report ${f.number}`} onClick={() => setOpen(!open)}>{open ? 'Close' : 'What needs a look'}</Button>{open && <ul className="mt-2 grid gap-2">{f.rows.map((r, i) => <li key={i} className="rounded-xl bg-[#ffe9e5] p-3 break-words"><b>Tube {r.code}, {r.test}</b><span className="block">{r.words}</span></li>)}</ul>}</>}</li>
    );
}

/** The same test from two laboratories. Side by side, never in one line of numbers. */
export function BesideCard({ all }: { all: Beside[] }) {
    if (all.length === 0) return null;
    return (
        <Card area="centres" title="The same test, other laboratories" note="Each laboratory has its own way to measure and its own range. A difference can come from the laboratory" className="mt-4"><div className="grid items-start gap-4 lg:grid-cols-2">{all.map((b) => <section key={b.title} aria-label={b.title}><h3 className="text-lg break-words">{b.title}</h3>
            {b.units && <p className="my-2 flex items-start gap-2 rounded-xl bg-[#fff1cf] p-3 font-semibold"><TriangleAlert aria-hidden className="mt-0.5 shrink-0" />Two units. Do not compare the numbers.</p>}
            <ul className="grid gap-2">{b.rows.map((r) => <li key={r.id} className="rounded-xl border-[1.5px] border-line p-3"><div className="flex flex-wrap items-center justify-between gap-2"><p className="min-w-0 break-words"><b>{r.lab}</b><span className="block text-mute">{day(r.day)}</span></p><Button quiet className={small} aria-label={`Open the result of ${r.lab}, ${day(r.day)}`} onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Open</Button></div>
                {r.values.map((v) => <p key={v.name} className="mt-1 break-words">{v.name}: <b className="num">{v.value}</b> {v.unit} <span className="text-mute">({rangeSay(v)})</span>{v.flag !== '' && v.flag !== 'none' && <b className="text-bad"> outside its range</b>}</p>)}</li>)}</ul></section>)}</div></Card>
    );
}
