import { newKey } from '@bwm/domain/bill';
import { theatreSides, type TheatreSide } from '@bwm/domain/theatre';
import { countHead, countLook, offWords, type CountFile } from '@bwm/domain/theatre-count';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Boxes, ListChecks, Minus, OctagonX, Plus, TestTubes, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { clock, SampleLine, Second } from '@/kit/count';
import type { CentreFrame } from '@/kit/page';
import { loud } from '@/kit/scan';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

type Errors = Record<string, string | undefined>;
type Kept = { second: string; setSecond: (id: string) => void };
const path = (f: CountFile, what = '') => `/centre/theatre/${f.id}/count${what}`;

/** How many: big buttons for one finger, and a field for the rest. */
function Many({ id, label, value, onChange, error }: { id: string; label: string; value: string; onChange: (v: string) => void; error?: string }) {
    const n = Number(value || 0);
    return <div className="rounded-2xl bg-white p-3"><div className="flex flex-wrap items-center gap-2"><label htmlFor={id} className="min-w-32 flex-1 font-head text-lg font-bold break-words">{label}</label><div className="flex items-center gap-2"><Button quiet icon={Minus} aria-label={`One less: ${label}`} disabled={n <= 0} onClick={() => onChange(String(n - 1))} /><input id={id} inputMode="numeric" autoComplete="off" maxLength={3} className="!w-20 text-center font-head !text-xl !font-bold" value={value} onChange={(e) => onChange(e.target.value.replace(/\D/g, ''))} /><Button quiet icon={Plus} aria-label={`One more: ${label}`} onClick={() => onChange(String(n + 1))} /></div></div>{wrong(error)}</div>;
}

function PutIn({ f, k, onDone }: { f: CountFile; k: Kept; onDone: () => void }) {
    const names = [...new Set([...(f.list?.items ?? []), ...f.want.map((w) => w.name)])];
    const [n, setN] = useState<Record<string, string>>({});
    const [other, setOther] = useState('');
    const form = useForm({ key: newKey() });
    const e = form.errors as Errors;
    const items = [...names.map((name) => ({ name, n: Number(n[name] || 0) })), ...(other.trim() ? [{ name: other.trim(), n: Number(n['+'] || 0) }] : [])].filter((i) => i.n > 0);
    return (
        <Card area="support" title={f.want.length ? 'More goes onto the table' : 'What goes onto the table'} note="Count each thing aloud, two people">
            <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3" onSubmit={(ev) => { ev.preventDefault(); form.transform((d) => ({ ...d, items, second: k.second }) as never); form.post(path(f, '/in'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {names.map((name, i) => <Many key={name} id={`i-${i}`} label={name} value={n[name] ?? ''} onChange={(v) => { setN({ ...n, [name]: v }); form.clearErrors(); }} />)}
                <div className="rounded-2xl bg-white p-3"><Field label="Something else" unit="can stay empty" htmlFor="i-other"><input id="i-other" maxLength={80} autoComplete="off" value={other} onChange={(ev) => setOther(ev.target.value)} /></Field>{other.trim() && <Many id="i-more" label="How many?" value={n['+'] ?? ''} onChange={(v) => setN({ ...n, '+': v })} />}</div>
                {wrong(e.items)}
                <Second id="i-second" people={f.people} value={k.second} onPick={(s) => { k.setSecond(s); form.clearErrors(); }} error={e.second} />
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

/** Nobody sees here how many it should be. Whoever knows the number, finds the number. */
function Counting({ f, k, onDone }: { f: CountFile; k: Kept; onDone: () => void }) {
    const times = f.list!.times;
    const [n, setN] = useState<Record<string, string>>({});
    const form = useForm({ time: f.state === 'wrong' || times.length === 1 ? times.find((t) => t.last)!.words : '', key: newKey() });
    const e = form.errors as Errors;
    const [half, setHalf] = useState('');
    return (
        <Card area="support" title="Count aloud" note="Type what you both see. How many it should be, the page says afterwards">
            <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3" onSubmit={(ev) => { ev.preventDefault(); if (f.want.some((w) => (n[w.name] ?? '') === '')) { setHalf('Type a number at each line. Type 0 if there is none.'); return; } form.transform((d) => ({ ...d, second: k.second, found: f.want.map((w) => ({ name: w.name, n: Number(n[w.name]) })) }) as never); form.post(path(f), { preserveScroll: true, onSuccess: (p) => { const kind = (p.props.message as { kind?: string } | null)?.kind; if (kind === 'stopped') loud(); if (kind) onDone(); } }); }}>
                <div className="rounded-2xl bg-white p-3"><Chips label="Which count is it?" about="Which count" options={times.map((t) => [t.words, t.words])} value={form.data.time} onPick={(t) => { form.setData('time', t); form.clearErrors(); }} error={e.time} /></div>
                {f.want.map((w, i) => <Many key={w.name} id={`c-${i}`} label={w.name} value={n[w.name] ?? ''} onChange={(v) => { setN({ ...n, [w.name]: v }); setHalf(''); }} />)}
                {wrong(half || e.found)}
                <Second id="c-second" people={f.people} value={k.second} onPick={(s) => { k.setSecond(s); form.clearErrors(); }} error={e.second} />
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>We have counted</Button></div>
            </form>
        </Card>
    );
}

function Settle({ f, onDone }: { f: CountFile; onDone: () => void }) {
    const form = useForm({ picture: null as boolean | null, words: '', doctor: f.surgeon, key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    return (
        <Card area="store" title="It is still not right" note="The count stays wrong in the record. Write what was done about it">
            <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.post(path(f, '/settle'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="Was a picture made?" about="Picture" options={[['yes', 'Yes'], ['no', 'No']]} value={d.picture === null ? '' : d.picture ? 'yes' : 'no'} onPick={(v) => { form.setData('picture', v === 'yes'); form.clearErrors(); }} error={e.picture} />
                <Field label="What was done, and what came out of it?" htmlFor="s-words" error={e.words}><textarea id="s-words" rows={3} maxLength={400} value={d.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors(); }} /></Field>
                <Field label="Which doctor decided it?" htmlFor="s-doctor" error={e.doctor}><select id="s-doctor" value={d.doctor} onChange={(ev) => form.setData('doctor', ev.target.value)}>{f.doctors.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

function Team({ f, onDone }: { f: CountFile; onDone: () => void }) {
    const form = useForm({ goes: '', comes: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(path(f, '/team'), { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Who goes?" htmlFor="t-goes" error={form.errors.goes}><input id="t-goes" maxLength={120} autoComplete="off" value={form.data.goes} onChange={(e) => { form.setData('goes', e.target.value); form.clearErrors(); }} /></Field><Field label="Who takes over?" htmlFor="t-comes" error={form.errors.comes}><input id="t-comes" maxLength={120} autoComplete="off" value={form.data.comes} onChange={(e) => { form.setData('comes', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function AddSample({ f, k, onDone }: { f: CountFile; k: Kept; onDone: () => void }) {
    const form = useForm({ what: '', side: '' as TheatreSide | '', keep: '', over: '', key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    const other = (f.side === 'left' && d.side === 'right') || (f.side === 'right' && d.side === 'left');
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, side: x.side || null, second: k.second }) as never); form.post(`/centre/theatre/${f.id}/samples`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); }, onError: (x) => { if (x.over) loud(); } }); }}>
            <Field label="What is it, and from where?" unit="as the surgeon says it" htmlFor="x-what" error={e.what}><input id="x-what" maxLength={160} autoComplete="off" value={d.what} onChange={(ev) => { form.setData('what', ev.target.value); form.clearErrors(); }} /></Field>
            <Chips label="Which side?" about="Side of the sample" options={Object.entries(theatreSides) as [TheatreSide, string][]} value={d.side} onPick={(side) => { form.setData('side', side); form.clearErrors(); }} error={e.side} />
            {other && <div role="alert" className="rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4"><p className="flex items-center gap-2 font-head text-xl font-bold text-bad"><OctagonX size={26} aria-hidden />The operation is on the other side: {theatreSides[f.side]}</p><Field label="Is it right all the same? Why?" htmlFor="x-over" error={e.over}><input id="x-over" maxLength={200} autoComplete="off" value={d.over} onChange={(ev) => { form.setData('over', ev.target.value); form.clearErrors(); }} /></Field></div>}
            <Field label="In what does it lie?" unit="can stay empty" htmlFor="x-keep" error={e.keep}><input id="x-keep" maxLength={80} autoComplete="off" value={d.keep} onChange={(ev) => form.setData('keep', ev.target.value)} /></Field>
            <Second id="x-second" people={f.people} value={k.second} onPick={(s) => { k.setSecond(s); form.clearErrors(); }} error={e.second} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Put it on the list</Button></div>
        </form>
    );
}

type Open = 'in' | 'count' | 'settle' | 'without' | 'team' | 'sample' | null;

/** What went in, what came out, and what goes to a laboratory. */
export default function TheatreCount({ file: f, ...frame }: CentreFrame & { file: CountFile }) {
    const [open, setOpen] = useState<Open>(null);
    const [second, setSecond] = useState('');
    const [undo, setUndo] = useState<number | null>(null);
    const { stale } = useLive('file', f, 20, open === null && !f.signed);
    const [head, look] = [countHead(f), countLook[f.state]];
    const k = { second, setSecond };
    const close = () => setOpen(null);
    const live = f.samples.filter((s) => s.off === null);
    const bad = f.state === 'wrong';
    const counts = f.lines.filter((l) => l.kind === 'count');
    return (
        <CentreShell at="theatre" title="Count and samples" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/theatre/${f.id}`)}>The operation</Button></div>
            {stale && <p role="alert" className="mb-3 font-semibold text-bad">Nothing new comes in. Look at your internet.</p>}
            <section role={bad ? 'alert' : undefined} data-area={look.area} className={`hero rounded-3xl p-5 lg:p-7 ${bad ? 'border-[4px] border-bad' : ''}`}><p className="break-words">{f.name}{f.number !== null && `, file ${f.number}`}. {f.what}, <b>{theatreSides[f.side]}</b></p><h2 className={`mt-1 flex items-center gap-2 text-3xl ${bad ? 'text-bad' : ''}`}>{bad && <OctagonX size={34} aria-hidden className="shrink-0" />}{head.title}</h2>{f.off.length > 0 && <ul className="mt-3 grid gap-2">{f.off.map((o) => <li key={o.name} className="rounded-2xl bg-white p-3 font-head text-xl font-bold break-words">{offWords(o)}</li>)}</ul>}<p className="mt-2 text-lg">{head.text}</p>
                {f.settled && <p className="mt-2 rounded-2xl bg-white p-3 break-words"><b>{f.settled.picture ? 'A picture was made.' : 'No picture was made.'}</b> {f.settled.words}<span className="block text-mute">Decided by {f.settled.doctor}. Written by {f.settled.staff}, {clock(f.settled.at)}</span></p>}
                {f.may && open === null && <div className="mt-4 flex flex-wrap gap-2.5">{f.list && f.want.length > 0 && <Button icon={ListChecks} quiet={f.state === 'right'} className="min-h-14 max-sm:w-full" onClick={() => setOpen('count')}>{bad ? 'Count again' : 'Count now'}</Button>}<Button icon={Boxes} quiet={f.want.length > 0} className={f.want.length ? '' : 'min-h-14 max-sm:w-full'} onClick={() => setOpen('in')}>{f.want.length ? 'More goes in' : 'Write down what goes in'}</Button>{bad && <Button quiet onClick={() => setOpen('settle')}>It is still not right</Button>}{(f.state === 'none' || f.state === 'open') && <Button quiet onClick={() => setOpen('without')}>Nobody can count</Button>}</div>}</section>
            <div className={open && open !== 'team' && open !== 'sample' ? 'mt-4' : ''}>{open === 'in' ? <PutIn f={f} k={k} onDone={close} /> : open === 'count' ? <Counting f={f} k={k} onDone={close} /> : open === 'settle' ? <Settle f={f} onDone={close} /> : open === 'without' ? <Card area="store" title="Nobody can count" note="An emergency is never held up"><WordsForm path={path(f, '/without')} more={{ key: newKey() }} label="Why?" button="Write it down" onDone={close} /></Card> : null}</div>
            {open !== 'count' && <Tiles tiles={[{ area: 'centres', icon: Boxes, value: String(f.want.reduce((n, w) => n + w.n, 0)), label: 'Things put in' }, { area: look.area, icon: ListChecks, value: String(counts.length), label: counts.length === 1 ? 'Count' : 'Counts', note: counts.some((l) => l.bad) ? 'One was wrong' : undefined }, { area: 'support', icon: TestTubes, value: String(live.length), label: live.length === 1 ? 'Sample' : 'Samples' }, { area: live.some((s) => !s.here) ? 'day' : 'money', icon: TestTubes, value: String(live.filter((s) => !s.here).length), label: 'Not in the laboratory' }]} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card area="support" title="Samples" note="Say it back aloud. Put the label on before the next one is taken out">{f.samples.length > 0 && <ul className="grid gap-3">{f.samples.map((s) => <SampleLine key={s.id} s={s} may={f.carry} change={!f.signed} />)}</ul>}
                        {live.length === 0 && <p>{f.noSample ? 'Nothing was taken out for a laboratory.' : 'Nobody has said yet if there is one.'}</p>}
                        {f.may && (open === 'sample' ? <AddSample f={f} k={k} onDone={close} /> : <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Plus} onClick={() => setOpen('sample')}>Add a sample</Button>{live.length === 0 && !f.noSample && <Button quiet onClick={() => router.post(`/centre/theatre/${f.id}/samples/none`, { key: newKey() }, { preserveScroll: true })}>There is no sample</Button>}</div>)}</Card>
                    {open !== 'count' && f.want.length > 0 && <Card title="Has to come out again"><ul className="grid gap-2">{f.want.map((w) => <li key={w.name} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="break-words">{w.name}</span><b className="num font-head text-xl">{w.n}</b></li>)}</ul></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {f.may && <Card title="Somebody goes, somebody comes" note="In the middle of an operation">{open === 'team' ? <Team f={f} onDone={close} /> : <Button quiet icon={Users} onClick={() => setOpen('team')}>Write down the change</Button>}</Card>}
                    {open !== 'count' && <Card title="Every line" note="Nobody can change these lines">{f.lines.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{f.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0"><p className={l.gone ? 'line-through opacity-60' : ''}><b className={l.bad ? 'text-bad' : ''}>{l.kind === 'in' ? 'Put in: ' : l.kind === 'undo' ? 'Taken back: ' : l.kind === 'settle' ? 'Still not right: ' : l.kind === 'without' ? 'Not counted: ' : ''}</b>{l.words}{l.bad && <span className="ml-2 inline-block"><Pill area="store">Wrong</Pill></span>}</p><p className="text-mute">{l.by}{l.second && ` with ${l.second}`}, {clock(l.at)}</p>
                        {f.may && l.kind === 'in' && !l.gone && (undo === l.id ? <WordsForm path={path(f, '/undo')} name="words" more={{ key: newKey(), line: l.id }} label="Why was it wrong?" button="Take it back" onDone={() => setUndo(null)} /> : <Button quiet className={`${small} mt-1`} aria-label={`Written by mistake: ${l.words}`} onClick={() => setUndo(l.id)}>Written by mistake</Button>)}</li>)}</ul>}</Card>}
                </div>
            </div>
        </CentreShell>
    );
}
