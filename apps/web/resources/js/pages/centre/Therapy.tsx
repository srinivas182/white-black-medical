import { newKey } from '@bwm/domain/bill';
import { weekdays } from '@bwm/domain/home-care';
import { exerciseWords, wayDone, type Exercise, type TherapyFile } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { CalendarPlus, Check, Flag, HeartCrack, Plus, Target } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { History, PainRow, PatientHero, small, taken, todayHere, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

const short = (iso: string) => day(iso).slice(0, -5);
const count = (n: number) => String(Math.round(n * 10) / 10);

function SessionForm({ f, onDone }: { f: TherapyFile; onDone: () => void }) {
    const form = useForm({ key: newKey(), day: todayHere(), value: '', pain: null as number | null, words: '', service: '' });
    return (
        <Card className="mt-4 max-w-4xl" title="Write down a session">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/therapy/${f.id}/sessions`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <div className="grid gap-4 sm:grid-cols-2"><Field label={f.about.measure} unit={f.about.unit} htmlFor="value" error={form.errors.value}><input id="value" inputMode="decimal" autoComplete="off" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value.replace(',', '.')); form.clearErrors(); }} /></Field><Field label="Day" htmlFor="session-day" error={form.errors.day}><input id="session-day" type="date" max={todayHere()} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field></div>
                <PainRow label="Pain today" value={form.data.pain} onPick={(n) => form.setData('pain', n)} error={form.errors.pain} />
                <Field label="What did you do?" htmlFor="session-words" error={form.errors.words}><textarea id="session-words" rows={3} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="For the bill" unit="if the desk does not have it" htmlFor="service" error={form.errors.service}><select id="service" value={form.data.service} onChange={(e) => { form.setData('service', e.target.value); form.clearErrors(); }}><option value="">Nothing</option>{f.services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the session</Button></div>
            </form>
        </Card>
    );
}

function ExerciseForm({ f, old, onDone }: { f: TherapyFile; old: Exercise | null; onDone: () => void }) {
    const form = useForm({ title: old?.title ?? '', how: old?.how ?? '', amount: old?.amount ?? '', days: old?.days ?? [] as number[], instead: old?.id ?? null });
    const set = (k: 'title' | 'how' | 'amount', v: string) => { form.setData(k, v); form.clearErrors(); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/therapy/${f.id}/exercises`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name of the exercise" htmlFor="ex-title" error={form.errors.title}><input id="ex-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(e) => set('title', e.target.value)} /></Field>
            <Field label="How to do it, in simple words" htmlFor="ex-how" error={form.errors.how}><textarea id="ex-how" rows={3} maxLength={600} value={form.data.how} onChange={(e) => set('how', e.target.value)} /></Field>
            <Field label="How often and how long" htmlFor="ex-amount" error={form.errors.amount}><input id="ex-amount" maxLength={80} autoComplete="off" value={form.data.amount} onChange={(e) => set('amount', e.target.value)} /></Field>
            <fieldset><legend className="mb-1.5 font-semibold">On which days? <span className="font-normal text-mute">(none: each day)</span></legend><div className="flex flex-wrap gap-2">{weekdays.map((w, i) => <button key={w} type="button" aria-pressed={form.data.days.includes(i + 1)} className={chip(form.data.days.includes(i + 1))} onClick={() => form.setData('days', form.data.days.includes(i + 1) ? form.data.days.filter((d) => d !== i + 1) : [...form.data.days, i + 1])}>{w}</button>)}</div></fieldset>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the exercise</Button></div>
        </form>
    );
}

export default function Therapy({ file: f, ...frame }: CentreFrame & { file: TherapyFile }) {
    const [open, setOpen] = useState<string | null>(null);
    const [stopAt, setStopAt] = useState<number | null>(f.stopAt);
    const held = f.sessions.filter((s) => !s.gone);
    const values = held.filter((s) => s.value !== null);
    const now = values.at(-1)?.value ?? null;
    const way = wayDone(f.about, now);
    const on = f.state === 'on' && f.may;
    const at = `/centre/therapy/${f.id}`;
    const close = () => setOpen(null);
    const top = (what: string) => { setOpen(what); window.scrollTo(0, 0); };
    const homeAll = f.home.reduce((n, d) => n + d.all, 0);
    const homeDone = f.home.reduce((n, d) => n + d.done, 0);
    const labels = ['Start', ...values.map((s) => short(s.day))];
    const progress = [{ name: f.about.measure, values: [f.about.start, ...values.map((s) => s.value!)] }];
    const pains = held.filter((s) => s.pain !== null);
    const pain = [{ name: 'Pain', values: pains.map((s) => s.pain!) }];
    const low = Math.min(f.about.start, f.about.target, ...values.map((s) => s.value!));
    return (
        <CentreShell at="therapy" title={f.title} frame={frame}>
            <PatientHero p={f.patient} text={f.state === 'ended' ? `Closed. ${f.ended}` : `Goal: ${f.about.goal}`}>{on && open !== 'session' && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => top('session')}>Write down a session</Button>}</PatientHero>
            {f.alert && <Card area="support" className="mt-4" title={`Pain ${f.alert.pain} at home`} note={`${day(f.alert.day)}, ${f.alert.exercise}`}><p>Your limit is {f.stopAt}. The exercises are closed in the app until you look.{f.patient.phone && <> Call <a className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4" href={`tel:${f.patient.phone}`}>{f.patient.phone}</a>.</>}</p>{on && (open === 'looked' ? <WordsForm path={`${at}/looked`} name="words" label="What did you do about it?" button="Open the exercises again" onDone={close} /> : <Button icon={HeartCrack} className="mt-3 max-sm:w-full" onClick={() => setOpen('looked')}>I looked at it</Button>)}</Card>}
            {open === 'session' && <SessionForm f={f} onDone={close} />}
            {open === 'end' && <Card className="mt-4 max-w-4xl" title="Close the plan"><WordsForm path={`${at}/end`} name="words" label="How did it end?" button="Close it" onDone={close} /></Card>}
            <Tiles tiles={[
                { area: 'money', icon: Target, value: `${way}%`, label: 'Of the way', note: now === null ? 'Not measured yet' : `${now} of ${f.about.target} ${f.about.unit}` }, { area: 'centres', icon: Check, value: `${held.length} of ${f.planned}`, label: 'Sessions' },
                { area: 'day', icon: Flag, value: homeAll ? `${Math.round((100 * homeDone) / homeAll)}%` : 'None', label: 'Done at home', note: 'Last 14 days' }, { area: 'support', icon: HeartCrack, value: pains.length ? String(pains.at(-1)!.pain) : 'None', label: 'Pain, last session', note: `Stops at ${f.stopAt}` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Progress" note={`${f.about.measure}, ${f.about.unit}`} first="Session" labels={labels} series={progress} format={count}><LineChart label={f.about.measure} labels={labels} series={progress} format={count} from={Math.floor(low / 10) * 10} target={{ value: f.about.target, name: 'Goal' }} /></ChartCard>
                <ChartCard title="At home" note="Exercises done, last 14 days" labels={f.home.map((d) => short(d.day))} series={[{ name: 'Done', values: f.home.map((d) => d.done) }]}><ColumnChart label="Exercises done at home" labels={f.home.map((d) => short(d.day))} series={[{ name: 'Done', values: f.home.map((d) => d.done) }]} /></ChartCard>
                <Card title="Exercises for home" note={f.inApp ? 'In the app of the patient' : 'Not in the app'}>
                    <ol className="grid gap-2.5">{f.exercises.map((e) => <li key={e.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{e.title}</b><p className="break-words whitespace-pre-line">{e.how}</p><p className="font-semibold break-words">{e.amount}. {e.days.length ? e.days.map((d) => weekdays[d - 1]).join(', ') : 'Each day'}</p>{on && open !== `ex ${e.id}` && <div className="mt-2 flex flex-wrap gap-2"><Button quiet className={small} aria-label={`Change ${e.title}`} onClick={() => setOpen(`ex ${e.id}`)}>Change</Button><Button quiet className={small} aria-label={`Take out ${e.title}`} onClick={() => router.post(`${at}/exercises/${e.id}/end`, {}, { preserveScroll: true })}>Take out</Button></div>}{open === `ex ${e.id}` && <ExerciseForm f={f} old={e} onDone={close} />}</li>)}</ol>
                    {f.exercises.length === 0 && <p>No exercise yet.</p>}
                    {on && (open === 'new' ? <ExerciseForm f={f} old={null} onDone={close} /> : <Button icon={Plus} quiet className="mt-3 max-sm:w-full" onClick={() => setOpen('new')}>Add an exercise</Button>)}
                </Card>
                <Card title="From home" note="Notes, pain, and what was not done">{f.notes.length ? <ul className="grid gap-2">{f.notes.map((n, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0"><b>{n.exercise}</b>: {exerciseWords[n.state].toLowerCase()}{n.pain !== null && `, pain ${n.pain}`}{n.note && <span className="block">{n.note}</span>}<span className="block text-mute">{day(n.day)}</span></li>)}</ul> : <p>Nothing special.</p>}</Card>
                {pains.length > 1 && <ChartCard title="Pain" note="At each session, 0 to 10" first="Session" labels={pains.map((s) => short(s.day))} series={pain}><LineChart label="Pain at each session" labels={pains.map((s) => short(s.day))} series={pain} target={{ value: f.stopAt, name: 'Stops at' }} /></ChartCard>}
                <Card title="Sessions" note="The newest first">{f.sessions.length ? <ul className="grid gap-2.5">{f.sessions.toReversed().map((s) => <li key={s.id} className="border-b border-line pb-2.5 last:border-0"><div className={s.gone ? 'text-mute line-through' : ''}><b>{day(s.day)}</b>, {s.by}{s.value !== null && `. ${s.value} ${f.about.unit}`}{s.pain !== null && `, pain ${s.pain}`}<p className="break-words whitespace-pre-line">{s.words}</p></div>{s.gone && <p className="text-mute">Taken back: {s.gone}</p>}{on && !s.gone && (open === `back ${s.id}` ? <WordsForm path={`${at}/sessions/${s.id}/back`} label="What was wrong?" button="Take it back" onDone={close} /> : <Button quiet className={`mt-1.5 ${small}`} aria-label={`Take back the session of ${day(s.day)}`} onClick={() => setOpen(`back ${s.id}`)}>Take back</Button>)}</li>)}</ul> : <p>No session yet.</p>}</Card>
                <Card title="About this plan" note={`Since ${day(f.since)}`}>
                    <dl className="grid gap-2"><div><dt className="text-mute">Found</dt><dd className="break-words whitespace-pre-line">{f.about.problem}</dd></div><div><dt className="text-mute">Who said yes</dt><dd className="font-semibold">{{ patient: 'The patient', parent: 'A parent or guardian', carer: 'Somebody who may decide' }[f.agreed.by]}{f.agreed.because && `. ${f.agreed.because}`}</dd></div></dl>
                    {on && (open === 'limits' ? <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><PainRow label="The patient stops and calls at pain" value={stopAt} onPick={(n) => setStopAt(n || null)} /><div className="flex flex-wrap gap-2.5"><Button quiet onClick={close}>Back</Button><Button disabled={!stopAt} onClick={() => router.post(`${at}/settings`, { stop_at: stopAt, in_app: f.inApp }, { preserveScroll: true, onSuccess: close })}>Save</Button></div></div>
                        : <div className="mt-3 flex flex-wrap gap-2"><Button quiet className={small} onClick={() => setOpen('limits')}>Change the limit for pain</Button><Button quiet className={small} onClick={() => router.post(`${at}/settings`, { stop_at: f.stopAt, in_app: !f.inApp }, { preserveScroll: true })}>{f.inApp ? 'Take it out of the app' : 'Show it in the app'}</Button><Button quiet icon={CalendarPlus} className={small} onClick={() => router.visit(`/centre/patients/${f.patient.id}/visit`)}>Book a visit</Button><Button quiet className={small} onClick={() => top('end')}>Close the plan</Button></div>)}
                </Card>
                <History lines={f.lines} />
            </div>
        </CentreShell>
    );
}
