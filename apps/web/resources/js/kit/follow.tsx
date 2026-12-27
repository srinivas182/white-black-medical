import { newKey } from '@bwm/domain/bill';
import { quickDays, type FollowRow, type Person } from '@bwm/domain/follow';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, Check, Clock, UserRoundCheck } from 'lucide-react';
import { useRef, useState } from 'react';
import { ask } from './ask';
import { when } from './lab';
import { day } from './money';
import { chip } from './passport';
import { small, taken, todayHere } from './special';
import { Button, Field, Notice, Pill, type Message } from './ui';

/** Something to do later: what, when, and who. Sent quietly, so a note that is being typed stays. */
export function Remember({ patient, people, me, today, onDone }: { patient: string; people: Person[]; me: string; today: string; onDone: (title: string, due: string, who: string) => void }) {
    const [title, setTitle] = useState('');
    const [due, setDue] = useState('');
    const [who, setWho] = useState(me);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const key = useRef(newKey());
    const send = async () => {
        setBusy(true); setMessage(null); setErrors({});
        const got = await ask('POST', `/centre/follow-ups/patients/${patient}`, { title, due, who, key: key.current });
        setBusy(false);
        if (got.ok) { key.current = newKey(); onDone(title, due, people.find((p) => p.id === who)?.name ?? ''); } else { setErrors(got.errors); setMessage(Object.keys(got.errors).length ? null : got.message); }
    };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); void send(); }}>
            <Notice message={message} />
            <Field label="What has to be done?" htmlFor="todo" error={errors.title}><input id="todo" maxLength={200} autoComplete="off" value={title} placeholder="For example: call about the blood pressure" onChange={(e) => { setTitle(e.target.value); setErrors({}); }} /></Field>
            <div><div role="group" aria-label="Quick days" className="mb-2 flex flex-wrap gap-2">{quickDays(today).map(([d, w]) => <button key={d} type="button" aria-pressed={due === d} className={chip(due === d)} onClick={() => { setDue(d); setErrors({}); }}>{w}</button>)}</div>
                <Field label="Until which day?" htmlFor="todo-day" error={errors.due}><input id="todo-day" type="date" min={today} value={due} onChange={(e) => { setDue(e.target.value); setErrors({}); }} /></Field></div>
            <Field label="Who does it?" htmlFor="todo-who" error={errors.who}><select id="todo-who" value={who} onChange={(e) => setWho(e.target.value)}>{people.map((p) => <option key={p.id} value={p.id}>{p.id === me ? `${p.name} (you)` : p.name}</option>)}</select></Field>
            <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={busy}>Put it on the list</Button>
        </form>
    );
}

const late = (n: number) => `${n} ${n === 1 ? 'day' : 'days'} late`;

/** One thing to do, with what is possible now. */
export function FollowItem({ r, people, today, name = true }: { r: FollowRow; people: Person[]; today: string; /** Off on the page of this patient. */ name?: boolean }) {
    const [open, setOpen] = useState<'' | 'done' | 'move' | 'hand'>('');
    const form = useForm({ words: '', due: '', who: '' });
    const send = (path: string) => form.post(`/centre/follow-ups/${r.id}/${path}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setOpen(''); form.reset(); } } });
    const words = (label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`w-${r.id}`} error={form.errors.words}><input id={`w-${r.id}`} maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>;
    const about = `${r.title}, ${r.patient}`;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${r.late > 0 ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{r.title}</b>{name && <p className="break-words">{r.patient}, file {r.file}</p>}<p className="text-mute break-words">{r.mine ? 'You' : r.who}, until {day(r.due)}{r.by !== r.who && `. From ${r.by}`}</p>{r.booked && <p className="font-semibold">Has a visit on {day(r.booked)}</p>}</div>{r.late > 0 ? <Pill area="support" icon={Clock}>{late(r.late)}</Pill> : r.due === today && <Pill area="day">Today</Pill>}</div>
            {open === '' ? (
                <div className="mt-2.5 flex flex-wrap gap-2">
                    <Button icon={Check} className={small} aria-label={`Done: ${about}`} onClick={() => setOpen('done')}>Done</Button>
                    <Button quiet icon={CalendarClock} className={small} aria-label={`Another day: ${about}`} onClick={() => setOpen('move')}>Another day</Button>
                    <Button quiet icon={UserRoundCheck} className={small} aria-label={`Give it away: ${about}`} onClick={() => setOpen('hand')}>Give it away</Button>
                    {name && <Button quiet className={small} aria-label={`Open the story of ${r.patient}`} onClick={() => router.visit(`/centre/patients/${r.patientId}/story`)}>Story</Button>}
                    {r.workId && <Button quiet className={small} aria-label={`Open the result: ${about}`} onClick={() => router.visit(`/centre/tests/results/${r.workId}`)}>Result</Button>}
                    {name && r.phone && <a href={`tel:${r.phone}`} className="inline-flex min-h-11 items-center px-1 font-semibold underline underline-offset-4">{r.phone}</a>}
                </div>
            ) : (
                <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); send(open); }}>
                    {open === 'done' && words('How did it go?', 'if you want')}
                    {open === 'move' && <><Field label="New day" htmlFor={`d-${r.id}`} error={form.errors.due}><input id={`d-${r.id}`} type="date" min={todayHere()} value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors(); }} /></Field>{words('Why?')}</>}
                    {open === 'hand' && <Field label="Who does it now?" htmlFor={`p-${r.id}`} error={form.errors.who}><select id={`p-${r.id}`} value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{people.filter((p) => p.id !== r.whoId).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>}
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>{open === 'done' ? 'It is done' : open === 'move' ? 'Move it' : 'Give it away'}</Button><Button quiet onClick={() => { setOpen(''); form.clearErrors(); }}>Back</Button></div>
                </form>
            )}
            {r.lines.length > 1 && <details className="mt-2"><summary className="min-h-11 cursor-pointer py-2 font-semibold">What happened</summary><ul className="grid gap-1.5">{r.lines.map((l) => <li key={l.id} className="break-words">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul></details>}
        </li>
    );
}

/** To whom a result that cannot wait went, one after the other. */
export const HandLines = ({ hands }: { hands: { name: string; why: string; at: string }[] }) => <ol className="grid gap-1.5" aria-label="Who had it">{hands.map((h, i) => <li key={i} className="break-words"><b>{h.name}</b>{i === hands.length - 1 && ' has it now'}<span className="block text-mute">{when(h.at)}. {h.why}</span></li>)}</ol>;
