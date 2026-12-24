import { router, useForm } from '@inertiajs/react';
import { Check, DoorOpen, Pencil, Plane, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field } from '@/kit/ui';

interface Person { id: string; name: string; hours: { weekday: number; starts: string; ends: string }[]; away: { id: string; first: string; last: string }[] }
interface Day { weekday: number; on: boolean; starts: string; ends: string; break_from: string; break_to: string }
const names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

const toDays = (p: Person): Day[] => names.map((_, i) => {
    const rows = p.hours.filter((h) => h.weekday === i + 1);
    return { weekday: i + 1, on: rows.length > 0, starts: rows[0]?.starts ?? '08:00', ends: rows.at(-1)?.ends ?? '17:00', break_from: rows.length > 1 ? rows[0]!.ends : '', break_to: rows.length > 1 ? rows[1]!.starts : '' };
});
/** Monday to Friday 08:00 to 17:00, said once instead of five times. */
const summary = (p: Person): string[] => {
    const says = names.map((_, i) => p.hours.filter((h) => h.weekday === i + 1).map((h) => `${h.starts} to ${h.ends}`).join(', '));
    const out: string[] = [];
    for (let i = 0; i < 7;) {
        let j = i;
        while (j + 1 < 7 && says[j + 1] === says[i]) j++;
        if (says[i]) out.push(`${names[i]}${j > i ? ` to ${names[j]}` : ''}: ${says[i]}`);
        i = j + 1;
    }
    return out;
};

function Hours({ person, onDone }: { person: Person; onDone: () => void }) {
    const form = useForm({ days: toDays(person).some((d) => d.on) ? toDays(person) : toDays(person).map((d) => ({ ...d, on: d.weekday < 6 })) });
    const set = (i: number, change: Partial<Day>) => form.setData('days', form.data.days.map((d, k) => (k === i ? { ...d, ...change } : d)));
    const save = () => {
        form.transform((f) => ({ days: f.days.filter((d) => d.on).map(({ on: _, ...d }) => ({ ...d, break_from: d.break_from || null, break_to: d.break_to || null })) }) as unknown as typeof f);
        form.put(`/centre/diary/plan/${person.id}`, { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } });
    };
    const problem = Object.values(form.errors)[0];
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); save(); }} className="grid gap-3">
            {form.data.days.map((d, i) => (
                <fieldset key={d.weekday} className={`rounded-2xl border-[1.5px] p-3 ${d.on ? 'border-k-light' : 'border-line'}`}>
                    <legend className="sr-only">{names[i]}</legend>
                    <label className="flex min-h-11 items-center gap-3 font-head text-lg"><input type="checkbox" checked={d.on} onChange={(e) => set(i, { on: e.target.checked })} className="!min-h-6 !w-6 shrink-0 accent-k" />{names[i]}</label>
                    {d.on && <div className="mt-2 grid grid-cols-2 gap-2.5">{([['starts', 'From'], ['ends', 'To'], ['break_from', 'Break from'], ['break_to', 'Break to']] as const).map(([k, label]) => <div key={k}><label htmlFor={`${k}-${i}`}>{label}</label><input id={`${k}-${i}`} type="time" step={300} value={d[k]} onChange={(e) => set(i, { [k]: e.target.value })} className="mt-1 !px-2.5" /></div>)}</div>}
                    {i === 0 && d.on && <Button quiet className="mt-3 w-full" onClick={() => form.setData('days', form.data.days.map((o) => ({ ...d, weekday: o.weekday, on: o.on })))}>Same times for all days</Button>}
                </fieldset>
            ))}
            {problem && <p role="alert" className="font-semibold text-bad">{problem}</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1 sm:flex-none" disabled={form.processing}>Save the hours</Button></div>
        </form>
    );
}

function Away({ person, onDone }: { person: Person; onDone: () => void }) {
    const form = useForm({ first: '', last: '' });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/centre/diary/plan/${person.id}/away`, { preserveScroll: true, onSuccess: onDone }); }} className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5">
            <div className="grid gap-3 sm:grid-cols-2"><Field label="First day" htmlFor={`first-${person.id}`} error={form.errors.first}><input id={`first-${person.id}`} type="date" value={form.data.first} onChange={(e) => form.setData((d) => ({ first: e.target.value, last: d.last || e.target.value }))} /></Field><Field label="Last day" htmlFor={`last-${person.id}`} error={form.errors.last}><input id={`last-${person.id}`} type="date" value={form.data.last} onChange={(e) => form.setData('last', e.target.value)} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Save days away</Button></div>
        </form>
    );
}

export default function DiaryPlan({ people, rooms, ...frame }: CentreFrame & { people: Person[]; rooms: { id: string; name: string }[] }) {
    const [open, setOpen] = useState<string | null>(null);
    const [away, setAway] = useState<string | null>(null);
    const room = useForm({ name: '' });
    const ready = people.filter((p) => p.hours.length > 0).length;
    return (
        <CentreShell at="diary" title="Hours and rooms" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{people.length === 0 ? 'Invite a doctor or nurse first' : `${ready} of ${people.length} have working hours`}</h2><p className="mt-1 text-lg">Only times inside these hours can be booked.</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/diary')}>Diary</Button>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {people.map((p) => (
                    <Card key={p.id} title={p.name}>
                        {open === p.id ? <Hours person={p} onDone={() => setOpen(null)} /> : (
                            <>
                                {p.hours.length === 0 ? <p>No hours yet, so nobody can book.</p> : <ul className="grid gap-1">{summary(p).map((s) => <li key={s}>{s}</li>)}</ul>}
                                {p.away.length > 0 && <ul className="mt-3 grid gap-2">{p.away.map((a) => <li key={a.id} className="flex items-center justify-between gap-3 rounded-2xl bg-[#fff1cf] py-1 pr-1 pl-3.5"><span>Away {day(a.first)}{a.last !== a.first && ` to ${day(a.last)}`}</span><button type="button" aria-label={`Take back days away of ${p.name}`} onClick={() => router.delete(`/centre/diary/away/${a.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-xl"><X size={20} aria-hidden /></button></li>)}</ul>}
                                {away === p.id ? <Away person={p} onDone={() => setAway(null)} /> : <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className="flex-1" onClick={() => setOpen(p.id)} aria-label={`Change hours of ${p.name}`}>Hours</Button><Button quiet icon={Plane} className="flex-1" onClick={() => setAway(p.id)} aria-label={`Days away of ${p.name}`}>Days away</Button></div>}
                            </>
                        )}
                    </Card>
                ))}
                <Card title="Rooms" note="Optional. A room cannot be booked twice at the same time.">
                    <ul className="grid gap-2">{rooms.map((r) => <li key={r.id} className="flex items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line py-1 pr-1 pl-3.5"><span className="flex items-center gap-2 font-semibold"><DoorOpen size={20} aria-hidden />{r.name}</span><button type="button" aria-label={`Take off ${r.name}`} onClick={() => router.delete(`/centre/diary/rooms/${r.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-xl"><X size={20} aria-hidden /></button></li>)}</ul>
                    <form noValidate onSubmit={(e) => { e.preventDefault(); room.post('/centre/diary/rooms', { preserveScroll: true, onSuccess: () => room.reset() }); }} className="mt-3 flex items-end gap-2.5"><div className="flex-1"><Field label="New room" htmlFor="room-name" error={room.errors.name}><input id="room-name" value={room.data.name} onChange={(e) => room.setData('name', e.target.value)} placeholder="For example: Room 3" /></Field></div><Button type="submit" icon={Plus} disabled={room.processing}>Add</Button></form>
                </Card>
            </div>
        </CentreShell>
    );
}
