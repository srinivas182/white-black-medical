import { compare, kindWords, stepNames, stepWords, type FixPage } from '@bwm/domain/lab-quality';
import { causes, type CauseKey } from '@bwm/domain/quality';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Undo2, UserRound } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill, Steps } from '@/kit/ui';

function Plan({ f, onDone }: { f: FixPage; onDone: () => void }) {
    const form = useForm({ cause: (f.causeKey ?? '') as CauseKey | '', why: f.why, what: f.what });
    const area = (k: 'why' | 'what', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`p-${k}`} error={form.errors[k]}><textarea id={`p-${k}`} rows={3} maxLength={500} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="day" title="Why did it happen, and what do we do?">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/lab-quality/repairs/${f.id}/plan`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="What fits best?" options={Object.entries(causes) as [CauseKey, string][]} value={form.data.cause} onPick={(cause) => { form.setData('cause', cause); form.clearErrors('cause'); }} error={form.errors.cause} />
                {area('why', 'What happened?', 'what, not who')}{area('what', 'What do we change?', 'so that it does not happen again')}
                <div className="flex flex-wrap gap-2.5">{f.step === 'doing' && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Save</Button></div>
            </form>
        </Card>
    );
}

function Hand({ f, onDone }: { f: FixPage; onDone: () => void }) {
    const form = useForm({ for: f.forId, due: f.due });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/lab-quality/repairs/${f.id}/hand`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Who takes care of it?" htmlFor="h-for" error={form.errors.for}><select id="h-for" value={form.data.for} onChange={(e) => form.setData('for', e.target.value)}>{f.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Field label="Until" htmlFor="h-due" error={form.errors.due}><input id="h-due" type="date" min={f.today} value={form.data.due} onChange={(e) => form.setData('due', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

/** One repair, from the cause to the proof. Whoever did it never closes it. */
export default function LabFix({ fix: f, ...frame }: CentreFrame & { fix: FixPage }) {
    const [more, setMore] = useState<'' | 'plan' | 'hand' | 'no' | 'proof'>('');
    const planning = f.may.plan && (f.step === 'open' || more === 'plan');
    return (
        <CentreShell at={f.keep ? 'labQuality' : 'bench'} title={`Repair ${f.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(f.keep ? '/centre/lab-quality' : '/centre/bench')}>{f.keep ? 'Lab quality' : 'Laboratory'}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><h2 className="min-w-0 text-3xl break-words">{f.title}</h2><Pill area={stepWords[f.step].area}>{stepWords[f.step].words}</Pill></div>
                <p className="mt-1 text-lg break-words">{kindWords[f.kind]}{f.about && `: ${f.about}`}</p><p className="mt-1">{f.for} takes care of it until <b className={f.days < 0 && f.step !== 'closed' && f.step !== 'proof' ? 'text-bad' : ''}>{day(f.due)}</b>.</p></section>
            <div className="mt-4"><Steps names={stepNames} current={stepWords[f.step].at} /></div>
            <div className="grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {planning ? <Plan key={f.step} f={f} onDone={() => setMore('')} /> : f.what && <Card title="Why, and what we do" action={f.may.plan ? <Button quiet className={small} onClick={() => setMore('plan')}>Change</Button> : undefined}><dl className="grid gap-3"><div><dt className="text-mute">Cause</dt><dd className="font-semibold">{f.cause}</dd></div><div><dt className="text-mute">What happened</dt><dd className="break-words">{f.why}</dd></div><div><dt className="text-mute">What we change</dt><dd className="break-words">{f.what}</dd></div></dl></Card>}
                    {f.numbers && f.step !== 'open' && <Card area="centres" title="What the numbers say" note="Counted by the program, for the same test, machine or tubes"><p className="text-lg">{compare(f.numbers)}</p></Card>}
                    {f.may.done && !planning && <Card area="day" title="Is it done?" note="Write how you know that it worked"><WordsForm path={`/centre/lab-quality/repairs/${f.id}/proof`} name="proof" label="What shows that it worked?" button="It is done" onDone={() => setMore('')} /></Card>}
                    {f.proof && <Card area={f.step === 'closed' ? 'money' : 'centres'} title="Proof" note={f.doneAt ? `${f.doneBy}, ${when(f.doneAt)}` : undefined}><p className="text-lg break-words">{f.proof}</p>
                        {f.step === 'closed' && f.closedAt && <p className="mt-3 flex items-start gap-2 font-semibold"><BadgeCheck aria-hidden className="shrink-0" />{f.closedBy} looked at it and closed it, {when(f.closedAt)}.</p>}
                        {f.step === 'proof' && !f.may.judge && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">Somebody else looks at it now. Whoever did it cannot close it.</p>}
                        {f.may.judge && (more === 'no' ? <WordsForm path={`/centre/lab-quality/repairs/${f.id}/judge`} name="words" more={{ worked: false }} label="What is missing?" button="It goes on" onDone={() => setMore('')} />
                            : <div className="mt-4"><p className="mb-3 font-semibold">Is this enough for you?</p><div className="flex flex-wrap gap-2.5"><Button icon={BadgeCheck} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/lab-quality/repairs/${f.id}/judge`, { worked: true, words: '' }, { preserveScroll: true })}>Yes, it worked. Close it</Button><Button quiet icon={Undo2} className="min-h-14 max-sm:w-full" onClick={() => setMore('no')}>Not enough</Button></div></div>)}
                    </Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {f.may.hand && <Card title="Person and day">{more === 'hand' ? <Hand f={f} onDone={() => setMore('')} /> : <><p>{f.for}, until {day(f.due)}</p><Button quiet icon={UserRound} className={`mt-3 ${small}`} onClick={() => setMore('hand')}>Change</Button></>}</Card>}
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{f.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{l.by}, {when(l.at)}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
