import { fromReady, inOrder, isLocked, moved, oneTap, ownStep, parts, ready, readySteps, templates, wayRules, whatIsWrong, whoList, whoTitle, type Part, type PhotoOf, type WayStep, type Who } from '@bwm/domain/way';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, History, Lock, Pencil, Play, Plus, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { StepNeeds } from '@/kit/ways';

interface Way { id: string; name: string; state: 'draft' | 'asked' | null; answer: string | null; live: boolean; services: string[]; steps: WayStep[]; number: number; by: string | null; versions: { id: string; number: number; live: boolean; steps: number; by: string; from: string | null; until: string | null }[] }
interface Props extends CentreFrame { way: Way | null; services: { id: string; name: string }[]; owner: boolean }

/** One line with a switch. The whole line can be tapped. */
function Turn({ on, onTurn, title, note }: { on: boolean; onTurn: (on: boolean) => void; title: string; note: string }) {
    return <label className="flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-line bg-white p-3"><input type="checkbox" checked={on} onChange={(e) => onTurn(e.target.checked)} className="!size-6 !min-h-0 shrink-0 accent-(--k)" /><span className="min-w-0"><b className="block">{title}</b><span className="block text-mute">{note}</span></span></label>;
}

function Edit({ s, onChange, onClose }: { s: WayStep; onChange: (s: WayStep) => void; onClose: () => void }) {
    const id = useId();
    const own = s.key === null;
    const proof = ready(s.key)?.proof;
    const set = (change: Partial<WayStep>) => onChange({ ...s, ...change });
    return (
        <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5">
            {own && <><Field label="Name of the step" htmlFor={`${id}t`}><input id={`${id}t`} autoComplete="off" maxLength={60} value={s.title} onChange={(e) => set({ title: e.target.value })} /></Field><Field label="Hint" unit="if you like" htmlFor={`${id}n`}><input id={`${id}n`} autoComplete="off" maxLength={200} value={s.note} onChange={(e) => set({ note: e.target.value })} /></Field></>}
            <div className="grid gap-3 sm:grid-cols-2">
                {own && <Field label="Who does it?" htmlFor={`${id}w`}><select id={`${id}w`} value={s.who} onChange={(e) => set({ who: e.target.value as Who })}>{whoList.map((w) => <option key={w.key} value={w.key}>{w.title}</option>)}</select></Field>}
                <Field label="Shown as late after" unit="minutes" htmlFor={`${id}m`}><input id={`${id}m`} inputMode="numeric" autoComplete="off" placeholder="No limit" value={s.minutes ?? ''} onChange={(e) => { const n = e.target.value.replace(/\D/g, '').slice(0, 3); set({ minutes: n === '' ? null : Number(n) }); }} /></Field>
                {!proof && <Field label="Photo" htmlFor={`${id}p`}><select id={`${id}p`} value={s.photo} onChange={(e) => set({ photo: e.target.value as PhotoOf })}><option value="none">No photo</option><option value="thing">Of a paper or a thing</option><option value="person">Of the person, or a witness</option></select></Field>}
            </div>
            <div className="grid gap-2.5 sm:grid-cols-2">
                {!isLocked(s.key) && <Turn on={s.must} onTurn={(must) => set({ must })} title="It has to be done" note="The visit goes on only after it" />}
                {!proof && ready(s.key)?.sign !== 'patient' && <Turn on={s.sign} onTurn={(sign) => set({ sign })} title="With a signature" note="With a finger on the screen" />}
                {!proof && <Turn on={s.place} onTurn={(place) => set({ place })} title="Ask for the place" note="For home visits. Nobody is followed" />}
            </div>
            {proof && <p>This step is done by itself. There is nothing to sign.</p>}
            <Button quiet icon={Check} className="justify-self-start" onClick={onClose}>Close</Button>
        </div>
    );
}

function Add({ part, steps, onAdd, onBack }: { part: Part; steps: WayStep[]; onAdd: (s: WayStep, edit: boolean) => void; onBack: () => void }) {
    const left = readySteps.filter((r) => r.parts.includes(part) && !steps.some((s) => s.id === r.key));
    return (
        <div className="mt-3 rounded-2xl bg-k-tint p-3.5">
            <p className="mb-2.5 font-head text-lg font-bold">Which step?</p>
            <div className="grid gap-2.5 sm:grid-cols-2">
                <Choice on={false} onPick={() => onAdd(ownStep(`own-${crypto.randomUUID().slice(0, 8)}`, part), true)} title="Your own step" note="You give it a name" />
                {left.map((r) => <Choice key={r.key} on={false} onPick={() => onAdd(fromReady(r.key, part), false)} title={r.title} note={r.note} />)}
            </div>
            <Button quiet className="mt-3" onClick={onBack}>Back</Button>
        </div>
    );
}

/** Walk through it with an invented patient. Nothing is saved. */
function Try({ steps, onClose }: { steps: WayStep[]; onClose: () => void }) {
    const [at, setAt] = useState(0);
    const [out, setOut] = useState(0);
    const s = steps[at];
    const pass = (skipped: boolean) => { setAt(at + 1); if (skipped) setOut(out + 1); };
    return (
        <Card area="day" title="Try it with Thandi, an invented patient" note="Nothing is saved." className="mt-4">
            {s ? (
                <div aria-live="polite">
                    <p className="text-mute">Step {at + 1} of {steps.length}. {parts.find((p) => p.key === s.part)?.title}</p>
                    <h3 className="mt-1 text-2xl break-words">{s.title}</h3><p className="mt-1 break-words">{s.note}</p>
                    <p className="my-2.5 font-semibold">{whoTitle(s.who)}</p><StepNeeds s={s} />
                    <p className="mt-2.5 text-mute">{ready(s.key)?.proof ? 'In a real visit this is done by itself.' : oneTap({ ...s, answers: ready(s.key)?.answers ?? {} }) ? 'One tap.' : [ready(s.key)?.answers && 'one answer', s.sign && 'a signature', s.photo !== 'none' && 'a photo', s.place && 'the place, if the phone knows it'].filter(Boolean).join(', ').replace(/^./, (c) => c.toUpperCase()) + '.'}</p>
                    <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet onClick={onClose}>Stop</Button><Button quiet onClick={() => pass(true)}>Leave it out</Button><Button icon={Check} className="flex-1 sm:flex-none" onClick={() => pass(false)}>Done, next</Button></div>
                </div>
            ) : <div><h3 className="text-2xl">Thandi goes home</h3><p className="mt-1">{steps.length} steps, {steps.filter((x) => !ready(x.key)?.proof).length} of them need a tap{out > 0 ? `. ${out} left out, each asks for a reason` : ''}.</p><p className="mt-1">{steps.length > 12 ? 'That is a lot. Ask your team if each step helps.' : 'Try it with your team before it counts.'}</p><div className="mt-4 flex flex-wrap gap-2.5"><Button quiet onClick={() => { setAt(0); setOut(0); }}>Once more</Button><Button onClick={onClose}>Close</Button></div></div>}
        </Card>
    );
}

export default function StepsBuild({ way, services, owner, ...frame }: Props) {
    const [steps, setSteps] = useState<WayStep[]>(way?.steps ?? []);
    const [name, setName] = useState(way?.name ?? '');
    const [chosen, setChosen] = useState<string[]>(way?.services ?? []);
    const [some, setSome] = useState((way?.services.length ?? 0) > 0);
    const [edit, setEdit] = useState('');
    const [adding, setAdding] = useState<Part | ''>('');
    const [trying, setTrying] = useState(false);
    const [asking, setAsking] = useState<'' | 'start' | 'stop' | 'refuse'>('');
    const [why, setWhy] = useState('');
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [changed, setChanged] = useState(false);
    const list = inOrder(steps);
    const wrong = whatIsWrong(list) ?? (name.trim() === '' ? 'Give this way a name.' : some && chosen.length === 0 ? 'Choose for which visits.' : null);
    const change = (next: WayStep[]) => { setSteps(next); setChanged(true); setSaid(''); };
    const move = (s: WayStep, by: -1 | 1) => { const next = moved(list, s.id, by); if (typeof next === 'string') setSaid(next); else { change(next); setSaid(`${s.title} stands at ${next.findIndex((x) => x.id === s.id) + 1} now.`); } };
    useEffect(() => { if (!changed) return; const stop = (e: BeforeUnloadEvent) => e.preventDefault(); window.addEventListener('beforeunload', stop); return () => window.removeEventListener('beforeunload', stop); }, [changed]);
    const send = (then: 'ask' | 'start' | null) => {
        const options = { onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e: Record<string, string>) => setErrors(e), onSuccess: (p: { props: Record<string, unknown> }) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') setChanged(false); setAsking(''); window.scrollTo(0, 0); }, preserveState: true };
        const data = { name, services: some ? chosen : [], steps: list as unknown as Record<string, string>[], then };
        if (way) router.put(`/centre/steps/${way.id}`, data, options); else router.post('/centre/steps', data, options);
    };
    const act = (path: string, data: Record<string, string> = {}) => router.post(`/centre/steps/${way!.id}/${path}`, data, { preserveState: 'errors', onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e) => setErrors(e) });
    if (list.length === 0) {
        return (
            <CentreShell at="steps" title="Build a way" frame={frame}>
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">What do you want to begin with?</h2><p className="mt-1 text-lg">You can change all of it afterwards, except the steps for safety.</p></section>
                <div className="mt-4 grid gap-4 sm:grid-cols-2">{templates.map((t) => (
                    <Card key={t.key} title={t.title} note={t.note}><ol className="mb-3.5 grid gap-1">{t.steps.map((s) => <li key={s.id} className="flex items-center gap-2">{isLocked(s.key) ? <Lock size={16} className="shrink-0 text-mute" aria-label="Locked" /> : <span className="grid size-4 shrink-0 place-items-center" aria-hidden><span className="size-2 rounded-full bg-k" /></span>}{s.title}</li>)}</ol><Button quiet aria-label={`Begin with ${t.title}`} onClick={() => { change(t.steps); setName(t.key === 'short' ? '' : t.title); window.scrollTo(0, 0); }}>Begin with this</Button></Card>
                ))}</div>
                <div className="mt-4"><Button quiet onClick={() => router.visit('/centre/steps')}>Back</Button></div>
            </CentreShell>
        );
    }
    const asked = way?.state === 'asked' && !changed;
    const same = way !== null && way.state === null && !changed;
    return (
        <CentreShell at="steps" title={way ? 'Change a way' : 'Build a way'} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{name || 'A new way'}</h2><p className="mt-1 text-lg">{list.length} steps, {list.filter((s) => isLocked(s.key)).length} locked for safety.</p><p className="mt-2 flex flex-wrap gap-1.5">{way?.live && <Pill area="money">In use</Pill>}{changed ? <Pill area="day">Not saved yet</Pill> : way?.state && <Pill area="day">{way.state === 'asked' ? 'Owner is asked' : 'Draft'}</Pill>}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto"><Button quiet icon={Play} disabled={wrong !== null} onClick={() => { setTrying(true); window.scrollTo(0, 0); }}>Try it</Button>
                    {!same && (owner ? <Button className="min-h-12" disabled={busy || wrong !== null} onClick={() => { setAsking('start'); window.scrollTo(0, 0); }}>Use it from now on</Button> : !asked && <Button disabled={busy || wrong !== null} onClick={() => send('ask')}>Ask the owner</Button>)}</div>
            </section>
            {way?.answer && !changed && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><b>The owner said not yet:</b> {way.answer}</p>}
            {asking === 'start' && <Card area="money" title="Use it from now on?" className="mt-4"><ul className="grid gap-1.5"><li>It counts for who arrives from now.</li><li>Who is here already goes on as before.</li><li>You can go back to the version before at any time.</li></ul><div className="mt-4 flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsking('')}>Not yet</Button><Button className="flex-1 sm:flex-none" disabled={busy} onClick={() => (asked ? act('start') : send('start'))}>Yes, from now on</Button></div></Card>}
            {asked && owner && asking === '' && <Card area="day" title={`${way.by ?? 'Your manager'} asks you to use this`} note="Look at the steps below, or try it first." className="mt-4"><Button quiet onClick={() => setAsking('refuse')}>Not yet</Button></Card>}
            {asking === 'refuse' && <Card title="Not yet" className="mt-4"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); act('not-yet', { why }); }}><Field label="What has to change?" htmlFor="why" error={errors.why}><input id="why" autoComplete="off" maxLength={300} value={why} onChange={(e) => setWhy(e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsking('')}>Back</Button><Button type="submit" disabled={busy}>Send it back</Button></div></form></Card>}
            {trying && <Try steps={list} onClose={() => setTrying(false)} />}
            <p role="status" className={wrong || said ? 'sticky top-2 z-10 mt-4 rounded-2xl bg-[#fff1cf] p-3.5 font-semibold' : 'sr-only'}>{said || wrong}</p>
            <Card title="For which visits?" className="mt-4">
                <div className="grid gap-4 sm:max-w-xl"><Field label="Name" htmlFor="name" error={errors.name}><input id="name" autoComplete="off" maxLength={80} placeholder="For example: Doctor visit" value={name} onChange={(e) => { setName(e.target.value); setChanged(true); }} /></Field></div>
                <div className="mt-3 grid gap-2.5 sm:grid-cols-2"><Choice on={!some} onPick={() => { setSome(false); setChanged(true); }} title="All visits" note="That have no way of their own" /><Choice on={some} onPick={() => { setSome(true); setChanged(true); }} title="Only some services" note="You choose them" /></div>
                {some && <fieldset className="mt-3"><legend className="sr-only">Services</legend><div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">{services.map((s) => <Choice key={s.id} on={chosen.includes(s.id)} onPick={() => { setChosen(chosen.includes(s.id) ? chosen.filter((x) => x !== s.id) : [...chosen, s.id]); setChanged(true); }} title={s.name} />)}</div></fieldset>}
            </Card>
            {parts.map((p) => (
                <Card key={p.key} area={p.area} title={p.title} note={p.note} className="mt-4">
                    <ol className="grid gap-2.5">{list.filter((s) => s.part === p.key).map((s) => {
                        const at = list.indexOf(s);
                        const locked = isLocked(s.key);
                        const title = s.title || 'New step';
                        return (
                            <li key={s.id} aria-label={title} className="rounded-2xl border-[1.5px] border-line bg-white p-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="num grid size-10 shrink-0 place-items-center rounded-full bg-k-tint text-k-ink">{at + 1}</span>
                                    <span className="min-w-44 flex-1"><b className="font-head text-lg break-words">{title}</b><span className="mb-1.5 block break-words text-mute">{whoTitle(s.who)}</span><StepNeeds s={s} /></span>
                                    <span className="flex gap-1.5 max-sm:w-full max-sm:*:flex-1">
                                        <Button quiet icon={ArrowUp} className="!px-3" disabled={at === 0} aria-label={`Move up: ${title}`} onClick={() => move(s, -1)}>{null}</Button>
                                        <Button quiet icon={ArrowDown} className="!px-3" disabled={at === list.length - 1} aria-label={`Move down: ${title}`} onClick={() => move(s, 1)}>{null}</Button>
                                        <Button quiet icon={Pencil} className="!px-3" aria-expanded={edit === s.id} aria-label={`Rules: ${title}`} onClick={() => setEdit(edit === s.id ? '' : s.id)}>{null}</Button>
                                        {!locked && <Button quiet icon={Trash2} className="!px-3" aria-label={`Take out: ${title}`} onClick={() => { change(list.filter((x) => x.id !== s.id)); setSaid(`${title} is out. Nothing is saved yet.`); }}>{null}</Button>}
                                    </span>
                                </div>
                                {locked && edit === s.id && <p className="mt-3 flex items-start gap-2"><Lock size={18} className="mt-1 shrink-0" aria-hidden /><span><b>It has to stay.</b> {ready(s.key)?.why}</span></p>}
                                {edit === s.id && <Edit s={s} onChange={(n) => change(list.map((x) => (x.id === s.id ? n : x)))} onClose={() => setEdit('')} />}
                            </li>
                        );
                    })}</ol>
                    {adding === p.key ? <Add part={p.key} steps={list} onBack={() => setAdding('')} onAdd={(s, own) => { change(inOrder([...list, s])); setAdding(''); if (own) setEdit(s.id); }} /> : list.length < wayRules.mostSteps && <Button quiet icon={Plus} className="mt-3 max-sm:w-full" aria-label={`Add a step: ${p.title}`} onClick={() => setAdding(p.key)}>Add a step</Button>}
                </Card>
            ))}
            <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit('/centre/steps')}>Back</Button><Button quiet disabled={busy || !changed || wrong !== null} onClick={() => send(null)}>Save as a draft</Button></div>
            {way && way.versions.length > 0 && <Card title="Versions" note="Nothing is ever deleted." className="mt-4">
                <ul className="grid gap-2.5">{way.versions.map((v) => <li key={v.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><History size={22} className="shrink-0 text-mute" aria-hidden /><span className="min-w-40 flex-1"><b>Version {v.number}</b><span className="block text-mute">{v.steps} steps. {v.from && `From ${day(v.from)}`}{v.until && ` to ${day(v.until)}`}{v.by && `, ${v.by}`}</span></span>{v.live ? <Pill area="money">In use</Pill> : <Button quiet icon={Undo2} className="!min-h-11" disabled={busy || changed || way.state !== null} aria-label={`Take version ${v.number} again`} onClick={() => act(`versions/${v.id}`)}>Take it again</Button>}</li>)}</ul>
                {way.live && (asking === 'stop' ? <div className="mt-3 rounded-2xl bg-k-tint p-3.5"><p><b>Stop using it?</b> New visits go without these steps. Nothing is deleted.</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsking('')}>Keep it</Button><Button disabled={busy} onClick={() => act('stop')}>Yes, stop it</Button></div></div> : owner && <Button quiet className="mt-3" onClick={() => setAsking('stop')}>Stop using it</Button>)}
            </Card>}
        </CentreShell>
    );
}
