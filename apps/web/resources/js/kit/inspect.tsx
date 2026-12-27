import { newKey } from '@bwm/domain/bill';
import { daysWords, findingSubjects, findingWords, subjectTitle, weights, type Finding, type Weight } from '@bwm/domain/inspect';
import { useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { day } from './money';
import { Chips, small, taken } from './special';
import { Button, Field, Pill } from './ui';

const later = (iso: string, n: number) => new Date(Date.parse(`${iso}T00:00:00Z`) + n * 86_400_000).toISOString().slice(0, 10);

/** One finding. The words stay as they were written. */
export function FindingCard({ f, children }: { f: Finding; children?: ReactNode }) {
    const s = findingWords[f.state];
    return (
        <li aria-label={`Finding ${f.number}`} className={`rounded-2xl border-[1.5px] p-3.5 ${f.state === 'open' && f.days < 0 ? 'border-bad bg-[#fff5f6]' : 'border-line bg-white'}`}>
            <p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{f.number}. {subjectTitle(f.subject)}</b><Pill area={s.area}>{s.title}</Pill>{f.weight === 'now' && f.state !== 'closed' && <Pill area="support">{weights.now.title}</Pill>}</p>
            <p className="mt-1.5 text-lg break-words whitespace-pre-line">{f.words}</p>
            <p className="mt-1 text-mute">{f.byInspector ? 'Written by the inspector' : 'Typed by the centre'}. {f.state === 'open' ? `Until ${day(f.due)}, ${daysWords(f.days).toLowerCase()}` : f.doneOn ? `Repaired ${day(f.doneOn)}${f.doneOn > f.due ? `, after ${day(f.due)}` : ''}` : ''}{f.for && `. ${f.for}`}</p>
            {f.proof && f.state !== 'open' && <p className="mt-2 rounded-2xl bg-k-tint p-3 break-words"><b>What was done:</b> {f.proof}</p>}
            {children}
        </li>
    );
}

/** For the inspector and for the centre: the same questions. */
export function FindingForm({ path, today, team, onDone }: { path: string; today: string; team?: { id: string; name: string }[]; onDone: () => void }) {
    const form = useForm({ key: newKey(), subject: '', weight: 'must' as Weight, words: '', due: later(today, weights.must.days), for: '' });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, for: d.for || null } as never)); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What is it about?" options={findingSubjects} value={form.data.subject} onPick={(subject) => { form.setData('subject', subject); form.clearErrors('subject'); }} error={form.errors.subject} />
            <Field label="What is not right?" unit="no name of a patient" htmlFor="f-words" error={form.errors.words}><textarea id="f-words" rows={3} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Chips label="How bad is it?" options={(Object.keys(weights) as Weight[]).map((k) => [k, weights[k].title])} value={form.data.weight} onPick={(weight) => form.setData((d) => ({ ...d, weight, due: later(today, weights[weight].days) }))} error={form.errors.weight} />
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Repair it until" htmlFor="f-due" error={form.errors.due}><input id="f-due" type="date" min={today} value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors('due'); }} /></Field>
                {team && <Field label="Who repairs it?" htmlFor="f-for" error={form.errors.for}><select id="f-for" value={form.data.for} onChange={(e) => { form.setData('for', e.target.value); form.clearErrors('for'); }}><option value="">Later</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="max-sm:flex-1" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

/** A sentence, and one of two answers. */
export function Judge({ path, need, onDone }: { path: string; /** The centre has to say where the answer stands. */ need: boolean; onDone?: () => void }) {
    const [open, setOpen] = useState<boolean | null>(null);
    const form = useForm({ words: '' });
    const send = (fine: boolean) => { form.transform((d) => ({ ...d, fine }) as never); form.post(path, { preserveScroll: true, onSuccess: () => onDone?.() }); };
    if (open === null) return <div className="mt-3 flex flex-wrap gap-2.5"><Button className={small} onClick={() => (need ? setOpen(true) : send(true))}>It is fine</Button><Button quiet className={small} onClick={() => setOpen(false)}>Not yet</Button></div>;
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); send(open); }}>
            <Field label={open ? 'Who says so?' : 'What is still missing?'} unit={need && open ? 'for example: letter of 12 January' : undefined} htmlFor="j-words" error={form.errors.words}><input id="j-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setOpen(null)}>Back</Button><Button type="submit" className={small} disabled={form.processing}>{open ? 'It is fine' : 'Not yet'}</Button></div>
        </form>
    );
}
