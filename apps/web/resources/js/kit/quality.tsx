import { type Colleague, type QualityTask } from '@bwm/domain/quality';
import { useForm } from '@inertiajs/react';
import { Check, CircleAlert, ClipboardList, Clock, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { day } from './money';
import { small, taken, WordsForm } from './special';
import { Button, Field, Pill } from './ui';

const keyOf = () => crypto.randomUUID();

/** A change without a person and a day does not happen. */
export function TaskForm({ team, about, onDone, start = '' }: { team: Colleague[]; about?: { about: 'incident' | 'round' | 'alarm'; of: string }; onDone: () => void; start?: string }) {
    const form = useForm({ key: keyOf(), title: start, who: '', due: '', ...about });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/quality/tasks', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="sm:col-span-2"><Field label="What has to change?" htmlFor="t-title" error={e.title}><input id="t-title" autoComplete="off" maxLength={300} value={form.data.title} onChange={(ev) => { form.setData('title', ev.target.value); form.clearErrors('title'); }} /></Field></div>
            <Field label="Who does it?" htmlFor="t-who" error={e.who}><select id="t-who" value={form.data.who} onChange={(ev) => { form.setData('who', ev.target.value); form.clearErrors('who'); }}><option value="">Choose</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Field label="Until" htmlFor="t-due" error={e.due}><input id="t-due" type="date" value={form.data.due} onChange={(ev) => { form.setData('due', ev.target.value); form.clearErrors('due'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={ClipboardList} disabled={form.processing}>Give the task</Button></div>
        </form>
    );
}

const abouts = { incident: 'From a report', infection: 'From infections', round: 'From a round', '': 'For quality' } as const;

export function TaskList({ tasks, lead, empty }: { tasks: QualityTask[]; lead: boolean; empty: string }) {
    const [open, setOpen] = useState('');
    if (!tasks.length) return <p>{empty}</p>;
    return (
        <ul className="grid gap-3">{tasks.map((t) => (
            <li key={t.id} data-testid="task" className={`rounded-2xl border-[1.5px] p-3.5 ${t.late ? 'border-bad' : 'border-line'}`}>
                <div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{t.title}</b>{t.ask ? <Pill area="day" icon={CircleAlert}>Did it help?</Pill> : t.helped === false ? <Pill area="support" icon={ThumbsDown}>Did not help</Pill> : t.done ? <Pill area="money" icon={Check}>{t.helped ? 'It helped' : 'Done'}</Pill> : t.late ? <Pill area="support" icon={Clock}>Late</Pill> : <Pill area="setup">Open</Pill>}</div>
                <p className="mt-1 text-mute break-words">{t.done ? `Done by ${t.done.by}: ${t.done.note}` : `${t.mine ? 'You' : t.who}, until ${day(t.due)}. ${abouts[t.about]}, given by ${t.from}`}</p>
                {t.ask && lead && <div className="mt-2.5 flex flex-wrap gap-2 max-sm:*:flex-auto"><Button quiet className={small} icon={ThumbsUp} aria-label={`It helped: ${t.title}`} onClick={() => router.post(`/centre/quality/tasks/${t.id}/helped`, { yes: true }, { preserveScroll: true })}>It helped</Button><Button quiet className={small} icon={ThumbsDown} aria-label={`It did not help: ${t.title}`} onClick={() => router.post(`/centre/quality/tasks/${t.id}/helped`, { yes: false }, { preserveScroll: true })}>It did not</Button></div>}
                {!t.done && (t.mine || lead) && (open === t.id ? <WordsForm path={`/centre/quality/tasks/${t.id}/done`} name="note" label="What did you do?" button="It is done" onDone={() => setOpen('')} /> : <Button quiet={!t.mine} icon={Check} className={`${small} mt-2.5`} aria-label={`Done: ${t.title}`} onClick={() => setOpen(t.id)}>Done</Button>)}
            </li>
        ))}</ul>
    );
}
