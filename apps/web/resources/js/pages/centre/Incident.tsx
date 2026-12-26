import { causes, type CauseKey, type IncidentExtra } from '@bwm/domain/quality';
import { breachLetter, harmTitle, kindTitle, levelWords, type IncidentFile, type IncidentStep } from '@bwm/domain/safety';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CheckCheck, Clock, Copy, ExternalLink, GraduationCap, History, Mail, PencilLine, Plus, RotateCcw, Scale, UserRound } from 'lucide-react';
import { useState, type ChangeEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { IncidentPill, LatePill, LevelPill } from '@/kit/safety';
import { TaskForm, TaskList } from '@/kit/quality';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { LessonForm } from './Quality';

/** The words for the people. We never send them: a person does, after a lawyer has read them. */
function Letter({ i, centre }: { i: IncidentFile; centre: string }) {
    const [l, setL] = useState({ what: '', doing: '', advice: 'Do not give codes or passwords to anybody who calls you. Tell us if something looks strange.', who: '', phone: '' });
    const [copied, setCopied] = useState(false);
    const on = (key: keyof typeof l) => ({ id: `letter-${key}`, value: l[key], onChange: (e: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => { setL({ ...l, [key]: e.target.value }); setCopied(false); } });
    const text = breachLetter({ ...l, centre, day: day(i.day) });
    return (
        <Card area="store" title="Letter to the people" note="With what the law wants in it. A lawyer reads it before it goes out. We do not send or keep it." className="mt-4">
            <div className="grid gap-4 lg:grid-cols-2">
                <div className="grid content-start gap-3">
                    <Field label="What happened" htmlFor="letter-what"><textarea {...on('what')} rows={2} /></Field><Field label="What you do about it" htmlFor="letter-doing"><textarea {...on('doing')} rows={2} /></Field><Field label="What they can do" htmlFor="letter-advice"><textarea {...on('advice')} rows={2} /></Field>
                    <Field label="Who has it now" unit="if you know" htmlFor="letter-who"><input {...on('who')} autoComplete="off" /></Field><Field label="Phone for questions" htmlFor="letter-phone"><input {...on('phone')} type="tel" autoComplete="off" /></Field>
                </div>
                <div><p className="rounded-2xl border-[1.5px] border-line p-4 break-words whitespace-pre-line">{text}</p><Button quiet icon={Copy} className="mt-3 max-sm:w-full" disabled={!l.what || !l.doing || !l.phone} onClick={() => void navigator.clipboard?.writeText(text).then(() => setCopied(true)).catch(() => setCopied(false))}>{copied ? 'Copied' : 'Copy the letter'}</Button></div>
            </div>
        </Card>
    );
}

/** Why it could happen, if it happened before, who changes something, and what the team hears. */
function Learn({ i, x }: { i: IncidentFile; x: IncidentExtra }) {
    const [open, setOpen] = useState<'why' | 'task' | 'lesson' | null>(null);
    const why = useForm({ causes: x.causes });
    const works = i.stage !== 'closed';
    const pick = (c: CauseKey) => { why.setData('causes', why.data.causes.includes(c) ? why.data.causes.filter((k) => k !== c) : [...why.data.causes, c]); why.clearErrors(); };
    return (
        <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
            <Card area="day" title="Why could it happen?" note="Look at the work, not for somebody to blame" action={works && open !== 'why' ? <Button quiet icon={PencilLine} className="!min-h-11" onClick={() => setOpen('why')}>{x.causes.length ? 'Change' : 'Choose'}</Button> : undefined}>
                {open === 'why' ? <form noValidate className="grid gap-2" onSubmit={(e) => { e.preventDefault(); why.post(`/centre/quality/incidents/${i.id}/why`, { preserveScroll: true, onSuccess: () => setOpen(null) }); }}>{(Object.keys(causes) as CauseKey[]).map((c) => <label key={c} className="flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-line px-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={why.data.causes.includes(c)} onChange={() => pick(c)} /><span>{causes[c]}</span></label>)}{why.errors.causes && <p role="alert" className="font-semibold text-bad">{why.errors.causes}</p>}<div className="mt-1 flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet onClick={() => setOpen(null)}>Back</Button><Button type="submit" icon={Check} disabled={why.processing}>Save</Button></div></form>
                    : x.causes.length ? <ul className="grid list-inside list-disc gap-1">{x.causes.map((c) => <li key={c}>{causes[c]}</li>)}</ul> : <p>Nobody has chosen a reason yet.</p>}
                <p className="mt-3 border-t border-line pt-3"><b>Seen before:</b> {x.before.kind === 0 ? 'no other report of this kind in a year.' : `${x.before.kind} of this kind in a year.`} {x.before.same.length > 0 && 'For the same reason:'}</p>
                {x.before.same.length > 0 && <ul className="mt-1.5 flex flex-wrap gap-2">{x.before.same.map((o) => <li key={o.id}><Button quiet icon={History} className="!min-h-11 !px-3.5 !text-base" onClick={() => router.visit(`/centre/safety/incidents/${o.id}`)}>Number {o.number}, {day(o.day)}</Button></li>)}</ul>}
            </Card>
            <div className="grid gap-4">
                <Card area="centres" title="Who changes something?" note="A person and a day" action={works && open !== 'task' ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setOpen('task')}>Give a task</Button> : undefined}>{open === 'task' && <div className="mb-3"><TaskForm team={x.team} about={{ about: 'incident', of: i.id }} onDone={() => setOpen(null)} /></div>}<TaskList tasks={x.tasks} lead empty="Nobody yet." /></Card>
                <Card area="control" title="Tell the team" note="Everybody reads it under Quality. Never who it was">{x.lesson ? <p className="flex items-start gap-2"><Check size={20} aria-hidden className="mt-0.5 shrink-0" />The team can read: {x.lesson.title}</p> : open === 'lesson' ? <LessonForm incident={i.id} start={i.learned ?? ''} onDone={() => setOpen(null)} /> : <Button quiet icon={GraduationCap} className="w-full" onClick={() => setOpen('lesson')}>Write a lesson</Button>}</Card>
            </div>
        </div>
    );
}

export default function Incident({ incident: i, letter, extra, ...frame }: CentreFrame & { /** Null: not for this person, or not here. */ extra: IncidentExtra | null; incident: IncidentFile; letter: { centre: string } }) {
    const [open, setOpen] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const step = useForm({ title: '', due: '' });
    const line = useForm({ words: '' });
    const level = useForm({ level: String(i.level), why: '' });
    const base = `/centre/safety/incidents/${i.id}`;
    const post = (path: string, data: Record<string, string>) => router.post(`${base}/${path}`, data, { preserveScroll: true, onStart: () => { setBusy(true); setErrors({}); }, onSuccess: () => setOpen(''), onError: (e) => setErrors(e), onFinish: () => setBusy(false) });
    const todo = i.steps.filter((s) => !s.done).length;
    const works = i.mayHandle && i.stage !== 'closed';
    const row = (s: IncidentStep) => (
        <li key={s.id} className="flex items-start gap-3 border-b border-line pb-3.5 last:border-0">
            <span className={`mt-0.5 grid size-9 shrink-0 place-items-center rounded-2xl ${s.done ? 'bg-[#e2f5ec] text-[#0b6b45]' : s.late ? 'bg-[#fde7ea] text-bad' : 'bg-k-tint text-k'}`}>{s.done ? <Check size={20} aria-hidden /> : <Clock size={20} aria-hidden />}</span>
            <div className="min-w-0 flex-1">
                <b className="block break-words">{s.title}</b>
                <span className={`break-words ${s.late ? 'font-semibold text-bad' : 'text-mute'}`}>{s.done ? `${s.done.by}, ${s.done.at}${s.done.note ? `. ${s.done.note}` : ''}` : `${s.late ? 'Late. It was due' : 'Until'} ${s.due}`}</span>
                {s.link && <a href={s.link} target="_blank" rel="noopener noreferrer" className="flex min-h-11 items-center gap-1.5 font-semibold text-k-ink underline underline-offset-4">Open the website<ExternalLink size={16} aria-hidden /></a>}
                {works && !s.done && (open === s.id ? <div className="mt-2.5"><SayWhy label="What did you do?" hint="Or why it is not needed here" button="Done" icon={Check} busy={busy} error={errors.note} onSend={(note) => post(`steps/${s.id}`, { note })} onBack={() => setOpen('')} /></div> : <div className="mt-2"><Button quiet icon={Check} className="!min-h-11" aria-label={`Done: ${s.title}`} onClick={() => setOpen(s.id)}>Done</Button></div>)}
            </div>
        </li>
    );
    return (
        <CentreShell at="safety" title={`Incident ${i.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/safety')}>Safety</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <div className="flex flex-wrap gap-2"><IncidentPill stage={i.stage} /><LevelPill level={i.level} />{i.mayHandle && <LatePill i={i} />}</div>
                <h2 className="mt-3 text-2xl">{kindTitle(i.kind)}: {harmTitle(i.harm).toLowerCase()}</h2>
                <p className="mt-2 text-lg break-words whitespace-pre-line">{i.words}</p>
                <p className="mt-2 text-mute break-words">{day(i.day)}{i.place && `, ${i.place}`}. Reported {i.at} {i.reporter ? `by ${i.reporter}` : 'without a name'}.</p>
                {i.patient ? <Button quiet icon={UserRound} className="mt-3 !min-h-11" onClick={() => router.visit(`/centre/patients/${i.patient!.id}`)}>File of {i.patient.name}</Button> : i.hasPatient && <p className="mt-2">It is about a patient. Somebody who may see patients can open the file.</p>}
            </section>
            {i.learned && <Card area="money" title="What we learned" className="mt-4"><p className="text-lg break-words whitespace-pre-line">{i.learned}</p></Card>}
            {!i.mayHandle && i.stage !== 'closed' && <Card title="What happens now" className="mt-4"><p>The owner or the practice manager works on it. When it is closed, you read here what changed.</p></Card>}
            {i.mayHandle && <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
                <Card title="Steps" note={todo === 0 ? 'All are done' : `${todo} to do`}>
                    <ol className="grid gap-3.5">{i.steps.map(row)}</ol>
                    {works && (open === 'step' ? <form noValidate className="mt-3.5 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); step.post(`${base}/steps`, { preserveScroll: true, onSuccess: () => { step.reset(); setOpen(''); } }); }}><Field label="What has to be done?" htmlFor="step-title" error={step.errors.title}><input id="step-title" autoComplete="off" maxLength={300} value={step.data.title} onChange={(e) => step.setData('title', e.target.value)} /></Field><Field label="Until" htmlFor="step-due" error={step.errors.due}><input id="step-due" type="date" value={step.data.due} onChange={(e) => step.setData('due', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button type="submit" icon={Plus} disabled={step.processing}>Add the step</Button><Button quiet onClick={() => setOpen('')}>Back</Button></div></form>
                        : <Button quiet icon={Plus} className="mt-3.5 max-sm:w-full" onClick={() => setOpen('step')}>Add an own step</Button>)}
                </Card>
                <div className="grid gap-4">
                    {works && <Card area="money" title="Close it" note={todo > 0 ? 'First finish the steps.' : 'Whoever reported it with a name can read this.'}>{open === 'close' ? <SayWhy label="What did you change or learn?" hint="In one or two sentences" button="Close it" icon={CheckCheck} busy={busy} error={errors.learned} onSend={(learned) => post('close', { learned })} onBack={() => setOpen('')} /> : <Button icon={CheckCheck} className="w-full" disabled={todo > 0} onClick={() => setOpen('close')}>Close this incident</Button>}</Card>}
                    {i.stage === 'closed' && <Card title="It happened again?">{open === 'again' ? <SayWhy label="Why do you open it again?" hint="" button="Open it" icon={RotateCcw} busy={busy} error={errors.why} onSend={(why) => post('again', { why })} onBack={() => setOpen('')} /> : <Button quiet icon={RotateCcw} className="w-full" onClick={() => setOpen('again')}>Open it again</Button>}</Card>}
                    {works && <Card title="How bad is it?" note="Level 1 is the worst. A worse level can bring more steps."><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); level.post(`${base}/level`, { preserveScroll: true, onSuccess: () => level.setData('why', '') }); }}><Field label="Level" htmlFor="level" error={level.errors.level}><select id="level" value={level.data.level} onChange={(e) => level.setData('level', e.target.value)}>{[1, 2, 3, 4].map((n) => <option key={n} value={n}>{levelWords[n]}</option>)}</select></Field>{level.data.level !== String(i.level) && <><Field label="Why?" htmlFor="level-why" error={level.errors.why}><input id="level-why" autoComplete="off" maxLength={300} value={level.data.why} onChange={(e) => level.setData('why', e.target.value)} /></Field><Button type="submit" quiet icon={Scale} disabled={level.processing}>Change the level</Button></>}</form></Card>}
                </div>
            </div>}
            {extra && <Learn key={i.stage + extra.causes.join()} i={i} x={extra} />}
            {works && i.kind === 'privacy' && (open === 'letter' ? <Letter i={i} centre={letter.centre} /> : <div className="mt-4"><Button quiet icon={Mail} className="max-sm:w-full" onClick={() => setOpen('letter')}>Write the letter to the people</Button></div>)}
            {i.mayHandle && <Card title="What was done" note="A line can be added, never changed" className="mt-4">
                {works && <form noValidate className="mb-4 flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); line.post(`${base}/words`, { preserveScroll: true, onSuccess: () => line.reset() }); }}><div className="min-w-56 flex-1"><Field label="Add a line" htmlFor="line" error={line.errors.words}><input id="line" autoComplete="off" maxLength={2000} value={line.data.words} onChange={(e) => { line.setData('words', e.target.value); line.clearErrors(); }} /></Field></div><Button type="submit" quiet icon={PencilLine} className="max-sm:w-full" disabled={line.processing}>Write it down</Button></form>}
                {i.lines.length === 0 ? <p>Nothing yet.</p> : <ol className="grid gap-3">{i.lines.map((l) => <li key={l.id} className="break-words"><b>{l.actor}</b> <span className="whitespace-pre-line">{l.text}</span><span className="block text-mute">{l.at}</span></li>)}</ol>}
            </Card>}
            {i.mayHandle && i.kind === 'privacy' && <p className="mt-4 flex items-start gap-2 text-mute"><Pill area="setup">For your lawyer</Pill><span>The steps follow the fact sheet of the Information Regulator of August 2025. A lawyer must check them for your centre.</span></p>}
        </CentreShell>
    );
}
