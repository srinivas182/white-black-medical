import { everyWords, fineArea, percent, type CheckListFull, type Colleague, type RoundLine } from '@bwm/domain/quality';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, ClipboardList, Minus, Pencil, Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ClearTick, Marks, PhotoPick } from '@/kit/checks';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { TaskForm } from '@/kit/quality';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Tick = 'yes' | 'no' | 'none';
const ticks: [Tick, string, typeof Check, string][] = [['yes', 'Yes', Check, 'bg-good text-white border-good'], ['no', 'No', X, 'bg-bad text-white border-bad'], ['none', 'Not here', Ban, 'bg-ink text-white border-ink']];

function Count({ label, value, onChange }: { label: string; value: number; onChange: (n: number) => void }) {
    return (
        <span className="flex items-center gap-1.5"><button type="button" aria-label={`${label}, one less`} disabled={value === 0} onClick={() => onChange(value - 1)} className="grid size-12 place-items-center rounded-2xl border-[1.5px] border-line bg-white disabled:opacity-40"><Minus size={20} aria-hidden /></button>
            <output aria-label={label} className="num min-w-10 text-center text-2xl">{value}</output>
            <button type="button" aria-label={`${label}, one more`} onClick={() => onChange(value + 1)} className="grid size-12 place-items-center rounded-2xl border-2 border-k bg-white text-k"><Plus size={20} aria-hidden /></button></span>
    );
}

export default function QualityRound({ page, lead, colleagues: team, ...frame }: CentreFrame & { page: { list: CheckListFull; places: string[]; rounds: RoundLine[]; photos: boolean }; lead: boolean; colleagues: Colleague[] }) {
    const l = page.list;
    const empty = { key: crypto.randomUUID(), place: '', words: '', ticks: {} as Record<string, Tick>, notes: {} as Record<string, string>, photos: {} as Record<string, File>, clear: false, counts: Object.fromEntries(l.kind === 'hands' ? l.lines.map((x) => [x.key, { seen: 0, good: 0 }]) : []) as Record<string, { seen: number; good: number }> };
    const form = useForm(empty);
    const [turn, setTurn] = useState(0);
    // A walk takes twenty minutes and a phone rings: place and answers stay on this device until they are saved. No words, no photos.
    const box = `walk-${l.id}`;
    const { place, ticks: said_ } = form.data;
    useEffect(() => { if (l.kind !== 'ticks') return; try { const kept = JSON.parse(localStorage.getItem(box) ?? 'null') as { place?: string; ticks?: Record<string, Tick> } | null; if (kept?.ticks) form.setData((d) => ({ ...d, place: String(kept.place ?? ''), ticks: Object.fromEntries(Object.entries(kept.ticks!).filter(([k]) => l.lines.some((x) => x.key === k))) })); } catch { /* Then the walk begins empty. */ } }, [box]); // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => { try { if (Object.keys(said_).length) localStorage.setItem(box, JSON.stringify({ place, ticks: said_ })); } catch { /* A full or closed store must not stop the walk. */ } }, [box, place, said_]);
    const [task, setTask] = useState('');
    const e = form.errors as Record<string, string | undefined>;
    const sums = Object.values(form.data.counts).reduce((a, c) => ({ seen: a.seen + c.seen, good: a.good + c.good }), { seen: 0, good: 0 });
    const said = Object.keys(form.data.ticks).length;
    const photos = Object.keys(form.data.photos).filter((k) => form.data.ticks[k] === 'no');
    const count = (key: string, c: { seen: number; good: number }) => { form.setData('counts', { ...form.data.counts, [key]: c }); form.clearErrors(); };
    return (
        <CentreShell at="quality" title={l.name} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Quality</Button>{lead && <Button quiet icon={Pencil} onClick={() => router.visit(`/centre/quality/lists/${l.id}/change`)}>Change the list</Button>}</div>
            <div className="grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                {l.active ? <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((d) => ({ ...d, photos: Object.fromEntries(photos.map((k) => [k, d.photos[k]!])) })); form.post(`/centre/quality/lists/${l.id}/rounds`, { onSuccess: (p) => { if (taken(p)) { try { localStorage.removeItem(box); } catch { /* Nothing was kept. */ } setTurn(turn + 1); form.setData({ ...empty, key: crypto.randomUUID() }); window.scrollTo(0, 0); } } }); }}>
                    <Card title="Where are you?" note={everyWords[l.every]}>
                        <Field label="Room or place" htmlFor="r-place" error={e.place}><input id="r-place" list="places" autoComplete="off" maxLength={60} placeholder="For example: Room 2" value={form.data.place} onChange={(ev) => { form.setData('place', ev.target.value); form.clearErrors('place'); }} /></Field><datalist id="places">{page.places.map((p) => <option key={p} value={p} />)}</datalist>
                    </Card>
                    {l.kind === 'hands' ? <Card title="Watch for ten minutes" note={`${sums.good} of ${sums.seen} clean${sums.seen ? `, ${percent(sums.good, sums.seen)}%` : ''}. Say that you are watching. Never write down who`}>
                        <ul className="grid gap-3">{l.lines.map((x) => { const c = form.data.counts[x.key] ?? { seen: 0, good: 0 }; return (
                            <li key={x.key} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="block">{x.text}</b><div className="mt-2 flex flex-wrap gap-x-6 gap-y-2"><span><span className="block text-mute">Moments</span><Count label={`${x.text}: moments`} value={c.seen} onChange={(n) => count(x.key, { seen: n, good: Math.min(c.good, n) })} /></span><span><span className="block text-mute">Hands were cleaned</span><Count label={`${x.text}: cleaned`} value={c.good} onChange={(n) => count(x.key, { seen: Math.max(c.seen, n), good: n })} /></span></div>{e[`counts.${x.key}`] && <p role="alert" className="mt-1.5 font-semibold text-bad">{e[`counts.${x.key}`]}</p>}</li>
                        ); })}</ul>
                    </Card> : <Card title="Look at each one" note={`${said} of ${l.lines.length} answered`}>
                        <ul className="grid gap-3">{l.lines.map((x) => (
                            <li key={x.key} className="border-b border-line pb-3 last:border-0"><div role="group" aria-label={x.text} className="flex flex-wrap items-center gap-2.5"><b className="min-w-52 flex-1 break-words">{x.text}</b><span className="flex gap-2">{ticks.map(([k, t, Icon, on]) => <button key={k} type="button" aria-pressed={form.data.ticks[x.key] === k} onClick={() => { form.setData('ticks', { ...form.data.ticks, [x.key]: k }); form.clearErrors(); }} className={`flex min-h-12 items-center gap-1.5 rounded-2xl border-2 px-3.5 font-semibold ${form.data.ticks[x.key] === k ? on : 'border-line bg-white'}`}><Icon size={18} aria-hidden />{t}</button>)}</span></div>{e[`ticks.${x.key}`] && <p role="alert" className="mt-1.5 font-semibold text-bad">{e[`ticks.${x.key}`]}</p>}
                                {page.photos && form.data.ticks[x.key] === 'no' && <div className="mt-2.5 flex flex-wrap items-start gap-2.5 rounded-2xl bg-k-tint p-3.5"><input aria-label={`What is wrong: ${x.text}`} placeholder="What is wrong? No names" autoComplete="off" maxLength={200} className="min-w-52 flex-1" value={form.data.notes[x.key] ?? ''} onChange={(ev) => form.setData('notes', { ...form.data.notes, [x.key]: ev.target.value })} /><PhotoPick key={turn} id={`w-${x.key}`} about={x.text} error={e[`photos.${x.key}`]} onPick={(f) => { const next = { ...form.data.photos }; if (f) next[x.key] = f; else delete next[x.key]; form.setData('photos', next); form.clearErrors(); }} /></div>}</li>
                        ))}</ul>
                    </Card>}
                    <Card title="Anything to add?" note="No names"><label htmlFor="r-words" className="sr-only">Anything to add?</label><textarea id="r-words" rows={2} maxLength={1000} value={form.data.words} onChange={(ev) => form.setData('words', ev.target.value)} />{photos.length > 0 && <div className="mt-3"><ClearTick on={form.data.clear} error={e.clear} onPick={(on) => { form.setData('clear', on); form.clearErrors('clear'); }} /></div>}{e.photos && <p role="alert" className="mt-1.5 font-semibold text-bad">{e.photos}</p>}<Button type="submit" icon={Check} className="mt-3 min-h-14 max-sm:w-full" disabled={form.processing}>Save the walk</Button></Card>
                </form> : <Card title="Not used any more"><p>What was done before stands here.</p></Card>}
                <Card title="Walks before" note="They cannot be changed">
                    {page.rounds.length ? <ul className="grid gap-3">{page.rounds.map((r) => { const p = percent(r.good, r.seen); return (
                        <li key={r.id} data-testid="round" className="rounded-2xl border-[1.5px] border-line p-3.5">
                            <div className="flex flex-wrap items-center gap-2"><b className="min-w-32 flex-1 font-head text-lg break-words">{r.place}</b><Pill area={fineArea(p)}>{p}%, {r.good} of {r.seen}</Pill></div><p className="text-mute">{day(r.at)}, {r.by}</p>
                            {r.missing.length > 0 && !page.photos && <ul className="mt-1.5 grid list-inside list-disc gap-0.5">{r.missing.map((m) => <li key={m} className="break-words">{m}</li>)}</ul>}
                            {page.photos && r.no.length > 0 && <ul className="mt-1.5 grid gap-2">{r.no.map((x) => <li key={x.key} className="border-t border-line pt-2 break-words"><b>{x.text}</b><Marks marks={r.marks.filter((m) => m.line === x.key)} about={x.text} lead={lead} />
                                <div>{lead && (task === `${r.id}-${x.key}` ? <TaskForm photo team={team} about={{ about: 'round', of: r.id, line: x.key }} start={`${r.place}: ${x.text}`.slice(0, 300)} onDone={() => setTask('')} /> : <Button quiet icon={ClipboardList} className={`${small} mt-2`} aria-label={`Give a task for ${r.place}, ${x.text}, ${day(r.at)}`} onClick={() => setTask(`${r.id}-${x.key}`)}>Give a task</Button>)}</div></li>)}</ul>}
                            {r.words && <p className="mt-1.5 break-words">{r.words}</p>}
                            {lead && !(page.photos && r.no.length) && r.missing.length > 0 && (task === r.id ? <TaskForm team={team} about={{ about: 'round', of: r.id }} start={`${r.place}: ${r.missing[0]!.split(': ')[0]}`} onDone={() => setTask('')} /> : <Button quiet icon={ClipboardList} className={`${small} mt-2.5`} aria-label={`Give a task for ${r.place}, ${day(r.at)}`} onClick={() => setTask(r.id)}>Give a task</Button>)}
                        </li>); })}</ul> : <p>None yet.</p>}
                </Card>
            </div>
        </CentreShell>
    );
}
