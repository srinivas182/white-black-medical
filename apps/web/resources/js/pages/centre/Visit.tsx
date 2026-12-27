import type { VisitPackage } from '@bwm/domain/package';
import { visitSteps, type Health, type VisitState } from '@bwm/domain/visit';
import type { WayShort } from '@bwm/domain/way';
import { router, useForm } from '@inertiajs/react';
import { Ban, CalendarClock, CalendarPlus, Footprints, HeartPulse, IdCard, Package, Phone, ReceiptText, Send, Undo2, Video } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { costWords, type VisitCosts } from '@bwm/domain/patient-money';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { HealthLines } from '@/kit/Health';
import { Button, Card, Field, Steps } from '@/kit/ui';
import { visitLooks, VisitPill, type VisitLine } from '@/kit/VisitList';

type Step = keyof typeof visitSteps;
interface Full extends VisitLine {
    serviceId: string; reason: string | null; cancelledBecause: string | null; phone: string | null; reminders: string | null; arrivedAt: string | null; insideAt: string | null; doneAt: string | null; reminded: boolean; bill: string | null; next: Step[];
    couldTake: { id: string; patient: string; patientId: string; phone: string | null; service: string; serviceId: string; mayMessage: boolean; offered: boolean }[];
}
const order: VisitState[] = ['booked', 'arrived', 'inside', 'done'];

export default function Visit({ visit: v, form: told, mayBook, package: ahead, steps, mayTake, mayUndo, cost, ...frame }: CentreFrame & { cost: VisitCosts | null; steps: WayShort | null; package: VisitPackage | null; mayTake: boolean; mayUndo: boolean; visit: Full; form: { filled: boolean; health: Health | null }; mayBook: boolean }) {
    const [undoing, setUndoing] = useState(false);
    const undo = useForm({ why: '' });
    const [cancelling, setCancelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useForm({ reason: '' });
    const step = (to: Step) => router.post(`/centre/visits/${v.id}/step`, { to }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const forward = v.next.find((s) => order.indexOf(s) > order.indexOf(v.state));
    const others = v.next.filter((s) => s !== forward);
    const rows: [string, string | null][] = [['Service', `${v.service}, ${v.minutes} minutes`], ['Booked', v.walkIn ? 'No, came without an appointment' : v.online ? 'By the patient, online' : 'By the desk'], ['With', v.person], ['Room', v.room], ['Reason', v.reason], ['Phone', v.phone], ['Arrived', v.arrivedAt], ['Went in', v.insideAt], ['Done', v.doneAt], ['Cancelled because', v.cancelledBecause], ['Reminder', v.reminders === 'yes' ? (v.reminded ? 'Taken care of' : 'Goes out the day before') : 'No message: no yes in the file']];
    return (
        <CentreShell at="diary" title="Visit" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <div className="flex flex-wrap items-center gap-4">
                    <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{v.patient}</h2><p className="mt-1 text-lg">{day(v.day)}, {v.time} to {v.until}</p><p className="mt-2"><VisitPill state={v.state} /></p></div>
                    {mayBook && forward && <Button icon={visitLooks[forward][1]} className="min-h-14 max-sm:w-full lg:text-xl" disabled={busy} onClick={() => step(forward)}>{visitSteps[forward]}</Button>}
                    {v.state === 'done' && frame.can.makeBills && (v.bill ? <Button icon={ReceiptText} className="max-sm:w-full" onClick={() => router.visit(`/centre/bills/${v.bill}`)}>Open the bill</Button> : <Button quiet={!!ahead?.may && mayTake} icon={ReceiptText} className="min-h-14 max-sm:w-full lg:text-xl" onClick={() => router.visit(`/centre/patients/${v.patientId}/bill?visit=${v.id}`)}>Make the bill</Button>)}
                </div>
                {order.includes(v.state) && <div className="mt-5"><Steps names={['Booked', 'Arrived', 'Inside', 'Done']} current={order.indexOf(v.state)} /></div>}
            </section>
            {steps && <section data-area="centres" aria-label="Steps of this visit" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-k-tint p-4 sm:p-5"><span className="min-w-60 flex-1"><b className="font-head text-xl break-words">{steps.next ? `Next: ${steps.next}` : 'All steps are done'}</b><span className="block">{steps.who && `${steps.who}. `}{steps.done} of {steps.of} steps</span></span><Button quiet={!steps.next} icon={Footprints} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/visits/${v.id}/steps`)}>Open the steps</Button></section>}
            {v.video && frame.can.online && v.state !== 'cancelled' && <section data-area="money" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-k-tint p-4 sm:p-5"><span className="min-w-60 flex-1"><b className="font-head text-xl">Online visit</b><span className="block">The patient is at home. Waiting room, call and chat are in the online room.</span></span><Button icon={Video} className="max-sm:w-full" onClick={() => router.visit(frame.can.notes ? `/centre/visits/${v.id}/online` : '/centre/online')}>{frame.can.notes ? 'Open the online room' : 'Online visits'}</Button></section>}
            {ahead && (ahead.taken || (ahead.may && mayTake)) && <section data-area="money" aria-label="Paid ahead" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-k-tint p-4 sm:p-5"><span className="min-w-60 flex-1"><b className="font-head text-xl">{ahead.taken ? 'Paid with a package' : 'This patient has paid ahead'}</b><span className="block break-words">{ahead.name}, {ahead.left} left{ahead.taken ? '. No bill is needed.' : '. Take this visit from it, then no bill is needed.'}</span></span>
                {!ahead.taken && <Button icon={Package} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => router.post(`/centre/visits/${v.id}/package`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Take it from the package</Button>}
                {ahead.taken && mayUndo && !undoing && <Button quiet icon={Undo2} className="max-sm:w-full" onClick={() => setUndoing(true)}>That was wrong</Button>}
                {undoing && <form noValidate className="grid w-full gap-3" onSubmit={(e) => { e.preventDefault(); undo.post(`/centre/visits/${v.id}/package/undo`, { onSuccess: () => setUndoing(false) }); }}><Field label="Why?" htmlFor="undo-why" error={undo.errors.why}><input id="undo-why" autoComplete="off" maxLength={200} value={undo.data.why} onChange={(e) => undo.setData('why', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setUndoing(false)}>Keep it</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={undo.processing}>Put it back</Button></div></form>}
            </section>}
            {v.unchecked && <section data-area="day" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><span className="min-w-60 flex-1"><b className="font-head text-xl">Check who this is</b><span className="block">{v.patient} booked online. Nobody has looked at an ID yet.</span></span><Button icon={IdCard} className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${v.patientId}`)}>Check now</Button></section>}
            {told.filled && <Card title="Written by the patient" note={told.health ? 'Before the visit. Ask again before you rely on it.' : undefined} className="mt-4">{told.health ? <HealthLines health={told.health} /> : <p>The form is filled in. The doctor or nurse can read it.</p>}</Card>}
            {v.couldTake.length > 0 && (
                <Card title="Who could take this time?" note="From the waiting list. Who waits longest is first." className="mt-4">
                    <ul className="grid gap-2.5">
                        {v.couldTake.map((w) => (
                            <li key={w.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5">
                                <span className="min-w-48 flex-1"><b className="font-head text-lg">{w.patient}</b><span className="block">{w.service}</span>{w.phone && <a href={`tel:${w.phone}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{w.phone}</a>}{w.offered && <span className="block text-mute">Has got a message</span>}</span>
                                {mayBook && <span className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                                    {w.mayMessage && !w.offered && <Button quiet icon={Send} onClick={() => router.post(`/centre/visits/${v.id}/offer/${w.id}`, {}, { preserveScroll: true })} aria-label={`Offer the time to ${w.patient}`}>Offer by message</Button>}
                                    <Button icon={CalendarPlus} onClick={() => router.visit(`/centre/patients/${w.patientId}/visit?service=${w.serviceId}&person=${v.personId}&day=${v.day}`)} aria-label={`Book ${w.patient}`}>Book</Button>
                                </span>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {cancelling && (
                <Card title="Cancel this visit?" note="The time becomes free for somebody else." className="mt-4 lg:max-w-3xl">
                    <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/centre/visits/${v.id}/cancel`, { onSuccess: () => setCancelling(false) }); }} className="grid gap-4">
                        <Field label="Reason" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="For example: patient called" /></Field>
                        <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setCancelling(false)}>Keep it</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Yes, cancel the visit</Button></div>
                    </form>
                </Card>
            )}
            {cost && <Card area="money" title="Likely cost" note="Only the visit. The patient sees the same" className="mt-4">{cost.now ? <><p className="font-head text-2xl font-bold">{costWords(cost.now, money, day).amount}</p><p>{costWords(cost.now, money, day).why.replaceAll('Your medical aid', 'The medical aid').replace('you pay up to', 'the patient pays up to').replace('when you pay yourself', 'without a medical aid')}</p></> : <p>No price is set for this service. Set it under Prices.</p>}{cost.told && <p className="mt-2 text-mute">The patient saw on {day(cost.told.on)}: {costWords(cost.told, money, day).amount}</p>}</Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Details"><dl className="grid gap-2.5">{rows.filter(([, t]) => t).map(([k, t]) => <div key={k} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2.5 last:border-0 last:pb-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{t}</dd></div>)}</dl></Card>
                <Card title="What else?">
                    <div className="grid gap-2.5">
                        {frame.can.care && <Button quiet icon={HeartPulse} onClick={() => router.visit(`/centre/patients/${v.patientId}/care`)}>Vitals and treatment</Button>}
                        <Button quiet onClick={() => router.visit(`/centre/patients/${v.patientId}`)}>File of the patient</Button>
                        {mayBook && v.state === 'booked' && <Button quiet icon={CalendarClock} onClick={() => router.visit(`/centre/visits/${v.id}/move`)}>Move</Button>}
                        {mayBook && v.state === 'booked' && !cancelling && <Button quiet icon={Ban} onClick={() => { setCancelling(true); window.scrollTo(0, 0); }}>Cancel the visit</Button>}
                        {mayBook && others.map((s) => <Button key={s} quiet disabled={busy} onClick={() => step(s)}>{s === 'missed' ? visitSteps.missed : `Step back: ${visitSteps[s].toLowerCase()}`}</Button>)}
                        <Button quiet onClick={() => router.visit(`/centre/diary?day=${v.day}`)}>Diary of this day</Button>
                    </div>
                </Card>
            </div>
        </CentreShell>
    );
}
