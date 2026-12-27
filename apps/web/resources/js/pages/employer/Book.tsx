import type { CompanyBook, CompanyDay } from '@bwm/domain/employers';
import { router } from '@inertiajs/react';
import { CalendarDays, Plus, Trash2, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { CompanyShell, dayText, GiveTimes, ListForm, People, taking, type CompanyFrame } from '@/kit/employers';
import { small } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

function Seat({ s, d }: { s: CompanyDay['seats'][number]; d: CompanyDay }) {
    const [move, setMove] = useState(false);
    return (
        <li aria-label={s.name} className="flex flex-wrap items-center gap-2.5 border-b border-line pb-2.5 last:border-0"><b className="num w-14 text-lg">{s.at}</b><span className="min-w-32 flex-1 break-words">{s.name}</span>
            {s.state !== 'booked' ? <Pill area={s.state === 'came' ? 'money' : 'support'}>{s.state === 'came' ? 'Came' : 'Did not come'}</Pill> : !d.over && (move ? <><label className="sr-only" htmlFor={`m-${s.id}`}>New time for {s.name}</label><select id={`m-${s.id}`} className="!w-auto" defaultValue="" onChange={(e) => router.post(`/employer/seats/${s.id}/move`, { at: e.target.value }, { preserveScroll: true, onFinish: () => setMove(false) })}><option value="" disabled>New time</option>{d.free.map((t) => <option key={t}>{t}</option>)}</select><Button quiet className={small} aria-label={`Take the time of ${s.name} away`} onClick={() => router.post(`/employer/seats/${s.id}/off`, {}, { preserveScroll: true })}>Take away</Button><Button quiet className={small} onClick={() => setMove(false)}>Back</Button></> : <Button quiet className={small} aria-label={`Change the time of ${s.name}`} onClick={() => setMove(true)}>Change</Button>)}</li>
    );
}

/** The own list of people, and a time for each. */
export default function Book({ page: p, frame }: CompanyFrame & { page: CompanyBook }) {
    const [add, setAdd] = useState(p.workers.length === 0);
    const [give, setGive] = useState<string | null>(null);
    const [off, setOff] = useState<string | null>(null);
    const coming = p.days.filter((d) => !d.over);
    const before = p.days.filter((d) => d.over).reverse();
    const one = (d: CompanyDay) => { const others = p.workers.filter((w) => !d.seats.some((s) => s.workerId === w.id)); return (
        <Card key={d.id} title={dayText(d)} note={`${d.what}. ${taking(d)}`}>
            {give === d.id ? <><GiveTimes path={`/employer/days/${d.id}/people`} people={others} places={d.room - d.seats.length} onDone={() => setGive(null)} /><Button quiet className="mt-3" onClick={() => setGive(null)}>Back</Button></> : <>{d.seats.length > 0 && <ul className="grid gap-2.5">{d.seats.map((s) => <Seat key={s.id} s={s} d={d} />)}</ul>}
                {!d.over && (d.free.length ? others.length > 0 && <Button icon={CalendarDays} className="mt-3 min-h-14 max-sm:w-full" onClick={() => setGive(d.id)}>Give people a time</Button> : <p className="mt-3">This day is full. Ask {frame.centre} for another one.</p>)}</>}
        </Card>); };
    return (
        <CompanyShell at="book" title="Book" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{coming.length ? `${coming.length} ${coming.length === 1 ? 'day' : 'days'} to fill` : 'No day is planned'}</h2><p className="mt-1 text-lg">{frame.centre} opens the days. You choose who comes, and each one gets the next free time. Everybody with a phone number gets a message.</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
                <div className="grid min-w-0 gap-4">{coming.map(one)}{before.length > 0 && <details className="rounded-3xl border-[1.5px] border-line p-4"><summary className="flex min-h-11 cursor-pointer items-center font-head text-lg font-bold">Days before, {before.length}</summary><div className="mt-3 grid gap-4">{before.map(one)}</div></details>}</div>
                <Card title={`${p.workers.length} ${p.workers.length === 1 ? 'person' : 'people'} in your list`} action={!add ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdd(true)}>Add</Button> : undefined}>{add && <div className="mb-4"><ListForm path="/employer/people" onDone={() => setAdd(false)} /></div>}
                    <People rows={p.workers} note={(w) => (w.phone ? '' : 'no phone, tell the time yourself')} action={(w) => (off === w.id ? <span className="flex flex-wrap justify-end gap-2"><Button quiet className={small} onClick={() => setOff(null)}>Back</Button><Button className={small} aria-label={`Yes, take ${w.name} off the list`} onClick={() => router.post(`/employer/people/${w.id}/off`, {}, { preserveScroll: true })}>Yes, take off</Button></span> : <Button quiet icon={Trash2} className={small} aria-label={`Take ${w.name} off the list`} onClick={() => setOff(w.id)} />)} />
                    <p className="mt-3 flex items-start gap-2 text-mute"><UsersRound size={20} aria-hidden className="mt-0.5 shrink-0" />Tell your people first that you give their name, work and phone number to {frame.centre}.</p></Card>
            </div>
        </CompanyShell>
    );
}
