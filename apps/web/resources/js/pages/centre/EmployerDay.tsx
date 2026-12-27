import type { DayPage, DaySeat } from '@bwm/domain/employers';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, FilePenLine, FolderOpen, Undo2, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { dayText, GiveTimes, taking } from '@/kit/employers';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function FileForm({ worker, onBack }: { worker: string; onBack: () => void }) {
    const form = useForm({ number: '', birth: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/employers/people/${worker}/file`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onBack(); } }); }}>
            <p className="sm:col-span-2">Look at the ID. Is there no file yet? <a href="/centre/patients/new" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Register the person first</a></p>
            <Field label="Number of the file" htmlFor="f-number" error={form.errors.number}><input id="f-number" inputMode="numeric" autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field>
            <Field label="Birth date" unit="from the ID" htmlFor="f-birth" error={form.errors.birth}><input id="f-birth" type="date" value={form.data.birth} onChange={(e) => { form.setData('birth', e.target.value); form.clearErrors('birth'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onBack}>Back</Button><Button type="submit" disabled={form.processing}>This is the file</Button></div>
        </form>
    );
}

function Seat({ s, may, over }: { s: DaySeat; may: DayPage['may']; over: boolean }) {
    const [file, setFile] = useState(false);
    const mark = (state: 'came' | 'missed' | 'booked') => router.post(`/centre/employers/seats/${s.id}`, { state }, { preserveScroll: true });
    return (
        <li aria-label={s.worker.name} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-3"><b className="num w-16 text-xl">{s.at}</b><div className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{s.worker.name}</b><span className="block text-mute">{s.worker.job}{s.worker.number && `, ${s.worker.number}`}</span>{s.file && <span className="block">File {s.file.number}{s.file.name !== s.worker.name && `, ${s.file.name}`}</span>}</div>
            <div className="flex flex-wrap items-center gap-2">
                {s.state === 'booked' && may.desk && !over && <><Button icon={Check} className={small} aria-label={`${s.worker.name} is here`} onClick={() => mark('came')}>Is here</Button><Button quiet icon={X} className={small} aria-label={`${s.worker.name} did not come`} onClick={() => mark('missed')}>Did not come</Button></>}
                {s.state !== 'booked' && <Pill area={s.state === 'came' ? 'money' : 'support'}>{s.state === 'came' ? 'Came' : 'Did not come'}</Pill>}
                {s.state === 'came' && !s.file && may.desk && !file && <Button icon={FolderOpen} className={small} aria-label={`Whose file is it, ${s.worker.name}`} onClick={() => setFile(true)}>Find the file</Button>}
                {s.paper ? <Button quiet className={small} aria-label={`Open the paper of ${s.worker.name}`} onClick={() => router.visit(`/centre/employers/people/${s.worker.id}`)}>{s.paper.yes ? 'Employer can see it' : 'Signed, no yes yet'}</Button> : s.state === 'came' && s.file && (may.sign ? <Button icon={FilePenLine} className={small} aria-label={`Write the paper of ${s.worker.name}`} onClick={() => router.visit(`/centre/employers/people/${s.worker.id}`)}>Write the paper</Button> : <span className="text-mute">Waits for the doctor</span>)}
                {s.state !== 'booked' && may.desk && !s.billed && !s.paper && <Button quiet icon={Undo2} className={small} aria-label={`Undo ${s.worker.name}`} onClick={() => mark('booked')}>Undo</Button>}
            </div></div>{file && <FileForm worker={s.worker.id} onBack={() => setFile(false)} />}</li>
    );
}

/** The list of one day: who is here, whose file, and who needs a paper. */
export default function EmployerDay({ day: d, ...frame }: CentreFrame & { day: DayPage }) {
    const [close, setClose] = useState(false);
    const left = d.seats.filter((s) => s.state === 'booked').length;
    const early = d.day > d.today;
    const open = d.state === 'open' && d.on && d.day >= d.today;
    const manage = d.may.desk || d.may.keep;
    return (
        <CentreShell at="employers" title="Day for a group" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/employers/${d.employerId}`)}>{d.employer}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{d.state === 'off' ? 'This day does not take place' : early ? `${d.booked} ${d.booked === 1 ? 'person comes' : 'people come'}` : left ? `${left} still to come` : d.seats.length ? 'Everybody is marked' : 'Nobody has a time yet'}</h2><p className="mt-1 text-lg break-words">{d.employer}. {dayText(d)}. {d.what}</p><p className="mt-1">{taking(d)}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="Times" note={early ? 'On the day you mark here who comes' : 'Look at the ID of each person'}>{d.seats.length ? <ul className="grid gap-2.5">{d.seats.map((s) => <Seat key={s.id} s={s} may={d.may} over={early} />)}</ul> : <p>Nobody has a time yet.</p>}</Card>
                <div className="grid gap-4">{open && manage && <Card title="Give more people a time" note={`${d.free.length ? `Free from ${d.free[0]}` : 'This day is full'}`}>{d.free.length ? <GiveTimes path={`/centre/employers/days/${d.id}/people`} people={d.others} places={d.room - d.seats.length} /> : <p className="flex items-center gap-2"><UserPlus aria-hidden />Make another day for the others.</p>}</Card>}
                    {open && manage && d.came === 0 && <Card title="It does not take place">{close ? <><p className="mb-3">Whoever has a time and a phone number gets a message. This cannot be undone.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setClose(false)}>Back</Button><Button onClick={() => router.post(`/centre/employers/days/${d.id}/close`)}>Cancel the day</Button></div></> : <Button quiet className={small} onClick={() => setClose(true)}>Cancel this day</Button>}</Card>}</div>
            </div>
        </CentreShell>
    );
}
