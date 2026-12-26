import { columnsLack, importFields, type ImportField, type ImportFile, type ImportLine } from '@bwm/domain/start';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, Copy, Download, FileSearch, Trash2, Undo2, UserCheck, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Only = 'error' | 'maybe' | 'same' | 'ok' | 'saved' | 'left' | 'kept';
const names: Record<Only, string> = { error: 'To correct', maybe: 'Perhaps here already', same: 'Here already', ok: 'Fine', saved: 'Saved', left: 'Left out', kept: 'Stay' };

function Columns({ f }: { f: ImportFile }) {
    const [fields, setFields] = useState<(ImportField | null)[]>(f.columns.map((c) => c.field));
    const [order, setOrder] = useState(f.order);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const lacks = columnsLack(fields);
    const born = f.columns[fields.indexOf('birth_date')];
    return (
        <Card title="Which column is what?" note={`${f.columns.length} columns, ${f.rows} lines. We guessed, please check`} className="mt-4">
            <ul className="grid gap-3 lg:grid-cols-2">{f.columns.map((c, i) => (
                <li key={c.index} className={`rounded-2xl border-[1.5px] p-3.5 ${fields[i] ? 'border-k-light' : 'border-line'}`}>
                    <label htmlFor={`col-${i}`} className="font-head text-lg font-bold break-words">{c.name}</label>
                    <p className="mb-2 break-words text-mute">{c.samples.length ? `For example: ${c.samples.join(', ')}` : 'Empty'}</p>
                    <select id={`col-${i}`} value={fields[i] ?? ''} onChange={(e) => { setFields(fields.map((x, k) => (k === i ? (e.target.value || null) as ImportField | null : x))); setError(undefined); }}><option value="">Leave it out</option>{importFields.map((x) => <option key={x.key} value={x.key}>{x.title}</option>)}</select>
                </li>))}</ul>
            {born && <div className="mt-4">{f.sure ? <p className="flex items-center gap-2"><Check size={20} aria-hidden />The days say themselves how they are written: {{ dmy: 'day first', mdy: 'month first', ymd: 'year first' }[order]}.</p>
                : <Chips label={`How is the birth date written, for example ${born.samples[0] ?? '03/04/1980'}?`} options={[['dmy', 'Day first'], ['mdy', 'Month first'], ['ymd', 'Year first']]} value={order} onPick={setOrder} />}</div>}
            {wrong(error ?? lacks ?? undefined)}
            <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Trash2} onClick={() => router.post(`/centre/import/${f.id}/throw`)}>Throw it away</Button><Button icon={FileSearch} className="flex-1 sm:flex-none" disabled={busy || lacks !== null} onClick={() => router.post(`/centre/import/${f.id}/columns`, { fields, order }, { onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => setError(Object.values(e)[0]) })}>{busy ? 'Checking' : 'Check all lines'}</Button></div>
        </Card>
    );
}

function Line({ l, take, onTake }: { l: ImportLine; take: boolean; onTake?: () => void }) {
    return (
        <li className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
            <span className="num rounded-xl bg-k-tint px-2.5 py-1" aria-label={`Line ${l.line}`}>{l.line}</span>
            <div className="min-w-40 flex-1"><b className="font-head text-lg break-words">{l.name || 'No name can be read'}</b>{l.born && <span className="text-mute">, born {day(l.born)}</span>}{l.words.map((w) => <p key={w} className="break-words">{w}</p>)}</div>
            {onTake && <Button quiet={!take} className={small} aria-pressed={take} aria-label={`Line ${l.line} is somebody else`} onClick={onTake}>{take ? 'Will be saved' : 'Somebody else'}</Button>}
        </li>
    );
}

export default function Import({ file: f, ...frame }: CentreFrame & { file: ImportFile & { only: Only } }) {
    const [take, setTake] = useState<string[]>([]);
    const [all, setAll] = useState(false);
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const works = f.state === 'checking' || f.state === 'saving';
    useEffect(() => {
        if (!works) return;
        const timer = setInterval(() => router.reload({ only: ['file'] }), 2500);
        return () => clearInterval(timer);
    }, [works]);
    const c = f.counts;
    const will = c.ok + (all ? c.maybe : take.length);
    const show = (['error', 'maybe', 'same', 'ok', 'saved', 'kept', 'left'] as const).filter((k) => c[k] > 0);
    const send = (path: string, data: Record<string, string[] | boolean> = {}) => router.post(`/centre/import/${f.id}/${path}`, data, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } });
    const head = { columns: ['Look at the columns', 'Nothing is saved yet.'], checking: [`${c.checked} of ${f.rows} lines are checked`, 'You can leave this page. It goes on by itself.'], look: [`${will} ${will === 1 ? 'patient' : 'patients'} can be saved`, c.error ? `${c.error} ${c.error === 1 ? 'line has' : 'lines have'} a mistake and stay out. Correct them in your list, and bring it in again: who is here already is left out by itself.` : 'No line has a mistake.'], saving: [`${c.saved} patients are saved`, 'You can leave this page. It goes on by itself.'], done: [`${f.saved} patients are here now`, 'Nobody gets a message before you have asked them.'], undone: ['This list was taken back', c.kept ? `${c.kept} files stay, because somebody has used or changed them.` : 'Your centre is as before.'], thrown: ['This list was thrown away', 'No patient was saved.'] }[f.state];
    return (
        <CentreShell at="import" title="Bring in your patients" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/import')}>All lists</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7" aria-live="polite">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head[0]}</h2><p className="mt-1 text-lg break-words">{head[1]}</p>
                    {works && <div className="mt-3 h-3 overflow-hidden rounded-full bg-white" role="progressbar" aria-label="How far" aria-valuemin={0} aria-valuemax={f.rows} aria-valuenow={f.state === 'checking' ? c.checked : c.saved}><div className="h-full rounded-full bg-k" style={{ width: `${Math.max(3, (100 * (f.state === 'checking' ? c.checked : c.saved)) / f.rows)}%` }} /></div>}</div>
                {f.state === 'look' && <Button icon={UserCheck} className="min-h-14 max-sm:w-full" disabled={busy || will === 0} onClick={() => send('save', { take, all })}>{busy ? 'Saving' : `Save ${will} patients`}</Button>}
                {f.state === 'done' && <Button icon={Users} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Open patients</Button>}
            </section>
            {f.state === 'columns' ? <Columns f={f} /> : (
                <>
                    <Tiles tiles={f.state === 'look' || f.state === 'checking' ? [
                        { area: 'money', icon: Check, value: String(c.ok), label: 'Fine' }, { area: 'support', icon: CircleAlert, value: String(c.error), label: 'To correct' }, { area: 'day', icon: Users, value: String(c.maybe), label: 'Perhaps here already', note: 'You decide' }, { area: 'centres', icon: Copy, value: String(c.same), label: 'Here already', note: 'Left out' },
                    ] : [
                        { area: 'money', icon: Check, value: String(f.saved), label: 'Saved' }, { area: 'support', icon: CircleAlert, value: String(c.error), label: 'Had a mistake' }, { area: 'day', icon: Users, value: String(c.left), label: 'Left out' }, { area: 'centres', icon: Copy, value: String(c.same), label: 'Were here already' },
                    ]} />
                    {!works && f.state !== 'thrown' && <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                        <Card title="Line by line" note="The number is the line in your file">
                            <div role="group" aria-label="Which lines" className="mb-3 flex flex-wrap gap-2">{show.map((k) => <button key={k} type="button" aria-pressed={f.only === k} onClick={() => router.get(`/centre/import/${f.id}`, { only: k }, { preserveState: true, preserveScroll: true, only: ['file'], replace: true })} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${f.only === k ? 'border-k bg-k text-white' : 'border-line'}`}>{names[k]}, {c[k]}</button>)}</div>
                            {f.state === 'look' && f.only === 'maybe' && <label className="mb-3 flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0 accent-k" checked={all} onChange={(e) => setAll(e.target.checked)} /><span>All of these are other people. Save them too</span></label>}
                            {f.lines.length ? <ul className="grid gap-3">{f.lines.map((l) => <Line key={l.id} l={l} take={all || take.includes(l.id)} onTake={f.state === 'look' && l.state === 'maybe' && !all ? () => setTake(take.includes(l.id) ? take.filter((x) => x !== l.id) : [...take, l.id]) : undefined} />)}</ul> : <p>No line here.</p>}
                            {f.lines.length === 100 && <p className="mt-3 text-mute">The first 100 are shown. The file with all of them is on this page.</p>}
                        </Card>
                        <div className="grid gap-4">
                            <Card title="All lines" note={`${f.rows} in the file`}><BarList max={f.rows} rows={show.map((k) => ({ name: names[k], value: c[k] }))} /></Card>
                            {c.error + c.maybe + c.same + c.left > 0 && <Card title="Correct them" note="Line numbers and what is wrong. No name stands in this file"><a href={`/centre/import/${f.id}/problems`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-2 border-line px-4 font-head font-bold"><Download size={20} aria-hidden />Get the list of mistakes</a></Card>}
                            {f.state === 'look' && <Card title="Not now" note={`The lines are gone by themselves on ${day(f.until.slice(0, 10))}, ${f.until.slice(11)}`}><div className="flex flex-wrap gap-2.5"><Button quiet icon={Trash2} disabled={busy} onClick={() => send('throw')}>Throw it away</Button></div></Card>}
                            {f.mayUndo && f.undoUntil && <Card title="Take it back" note={`Until ${day(f.undoUntil.slice(0, 10))}`}>
                                <p>The new files of this list are deleted. Files with a visit, a bill or a correction stay.</p>
                                {sure ? <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(false)}>Back</Button><Button icon={Undo2} disabled={busy} onClick={() => send('undo')}>Yes, take back {f.saved}</Button></div> : <Button quiet icon={Undo2} className="mt-3" onClick={() => setSure(true)}>Take it back</Button>}
                            </Card>}
                        </div>
                    </div>}
                    {f.state === 'thrown' && <Pill area="setup">Nothing is kept</Pill>}
                </>
            )}
        </CentreShell>
    );
}
