import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { day } from '@/kit/money';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

export interface DiedCard { day: string | null; by: string; at: string; mayUndo: boolean }

function Tell({ id, name, birthDate, onDone }: { id: string; name: string; birthDate: string; onDone: () => void }) {
    const form = useForm({ told: '', day: '', sure: false as boolean });
    return (
        <Card area="setup" title="This patient has died" note="Nothing goes out after it, and the family is not written to" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${id}/died`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Who told you?" htmlFor="d-told" error={form.errors.told}><input id="d-told" maxLength={200} autoComplete="off" value={form.data.told} onChange={(e) => { form.setData('told', e.target.value); form.clearErrors(); }} /></Field><Field label="On which day?" unit="can stay empty" htmlFor="d-day" error={form.errors.day}><input id="d-day" type="date" value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field></div>
            <Tick on={form.data.sure} onFlip={() => { form.setData('sure', !form.data.sure); form.clearErrors(); }}>It is {name}, born {day(birthDate)}</Tick>{wrong(form.errors.sure)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form></Card>
    );
}

function Mistake({ id, onDone }: { id: string; onDone: () => void }) {
    const form = useForm({ why: '' });
    return <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${id}/died/mistake`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}><Field label="How did the mistake happen?" htmlFor="d-why" error={form.errors.why}><input id="d-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Take it back</Button></div></form>;
}

/** Quiet, without a colour that shouts. */
export function HasDied({ id, name, birthDate, died, may }: { id: string; name: string; birthDate: string; died: DiedCard | null; may: boolean }) {
    const [open, setOpen] = useState(false);
    if (died) return (
        <section role="note" className="mt-4 rounded-3xl border-2 border-ink bg-white p-4"><p><b className="block font-head text-lg">This patient has died{died.day && `, ${day(died.day)}`}</b>Written by {died.by}, {day(died.at.slice(0, 10))}. Nothing is sent to this phone. Bills: talk with the family first.</p>
            {may && died.mayUndo && (open ? <Mistake id={id} onDone={() => setOpen(false)} /> : <Button quiet className={`${small} mt-3`} onClick={() => setOpen(true)}>It was a mistake</Button>)}{may && !died.mayUndo && <Button quiet className={`${small} mt-3`} onClick={() => router.visit('/centre/beds')}>It stands in a stay in hospital</Button>}</section>
    );
    return open ? <Tell id={id} name={name} birthDate={birthDate} onDone={() => setOpen(false)} /> : <Button quiet className={`${small} mt-4`} onClick={() => setOpen(true)}>This patient has died</Button>;
}
