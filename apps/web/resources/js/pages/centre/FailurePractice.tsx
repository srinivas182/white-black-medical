import { newKey } from '@bwm/domain/bill';
import { failKinds, pace, stepLook, type FailPoint, type PracticeStep, type PracticeView } from '@bwm/domain/failures';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleSlash, Flag, OctagonX, PhoneCall, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { BigClock, CallForm, CallState, useSeconds } from '@/kit/failures';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { TaskForm } from '@/kit/quality';
import { small, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

type Can = { lead: boolean; give: boolean };

function Missing({ path, step, onDone }: { path: string; step: string; onDone: () => void }) {
    const form = useForm({ step, state: 'missing', words: '', key: newKey() });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: onDone }); }}>
            <Field label="What did not work?" unit="what, not who" htmlFor="miss-words" error={form.errors.words}><input id="miss-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Step({ p, s, n, minutes }: { p: PracticeView; s: PracticeStep; n: number; minutes: number }) {
    const [miss, setMiss] = useState(false);
    const [busy, setBusy] = useState(false);
    const path = `/centre/failures/practices/${p.id}/steps`;
    const say = (state: 'done' | 'open') => router.post(path, { step: s.key, state, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const t = pace(s, minutes, p.on);
    const look = stepLook[s.state];
    return (
        <li data-testid="fail-step" className={`grid gap-3 rounded-2xl border-2 p-3.5 ${t.late && s.state === 'open' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start gap-3">
                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-k-tint font-head text-lg font-bold" aria-hidden>{n}</span>
                <div className="min-w-0 flex-1 basis-44"><b className="font-head text-lg break-words">{s.words}</b><p className="break-words">{s.who}</p><p className={t.late ? 'font-semibold text-bad' : 'text-mute'}>{t.words}{s.by && `. ${s.by}`}</p>{s.said && <p className="break-words">{s.said}</p>}</div>
                {(s.state !== 'open' || !p.on) && <Pill area={look.area}>{look.words}</Pill>}
            </div>
            {p.on && (miss ? <Missing path={path} step={s.key} onDone={() => setMiss(false)} /> : s.state === 'open'
                ? <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button icon={Check} className="min-h-14" disabled={busy} aria-label={`It worked: ${s.words}`} onClick={() => say('done')}>It worked</Button><Button quiet icon={CircleSlash} className="min-h-14" disabled={busy} aria-label={`It did not work: ${s.words}`} onClick={() => setMiss(true)}>It did not work</Button></div>
                : <Button quiet icon={Undo2} className={`${small} justify-self-start`} disabled={busy} aria-label={`Open it again: ${s.words}`} onClick={() => say('open')}>Tapped by mistake</Button>)}
        </li>
    );
}

function Point({ p, x, can, team }: { p: PracticeView; x: FailPoint; can: Can; team: { id: string; name: string }[] }) {
    const [open, setOpen] = useState<'' | 'give' | 'no'>('');
    const base = `/centre/failures/practices/${p.id}`;
    const t = x.task;
    return (
        <li data-testid="fail-point" className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-start gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{x.words}</b><Pill area={!t ? 'store' : t.state === 'fine' ? 'money' : t.state === 'look' ? 'centres' : t.late ? 'support' : 'setup'}>{!t ? 'Nobody has it' : t.state === 'fine' ? 'Repaired' : t.state === 'look' ? 'Somebody else looks' : t.late ? 'Late' : 'On its way'}</Pill></div>
            <p className="break-words">{x.said ?? 'Nobody got to it.'}</p>
            {t && <p className="break-words text-mute">{t.title}. {t.who}, until {day(t.due)}{t.note && `. Done: ${t.note}`}</p>}
            {!t && can.give && (open === 'give' ? <TaskForm team={team} to={`${base}/tasks`} step={x.key} start={(x.said ?? x.words).slice(0, 300)} onDone={() => setOpen('')} /> : <Button className={`${small} mt-2.5`} aria-label={`Give it to somebody: ${x.words}`} onClick={() => setOpen('give')}>Give it to somebody</Button>)}
            {t?.mayLook && (open === 'no' ? <WordsForm path={`${base}/looks`} name="words" more={{ step: x.key, fine: false }} label="What is still missing?" button="Send it back" onDone={() => setOpen('')} /> : <div className="mt-2.5 flex flex-wrap gap-2.5"><Button icon={Check} className={small} aria-label={`I have looked, it is fine: ${x.words}`} onClick={() => router.post(`${base}/looks`, { step: x.key, fine: true }, { preserveScroll: true })}>I have looked, it is fine</Button><Button quiet className={small} aria-label={`Not yet: ${x.words}`} onClick={() => setOpen('no')}>Not yet</Button></div>)}
        </li>
    );
}

/** One practice: the clock, the steps, the call to the support, and afterwards what did not work. */
export default function FailurePractice({ practice: p, team, may: can, ...frame }: CentreFrame & { practice: PracticeView; team: { id: string; name: string }[]; may: Can }) {
    const seconds = useSeconds(p);
    const [ends, setEnds] = useState<'' | 'over' | 'stop'>('');
    const [calls, setCalls] = useState(false);
    const { stale } = useLive('practice', p, 8, p.on);
    const base = `/centre/failures/practices/${p.id}`;
    const done = p.steps.filter((s) => s.state === 'done').length;
    const left = p.steps.filter((s) => s.state === 'open').length;
    const late = p.steps.filter((s) => s.state === 'done' && pace(s, 0, false).late).length;
    const open = p.points.filter((x) => x.task?.state !== 'fine').length;
    return (
        <CentreShell at="beds" title={p.on ? 'Practice is running' : 'A practice'} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/failures')}>All plans and practices</Button></div>
            <section className="hero flex flex-wrap items-center gap-x-6 gap-y-3 rounded-3xl p-5 lg:p-7">
                <div className="min-w-0 flex-1 basis-60"><h2 className="text-3xl break-words">{p.stopped ? 'Stopped, something real came between' : failKinds[p.kind].title}</h2><p className="mt-1 text-lg break-words">{p.on ? 'This is a practice. Care goes on as always.' : p.stopped ? 'It does not count as practised.' : open ? `${done} of ${p.steps.length} worked. ${open} still to repair.` : `${done} of ${p.steps.length} worked. Nothing is open.`}</p><p className="mt-1 break-words">{p.places}. {at(p.began)}, led by {p.lead}</p></div>
                <BigClock seconds={seconds} on={p.on} />
            </section>
            {stale && <p role="alert" className="mt-3 font-semibold text-bad">Nothing new comes in. Look at your internet. The clock goes on.</p>}
            {p.on && <div className="mt-4 flex flex-wrap gap-2.5">
                {can.lead && <Button quiet icon={OctagonX} className="min-h-14 max-sm:w-full" onClick={() => setEnds('stop')}>Stop, something real has happened</Button>}
                {can.lead && <Button quiet={left > 0} icon={Flag} className="min-h-14 max-sm:w-full" onClick={() => setEnds('over')}>End the practice</Button>}
            </div>}
            {p.on && ends !== '' && <WordsForm key={ends} path={`${base}/end`} name="words" more={{ stopped: ends === 'stop' }} label={ends === 'stop' ? 'What came between? A few words are enough' : left > 0 ? `${left} ${left === 1 ? 'step is' : 'steps are'} still open, and count as not done. What did you learn?` : 'What did you learn?'} button={ends === 'stop' ? 'Stop it now' : 'The practice is over'} onDone={() => setEnds('')} />}
            {!p.on && p.words && <Card area="support" title={p.stopped ? 'Why it was stopped' : 'What we learned'} className="mt-4"><p className="break-words">{p.words}</p></Card>}
            {!p.on && p.points.length > 0 && <Card area="store" title="What did not work" note="Each one gets a person and a day. Somebody else looks if it is better" className="mt-4">
                {can.lead && !can.give && <p className="mb-3">Tasks stand under Quality, and Quality is not turned on in your hospital. Write them down on paper.</p>}
                <ul className="grid gap-3 lg:grid-cols-2">{p.points.map((x) => <Point key={x.key} p={p} x={x} can={can} team={team} />)}</ul>
            </Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="The steps" note={p.on ? 'Whoever stands beside it taps' : late ? `${late} ${late === 1 ? 'was' : 'were'} slower than your plan` : 'As they were tapped'}><ol className="grid gap-3">{p.steps.map((s, i) => <Step key={s.key} p={p} s={s} n={i + 1} minutes={seconds / 60} />)}</ol></Card>
                <div className="grid gap-4">
                    <Card area="store" title="The support" note="Try if somebody answers, also at night">
                        {p.call ? <CallState c={p.call} /> : p.on ? calls ? <CallForm practice path={`${base}/call`} onDone={() => setCalls(false)} /> : <Button icon={PhoneCall} className="max-sm:w-full" onClick={() => setCalls(true)}>Call the support, as a practice</Button> : <p>Nobody called the support in this practice.</p>}
                    </Card>
                    <Card area="centres" title="Who takes part"><p className="break-words">{p.people.join(', ')}</p></Card>
                    {!p.on && !p.stopped && <Card area="day" title="Each ward too" note="Printing, writing and typing in"><p>Did the wards practise with paper? Write that down on their own page.</p><Button quiet className={`${small} mt-3`} onClick={() => router.visit('/centre/beds/paper')}>Without network</Button></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
