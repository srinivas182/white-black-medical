import { newKey } from '@bwm/domain/bill';
import { addDays } from '@bwm/domain/visit';
import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, Hourglass } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { DayStrip } from '@/kit/DayStrip';
import { day as dayText } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field } from '@/kit/ui';
import type { VisitLine } from '@/kit/VisitList';

interface Named { id: string; name: string }
interface Props extends CentreFrame {
    patient: Named & { number: number; reminders: string | null }; people: Named[]; services: (Named & { minutes: number })[]; rooms: Named[]; hasHours: boolean;
    service: string | null; person: string | null; days: { day: string; name: string; number: string; free: number }[]; times: Record<string, { time: string; people: string[] }[]>;
    /** Opened during a phone call. Then nothing is asked about why somebody comes. */ call?: string;
    visit: (VisitLine & { serviceId: string; roomId: string | null; reason: string | null }) | null;
}

const chip = (on: boolean) => `inline-flex min-h-12 items-center rounded-full border-2 px-4 text-left font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;

/** Stands inside the booking form, so it is not a form of its own. */
function WaitForm({ patient, service, person, first, onBack }: { patient: Named; service: string; person: string | null; first: string; onBack: () => void }) {
    const form = useForm({ service, person, until: addDays(first, 14), part: 'any' });
    return (
        <div className="grid gap-4">
            <Field label="Wait until" htmlFor="until" error={form.errors.until}><input id="until" type="date" min={first} value={form.data.until} onChange={(e) => form.setData('until', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2" role="group" aria-label="Which part of the day?">{([['any', 'Any time'], ['morning', 'Morning'], ['afternoon', 'Afternoon']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={form.data.part === k} onClick={() => form.setData('part', k)} className={chip(form.data.part === k)}>{t}</button>)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button icon={Hourglass} className="flex-1" disabled={form.processing} onClick={() => form.post(`/centre/patients/${patient.id}/wait`)}>Put on the waiting list</Button></div>
        </div>
    );
}

export default function BookVisit({ patient, people, services, rooms, hasHours, service, person, days, times, visit, call, ...frame }: Props) {
    const back = call ? `/centre/calls/${call}` : visit ? `/centre/visits/${visit.id}` : `/centre/patients/${patient.id}`;
    const here = call ? `${back}/visit${visit ? `s/${visit.id}` : ''}` : visit ? `/centre/visits/${visit.id}/move` : `/centre/patients/${patient.id}/visit`;
    const firstOpen = days.find((d) => d.free > 0)?.day ?? days[0]?.day ?? '';
    const [picked, setPicked] = useState('');
    const day = days.some((d) => d.day === picked) ? picked : firstOpen;
    const [slot, setSlot] = useState<{ time: string; person: string } | null>(null);
    const [waiting, setWaiting] = useState(false);
    const form = useForm({ key: newKey(), room: visit?.roomId ?? '', reason: visit?.reason ?? '', why: '' });
    const load = (change: { service?: string; person?: string; day?: string }) => {
        setSlot(null);
        router.get(here, { service: change.service ?? service ?? '', person: change.person ?? person ?? '', ...(change.day && { day: change.day }) }, { preserveState: true, preserveScroll: true, replace: true, only: ['service', 'person', 'days', 'times'] });
    };
    const name = (id: string) => people.find((p) => p.id === id)?.name ?? '';
    const save = (e: FormEvent) => {
        e.preventDefault();
        if (!slot || !service) return;
        form.transform((d) => ({ ...d, service, person: slot.person, day, time: slot.time }));
        // After a stop the page comes back with the times that are free now.
        const after = { preserveState: true, onSuccess: () => setSlot(null) };
        if (visit) form.put(call ? here : `/centre/visits/${visit.id}`, after); else form.post(here, after);
    };
    const open = times[day] ?? [];

    return (
        <CentreShell at={call ? 'calls' : 'diary'} title={visit ? 'Move a visit' : 'Book a visit'} frame={frame}>
            {!hasHours && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4">No working hours are set yet, so no time is free. The owner or practice manager sets them under Diary, Hours and rooms.</p>}
            <form onSubmit={save} noValidate className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title={patient.name} note={visit ? `Now ${dayText(visit.day)} at ${visit.time} with ${visit.person}` : (call ? 'On the phone' : `File ${patient.number}`)} className="lg:p-7">
                    <div className="grid gap-5">
                        <fieldset><legend className="mb-2 font-semibold">What for?</legend><div className="flex flex-wrap gap-2">{services.map((s) => <button key={s.id} type="button" aria-pressed={service === s.id} onClick={() => load({ service: s.id, day })} className={chip(service === s.id)}>{s.name}, {s.minutes} min</button>)}</div>{services.length === 0 && <p>No services yet. The owner adds them under Prices.</p>}</fieldset>
                        {people.length > 1 && <fieldset><legend className="mb-2 font-semibold">With whom?</legend><div className="flex flex-wrap gap-2"><button type="button" aria-pressed={!person} onClick={() => load({ person: '', day })} className={chip(!person)}>Who is free first</button>{people.map((p) => <button key={p.id} type="button" aria-pressed={person === p.id} onClick={() => load({ person: p.id, day })} className={chip(person === p.id)}>{p.name}</button>)}</div></fieldset>}
                        {service && (
                            <fieldset>
                                <legend className="mb-2 font-semibold">When?</legend>
                                <DayStrip wide days={days.map((d) => ({ ...d, off: d.free === 0, label: `${dayText(d.day)}, ${d.free} free` }))} on={day} before="Earlier days" after="Later days" onDay={(d) => { setPicked(d); setSlot(null); }} onWeek={(by) => load({ day: addDays(days[0]!.day, by) })} />
                                {open.length === 0 ? <p className="mt-3 rounded-2xl bg-k-tint p-4">No free time in these days. Look at later days{call ? '' : ', or use the waiting list'}.</p> : (
                                    <div className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5" role="group" aria-label="Free times">
                                        {open.map((t) => <button key={t.time} type="button" aria-pressed={slot?.time === t.time} onClick={() => setSlot({ time: t.time, person: t.people[0]! })} className={`num min-h-12 rounded-2xl border-2 text-lg ${slot?.time === t.time ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{t.time}</button>)}
                                    </div>
                                )}
                            </fieldset>
                        )}
                    </div>
                </Card>
                <div className="grid gap-4 lg:sticky lg:top-4">
                    {waiting && service ? <Card title="Waiting list" note="For an earlier time, when somebody cancels"><WaitForm patient={patient} service={service} person={person} first={days[0]!.day} onBack={() => setWaiting(false)} /></Card> : (
                        <>
                            {!call && <Card title="More" note="You can leave this empty">
                                <div className="grid gap-4">
                                    <Field label="Why does the patient come?" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
                                    {rooms.length > 0 && <Field label="Room" htmlFor="room"><select id="room" value={form.data.room} onChange={(e) => form.setData('room', e.target.value)}><option value="">Not chosen</option>{rooms.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></Field>}
                                    {visit && <Field label="Why is it moved?" htmlFor="why" error={form.errors.why}><input id="why" autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} placeholder="For example: patient asked" /></Field>}
                                </div>
                            </Card>}
                            <section className="hero rounded-3xl p-5" aria-live="polite">
                                <p className="font-head text-2xl font-bold">{slot ? `${dayText(day)}, ${slot.time}` : 'Choose a time'}</p>
                                {slot && <p className="text-lg">With {name(slot.person)}</p>}
                                <Button type="submit" icon={CalendarCheck} className="mt-3 w-full" disabled={!slot || form.processing}>{visit ? 'Move the visit' : 'Book this visit'}</Button>
                                {!call && !visit && service && <Button quiet icon={Hourglass} className="mt-2.5 w-full" onClick={() => setWaiting(true)}>Waiting list</Button>}
                                <Button quiet className="mt-2.5 w-full" onClick={() => router.visit(back)}>Back</Button>
                            </section>
                        </>
                    )}
                </div>
            </form>
        </CentreShell>
    );
}
