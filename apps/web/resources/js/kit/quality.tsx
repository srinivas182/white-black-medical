import { type Colleague, type QualityTask } from '@bwm/domain/quality';
import { useForm } from '@inertiajs/react';
import { Camera, Check, CircleAlert, ClipboardList, Clock, Eye, ThumbsDown, ThumbsUp, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ClearTick, Marks, PhotoPick } from './checks';
import { day } from './money';
import { small, taken, WordsForm } from './special';
import { Button, Field, Pill } from './ui';

const keyOf = () => crypto.randomUUID();

/** A change without a person and a day does not happen. */
export function TaskForm({ team, about, onDone, start = '', photo, to = '/centre/quality/tasks', step }: { /** Another page gives it. */ to?: string; step?: string; team: Colleague[]; about?: { about: 'incident' | 'round' | 'alarm' | 'risk'; of: string; line?: string }; onDone: () => void; start?: string; /** Can a photo be asked for? */ photo?: boolean }) {
    const form = useForm({ key: keyOf(), title: start, who: '', due: '', photo: false, ...about, ...(step === undefined ? {} : { step }) });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post(to, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="sm:col-span-2"><Field label="What has to change?" htmlFor="t-title" error={e.title}><input id="t-title" autoComplete="off" maxLength={300} value={form.data.title} onChange={(ev) => { form.setData('title', ev.target.value); form.clearErrors('title'); }} /></Field></div>
            <Field label="Who does it?" htmlFor="t-who" error={e.who}><select id="t-who" value={form.data.who} onChange={(ev) => { form.setData('who', ev.target.value); form.clearErrors('who'); }}><option value="">Choose</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Field label="Until" htmlFor="t-due" error={e.due}><input id="t-due" type="date" value={form.data.due} onChange={(ev) => { form.setData('due', ev.target.value); form.clearErrors('due'); }} /></Field>
            {photo && <label className="flex min-h-11 cursor-pointer items-center gap-3 sm:col-span-2"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={form.data.photo} onChange={(ev) => form.setData('photo', ev.target.checked)} />Only done with a photo</label>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={ClipboardList} disabled={form.processing}>Give the task</Button></div>
        </form>
    );
}

const abouts = { incident: 'From a report', infection: 'From infections', round: 'From a walk', risk: 'From a risk', practice: 'From a practised failure', pilot: 'From the pilot of a ward', '': 'For quality' } as const;

/** What was done, and a photo of how it is now. */
function DoneForm({ task: t, photos, onDone }: { task: QualityTask; photos: boolean; onDone: () => void }) {
    const form = useForm<{ note: string; picture: File | null; clear: boolean }>({ note: '', picture: null, clear: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/quality/tasks/${t.id}/done`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What did you do?" htmlFor="d-note" error={form.errors.note}><input id="d-note" maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => { form.setData('note', e.target.value); form.clearErrors('note'); }} /></Field>
            {(photos || t.photo) && <><p className="font-semibold">{t.photo ? 'A photo of how it is now' : 'A photo of how it is now, if it helps'}</p><PhotoPick id={`d-photo-${t.id}`} about={t.title} error={form.errors.picture} onPick={(f) => { form.setData('picture', f); form.clearErrors('picture'); }} /></>}
            {form.data.picture && <ClearTick on={form.data.clear} error={form.errors.clear} onPick={(on) => { form.setData('clear', on); form.clearErrors('clear'); }} />}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>It is done</Button></div>
        </form>
    );
}

export function TaskList({ tasks, lead, empty, photos = false }: { tasks: QualityTask[]; lead: boolean; empty: string; photos?: boolean }) {
    const [open, setOpen] = useState('');
    if (!tasks.length) return <p>{empty}</p>;
    return (
        <ul className="grid gap-3">{tasks.map((t) => (
            <li key={t.id} data-testid="task" className={`rounded-2xl border-[1.5px] p-3.5 ${t.late ? 'border-bad' : 'border-line'}`}>
                <div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{t.title}</b>{t.look === 'wait' ? <Pill area="centres" icon={Eye}>Somebody else looks</Pill> : t.look === 'back' && !t.done ? <Pill area="store" icon={Undo2}>Not yet fine</Pill> : t.ask ? <Pill area="day" icon={CircleAlert}>Did it help?</Pill> : t.helped === false ? <Pill area="support" icon={ThumbsDown}>Did not help</Pill> : t.done ? <Pill area="money" icon={Check}>{t.helped ? 'It helped' : 'Done'}</Pill> : t.late ? <Pill area="support" icon={Clock}>Late</Pill> : <Pill area="setup">Open</Pill>}</div>
                <p className="mt-1 text-mute break-words">{t.done ? `Done by ${t.done.by}: ${t.done.note}` : `${t.mine ? 'You' : t.who}, until ${day(t.due)}. ${abouts[t.about]}, given by ${t.from}`}</p>
                <Marks marks={t.marks} about={t.title} lead={lead} />
                {t.lines.length > 1 && <details className="mt-1"><summary className="min-h-11 cursor-pointer py-2.5 font-semibold">What happened</summary><ul className="grid list-inside list-disc gap-0.5">{t.lines.map((l, i) => <li key={i} className="break-words">{l}</li>)}</ul></details>}
                {t.photo && !t.done && <p className="mt-1 flex items-center gap-1.5 font-semibold"><Camera size={18} aria-hidden />Done only with a photo</p>}
                {t.mayLook && (open === `no-${t.id}` ? <WordsForm path={`/centre/quality/tasks/${t.id}/judge`} name="words" more={{ fine: false }} label="What is still missing?" button="Send it back" onDone={() => setOpen('')} /> : <div className="mt-2.5 flex flex-wrap gap-2 max-sm:*:flex-auto"><Button className={small} icon={Check} aria-label={`It is fine: ${t.title}`} onClick={() => router.post(`/centre/quality/tasks/${t.id}/judge`, { fine: true }, { preserveScroll: true })}>It is fine</Button><Button quiet className={small} icon={Undo2} aria-label={`Not yet: ${t.title}`} onClick={() => setOpen(`no-${t.id}`)}>Not yet</Button></div>)}
                {t.ask && lead && <div className="mt-2.5 flex flex-wrap gap-2 max-sm:*:flex-auto"><Button quiet className={small} icon={ThumbsUp} aria-label={`It helped: ${t.title}`} onClick={() => router.post(`/centre/quality/tasks/${t.id}/helped`, { yes: true }, { preserveScroll: true })}>It helped</Button><Button quiet className={small} icon={ThumbsDown} aria-label={`It did not help: ${t.title}`} onClick={() => router.post(`/centre/quality/tasks/${t.id}/helped`, { yes: false }, { preserveScroll: true })}>It did not</Button></div>}
                {!t.done && (t.mine || lead) && (open === t.id ? <DoneForm task={t} photos={photos} onDone={() => setOpen('')} /> : <Button quiet={!t.mine} icon={Check} className={`${small} mt-2.5`} aria-label={`Done: ${t.title}`} onClick={() => setOpen(t.id)}>Done</Button>)}
            </li>
        ))}</ul>
    );
}
