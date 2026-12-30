import { newKey } from '@bwm/domain/bill';
import { batchLine, findThings, minuteWords, stopWords, usedCount, usedHead, useLook, useWays, type Looked, type ShelfThing, type StopKey, type TheatreUsed as File, type TimeKey, timeKeys, type UseRow, type UseWay } from '@bwm/domain/theatre-stock';
import { theatreSides } from '@bwm/domain/theatre';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Bone, Check, Clock, Minus, OctagonX, PackageOpen, PackageCheck, Plus, Truck } from 'lucide-react';
import { useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { loud, ScanField } from '@/kit/scan';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Pick { stock: string | null; item: string | null; name: string; batch: string; ends: string | null; serial: string; code: string | null; scanned: boolean; left: number; stop: StopKey | null }
const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const empty: Pick = { stock: null, item: null, name: '', batch: '', ends: null, serial: '', code: null, scanned: false, left: 0, stop: null };

function Write({ f, p, onDone }: { f: File; p: Pick; onDone: () => void }) {
    const form = useForm({ way: '' as UseWay | '', amount: 1, item: p.item ?? '', name: p.name, batch: p.batch, ends: p.ends ?? '', serial: p.serial, place: '', brought: '', over: '', key: newKey() });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const own = p.stock !== null;
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, stock: p.stock, item: x.item || null, ends: x.ends || null, code: p.code, scanned: p.scanned }) as never); form.post(`/centre/theatre/${f.id}/used`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); else loud(); } }); }}>
            {p.stop && <div role="alert" className="rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4"><p className="flex items-center gap-2 font-head text-2xl font-bold text-bad"><OctagonX size={30} aria-hidden />Stop. {stopWords[p.stop]}.</p><p className="mt-1">Take another one. Only if it was used all the same:</p><Field label="Why was it used?" htmlFor="u-over"><input id="u-over" maxLength={300} autoComplete="off" value={d.over} onChange={(ev) => set({ over: ev.target.value })} /></Field></div>}
            {own || p.item ? <p className="font-head text-xl font-bold break-words">{p.name}<span className="block text-base font-normal text-mute">{own ? `${batchLine(p)}, ${p.left} on the shelf` : 'On your list, not on the shelf'}</span></p> : <>
                <Field label="What is it?" unit="on your list" htmlFor="u-item"><select id="u-item" value={d.item} onChange={(ev) => set({ item: ev.target.value })}><option value="">Not on our list</option>{f.items.map((i) => <option key={i.id} value={i.id}>{i.name}</option>)}</select></Field>
                {d.item === '' && <Field label="Name" unit="as it stands on the label" htmlFor="u-name" error={e.name}><input id="u-name" maxLength={120} autoComplete="off" value={d.name} onChange={(ev) => set({ name: ev.target.value })} /></Field>}</>}
            {!own && <><div className="grid gap-3 sm:grid-cols-2"><Field label="Batch" htmlFor="u-batch" error={e.batch}><input id="u-batch" maxLength={40} autoComplete="off" value={d.batch} onChange={(ev) => set({ batch: ev.target.value })} /></Field><Field label="Ends on" unit="if it stands there" htmlFor="u-ends" error={e.ends}><input id="u-ends" type="date" value={d.ends} onChange={(ev) => set({ ends: ev.target.value })} /></Field></div>
                <Field label="Who brought it?" unit="name of the company" htmlFor="u-brought" error={e.brought}><input id="u-brought" maxLength={120} autoComplete="off" value={d.brought} onChange={(ev) => set({ brought: ev.target.value })} /></Field></>}
            <Chips label="What happened with it?" about="What happened" options={(Object.keys(useWays) as UseWay[]).map((w) => [w, useWays[w].title])} value={d.way} onPick={(way) => set({ way })} error={e.way} />
            <div role="group" aria-label="How many?" className="flex items-center gap-3"><b>How many?</b><Button quiet icon={Minus} aria-label="One less" disabled={d.amount <= 1} onClick={() => set({ amount: d.amount - 1 })} /><output aria-live="polite" className="num min-w-10 text-center font-head text-2xl font-bold">{d.amount}</output><Button quiet icon={Plus} aria-label="One more" onClick={() => set({ amount: d.amount + 1 })} />{wrong(e.amount)}</div>
            {d.way === 'stays' && <div className="grid gap-3 sm:grid-cols-2"><Field label="Serial number" unit="if it stands there" htmlFor="u-serial" error={e.serial}><input id="u-serial" maxLength={40} autoComplete="off" value={d.serial} onChange={(ev) => set({ serial: ev.target.value })} /></Field><Field label="Where in the body?" unit="the patient reads it" htmlFor="u-place" error={e.place}><input id="u-place" maxLength={120} autoComplete="off" value={d.place} onChange={(ev) => set({ place: ev.target.value })} /></Field></div>}
            {own && wrong(e.batch)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Add({ f }: { f: File }) {
    const [pick, setPick] = useState<Pick | null>(null);
    const [find, setFind] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const found = findThings(f.shelf, find).slice(0, 8);
    const fromShelf = (s: ShelfThing): Pick => ({ ...empty, stock: s.id, item: s.item, name: s.name, batch: s.batch, ends: s.ends, left: s.left, stop: s.state === 'good' ? null : s.state });
    const scan = async (code: string) => {
        setBusy(true); setError('');
        const a = await ask<{ thing: Looked }>('POST', '/centre/theatre/things/look', { code });
        setBusy(false);
        if (!a.ok) { setError(a.message.text); loud(); return; }
        const l = a.data.thing;
        if (l.state === 'unknown' && !l.code) { setError('This is not the number of a thing. Scan the label again, or find it by name.'); loud(); return; }
        if (l.state === 'pulled' || l.state === 'ended') loud();
        setPick({ stock: l.stock, item: l.item, name: l.name, batch: l.batch, ends: l.ends, serial: l.serial, code: l.code, scanned: true, left: l.left, stop: l.state === 'pulled' || l.state === 'ended' ? l.state : null });
    };
    const done = () => { setPick(null); setFind(''); };
    return (
        <Card area="support" title="Write down what is used" note="Scan it before it is opened">
            {pick ? <Write key={`${pick.stock}${pick.code}${pick.batch}`} f={f} p={pick} onDone={done} /> : <>
                <ScanField id="u-scan" label="Scan the label" error={error} busy={busy} onCode={(c) => void scan(c)} />
                <div className="mt-4"><Field label="Or find it on the shelf" unit="name or batch" htmlFor="u-find"><input id="u-find" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>
                {find.trim() !== '' && (found.length ? <ul className="mt-3 grid gap-2" aria-label="Found on the shelf">{found.map((s) => <li key={s.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><p className="min-w-44 flex-1 break-words"><b className="font-head text-lg">{s.name}</b><span className="block text-mute">{s.place}, batch {s.batch || 'none'}, {s.left} left</span></p>{s.state !== 'good' && <Pill area="store">{stopWords[s.state]}</Pill>}<Button quiet className={small} aria-label={`Take: ${s.name}, batch ${s.batch}`} onClick={() => { if (s.state !== 'good') loud(); setPick(fromShelf(s)); }}>Take</Button></li>)}</ul> : <p className="mt-3">Nothing on the shelf with these words.</p>)}
                <Button quiet icon={Truck} className="mt-4 max-sm:w-full" onClick={() => setPick(empty)}>Somebody brought it for this operation</Button></>}
        </Card>
    );
}

function Times({ f }: { f: File }) {
    const [other, setOther] = useState<TimeKey | null>(null);
    const form = useForm({ day: f.day, time: '' });
    const now = f.times.find((t) => !t.at)?.key;
    const save = (moment: TimeKey, at: string | null) => router.post(`/centre/theatre/${f.id}/time`, { moment, at, key: newKey() }, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOther(null); } });
    return (
        <Card area="day" title="Times" note="One tap when it happens"><ol className="grid gap-2">{f.times.map((t) => <li key={t.key} className="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line pb-2 last:border-0"><span className="min-w-40 flex-1">{timeKeys[t.key]}</span>{t.at && <b className="num font-head text-xl">{t.at.slice(0, 10) === f.day ? t.at.slice(11) : clock(t.at)}</b>}
            {f.may && other !== t.key && <span className="flex gap-2">{!t.at && <Button quiet={now !== t.key} icon={Check} className={small} aria-label={`Now: ${timeKeys[t.key]}`} onClick={() => save(t.key, null)}>Now</Button>}<Button quiet className={small} aria-label={`Another time: ${timeKeys[t.key]}`} onClick={() => { form.setData({ day: f.day, time: t.at?.slice(11) ?? '' }); setOther(t.key); }}>{t.at ? 'Change' : 'Earlier'}</Button></span>}
            {other === t.key && <form noValidate className="grid w-full gap-3 rounded-2xl bg-k-tint p-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); if (form.data.day && form.data.time) save(t.key, `${form.data.day} ${form.data.time}`); }}><Field label="Day" htmlFor="tt-day"><input id="tt-day" type="date" value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field><Field label="Time" htmlFor="tt-time"><input id="tt-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} /></Field><div className="flex flex-wrap gap-2 sm:col-span-2"><Button quiet onClick={() => setOther(null)}>Back</Button><Button type="submit">Save the time</Button></div></form>}</li>)}</ol>
            {f.cut !== null && <p className="mt-3">From the first cut until closed: <b>{minuteWords(f.cut)}</b></p>}</Card>
    );
}

export function UseLine({ u }: { u: UseRow }) {
    const s = useLook(u);
    return <div className={`min-w-0 flex-1 basis-60 break-words ${u.undone ? 'opacity-60' : ''}`}><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{u.name}</b><Pill area={s.area}>{s.words}</Pill></p><p>{usedCount(u)}, {batchLine(u)}{u.place && `, ${u.place}`}</p>{u.brought && <p>Brought by {u.brought}</p>}{u.stop && <p className="font-semibold text-bad">{stopWords[u.stop]}. Used all the same: {u.over}</p>}{u.out && <p>Taken out on {clock(u.out.at)}, {u.out.by}: {u.out.words}</p>}{u.undone && <p>{u.undone.by}: {u.undone.words}</p>}<p className="text-mute">{u.by}, {clock(u.at)}{u.scanned ? ', scanned' : ', typed'}</p></div>;
}

/** What one operation used, its times, and what the hospital charges for it. */
export default function TheatreUsed({ file: f, ...frame }: CentreFrame & { file: File }) {
    const [undo, setUndo] = useState<string | null>(null);
    const head = usedHead(f);
    const on = f.uses.filter((u) => !u.undone);
    const sum = (w: UseWay) => String(on.filter((u) => u.way === w).reduce((n, u) => n + u.amount, 0));
    const c = f.costs;
    return (
        <CentreShell at="theatre" title="What was used" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/theatre/${f.id}`)}>The operation</Button></div>
            <section data-area={head.state === 'bad' ? 'store' : 'centres'} className="hero rounded-3xl p-5 lg:p-7"><p className="break-words">{f.name}{f.number !== null && `, file ${f.number}`}. {f.what}, <b>{theatreSides[f.side]}</b></p><h2 className="mt-1 text-3xl">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p></section>
            <Tiles tiles={[{ area: 'support', icon: Bone, value: sum('stays'), label: 'Stays in the body' }, { area: 'centres', icon: PackageCheck, value: sum('used'), label: 'Used up' }, { area: 'day', icon: PackageOpen, value: sum('opened'), label: 'Opened, not used' }, { area: 'money', icon: Clock, value: f.room === null ? '–' : minuteWords(f.room), label: 'In the room' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">{f.may && <Add f={f} />}
                    <Card area="centres" title="Written down">{f.uses.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-3">{f.uses.map((u) => <li key={u.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-start gap-3"><UseLine u={u} />{f.may && !u.undone && undo !== u.id && <Button quiet className={small} aria-label={`Take back: ${u.name}, ${batchLine(u)}`} onClick={() => setUndo(u.id)}>Take back</Button>}</div>{undo === u.id && <WordsForm path={`/centre/theatre/${f.id}/used/${u.id}/undo`} name="words" label="What was wrong?" button="Take it back" onDone={() => setUndo(null)} />}</li>)}</ul>}</Card></div>
                <div className="grid min-w-0 gap-4">{f.carries.length > 0 && <Card area="support" title="Carried from before" note="From operations that were written down here"><ul className="grid gap-3">{f.carries.map((u) => <li key={u.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-start gap-3"><UseLine u={u} />{f.may && undo !== `out-${u.id}` && <Button quiet className={small} aria-label={`Taken out now: ${u.name}, ${batchLine(u)}`} onClick={() => setUndo(`out-${u.id}`)}>Taken out now</Button>}</div>{undo === `out-${u.id}` && <WordsForm path={`/centre/theatre/${f.id}/out/${u.id}`} name="words" label="Why did it come out, and where did it go?" button="It is out" onDone={() => setUndo(null)} />}</li>)}</ul></Card>}<Times f={f} />
                    {c && <Card area="money" title="What it costs" note={c.list ? `With the prices of: ${c.list}` : 'No price list counts for this stay'}>{c.lines.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{c.lines.map((l) => <li key={l.name} className="flex items-baseline justify-between gap-3 border-b border-line pb-2"><span className="min-w-0 break-words">{l.name}<span className="block text-mute">{l.count} {l.unit}</span></span><b className={l.cents === null ? 'text-bad' : 'num'}>{l.free ? 'Free' : l.cents === null ? 'No price' : money(l.cents)}</b></li>)}</ul>}
                        <p className="mt-3 flex items-baseline justify-between font-head text-2xl font-bold"><span>Until now</span><span className="num">{money(c.cents)}</span></p>{c.without > 0 && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3">{c.without} {c.without === 1 ? 'line has' : 'lines have'} no price. {frame.can.cupboards !== undefined && 'The office writes it under the prices of the cupboards.'}</p>}<p className="mt-3 text-mute">Nothing is billed by itself. It is offered when somebody counts the costs of the stay. Opened and not used is not in it.</p></Card>}</div>
            </div>
        </CentreShell>
    );
}
