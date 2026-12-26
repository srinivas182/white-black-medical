import { callAbout, callTitle, NO_NAME, callEnds, callTries, proofs, triesBeforeGone, type CallEnd, type CallFile, type CallTry, type Proof } from '@bwm/domain/people-work';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, CheckCheck, Clock, FolderOpen, Phone, ShieldCheck, ShieldQuestion, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { Danger } from './CallNew';

type Open = 'later' | 'care' | 'end' | null;

function Check({ f }: { f: CallFile }) {
    const form = useForm({ name: f.call.name === NO_NAME ? '' : f.call.name, born: '', kind: 'id' as Proof, value: '' });
    const set = (change: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...change })); form.clearErrors(); };
    return (
        <Card title="1. Who is it?" note="Ask. Never read out what you see, and never help with the answer" area="day">
            {f.call.shut ? <p className="rounded-2xl bg-[#fff1cf] p-3.5">It did not fit {f.call.wrongs} times. Say that you call back on the number we have, or ask the person to come by. Do not say if there is a file.</p> : (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/calls/${f.call.id}/check`, { preserveScroll: true, onSuccess: (p) => { if (!taken(p)) form.setData('value', ''); } }); }}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="First and last name" htmlFor="c-name" error={form.errors.name}><input id="c-name" maxLength={120} autoComplete="off" value={form.data.name} onChange={(e) => set({ name: e.target.value })} /></Field>
                        <Field label="Birth date" htmlFor="c-born" error={form.errors.born}><input id="c-born" type="date" max={f.today} value={form.data.born} onChange={(e) => set({ born: e.target.value })} /></Field>
                    </div>
                    <Chips label="And one of these" options={Object.entries(proofs) as [Proof, string][]} value={form.data.kind} onPick={(k) => set({ kind: k, value: '' })} error={form.errors.kind} />
                    <Field label={proofs[form.data.kind]} htmlFor="c-value" error={form.errors.value}><input id="c-value" maxLength={30} autoComplete="off" value={form.data.value} onChange={(e) => set({ value: e.target.value })} /></Field>
                    <Button type="submit" icon={ShieldQuestion} disabled={form.processing}>Does it fit?</Button>
                </form>
            )}
        </Card>
    );
}

function Later({ f, onDone }: { f: CallFile; onDone: () => void }) {
    const form = useForm({ what: '' as CallTry | '', next: '', part: 'any' });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/calls/${f.call.id}/later`, { preserveScroll: true }); }}>
            <Chips label="What happened?" options={Object.entries(callTries) as [CallTry, string][]} value={form.data.what} onPick={(k) => { form.setData('what', k); form.clearErrors(); }} error={form.errors.what} />
            {form.data.what === 'voice' && <p className="rounded-2xl bg-white p-3.5">Say only your own first name, and: please call me back{f.number && ` on ${f.number}`}. Not the name of the centre, and never why.</p>}
            <Field label="Next call on" htmlFor="l-next" error={form.errors.next}><input id="l-next" type="date" min={f.today} max={f.last} value={form.data.next} onChange={(e) => { form.setData('next', e.target.value); form.clearErrors(); }} /></Field>
            <Chips label="Best time" options={[['any', 'Any time'], ['morning', 'Morning'], ['afternoon', 'Afternoon']]} value={form.data.part as 'any'} onPick={(k) => form.setData('part', k)} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the next call</Button></div>
        </form>
    );
}

function Care({ f, onDone }: { f: CallFile; onDone: () => void }) {
    const form = useForm({ who: '' });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/calls/${f.call.id}/care`, { preserveScroll: true }); }}>
            <p>Do not ask what is wrong, and do not write it down. Say: somebody of the care team calls you back today.</p>
            <Chips label="Who calls back?" options={[['', 'Whoever is free'], ...f.team.map((t): [string, string] => [t.id, t.name])]} value={form.data.who || null} onPick={(k) => form.setData('who', k)} error={form.errors.who} />
            {!form.data.who && <p className="font-semibold">Nobody gets a message. It stands on the list of the care team.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Stethoscope} disabled={form.processing}>Give it to the care team</Button></div>
        </form>
    );
}

function End({ f, onDone }: { f: CallFile; onDone: () => void }) {
    const last = f.lines.find((l) => ['Visit booked', 'Visit moved', 'Visit cancelled'].includes(l.words))?.words;
    const first = (Object.keys(callEnds) as CallEnd[]).find((k) => callEnds[k] === last) ?? '';
    const form = useForm({ how: first as CallEnd | '', note: '' });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/calls/${f.call.id}/end`, { preserveScroll: true }); }}>
            <Chips label="What came of it?" options={(Object.entries(callEnds) as [CallEnd, string][]).filter(([k]) => k !== 'gone' || (f.call.tries >= triesBeforeGone && f.call.about !== 'cover'))} value={form.data.how} onPick={(k) => { form.setData('how', k); form.clearErrors(); }} error={form.errors.how} />
            <Field label="A few words" unit="nothing about health" htmlFor="e-note" error={form.errors.note}><input id="e-note" maxLength={200} autoComplete="off" value={form.data.note} onChange={(e) => { form.setData('note', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={CheckCheck} disabled={form.processing}>Finish the call</Button></div>
        </form>
    );
}

export default function Call({ file: f, ...frame }: CentreFrame & { file: CallFile }) {
    const [open, setOpen] = useState<Open>(null);
    const [off, setOff] = useState<string | null>(null);
    const c = f.call;
    const done = c.state === 'done';
    return (
        <CentreShell at="calls" title="Call" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/calls')}>All calls</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{callTitle(c)}</h2><p className="mt-1 text-lg break-words">{c.way === 'missed' && c.about === 'other' ? 'Missed call' : callAbout[c.about]}{c.words && `. ${c.words}`}</p>
                    <p className="mt-2 flex flex-wrap gap-2">{done ? <Pill area="money" icon={CheckCheck}>{c.ended ? callEnds[c.ended] : 'Finished'}</Pill> : c.proven ? <Pill area="money" icon={ShieldCheck}>Checked, until {c.provenUntil}</Pill> : <Pill area="day" icon={ShieldQuestion}>Not checked yet</Pill>}{c.next && !done && <Pill area="setup" icon={Clock}>Call on {day(c.next)}</Pill>}{c.owner && <Pill area="support">For {c.owner}</Pill>}</p></div>
                {c.phone && !done && <a href={`tel:${c.phone}`} className="inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-lg font-bold text-white max-sm:w-full"><Phone size={22} aria-hidden />{c.phone}</a>}
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-4">
                    {!done && !c.proven && <Check f={f} />}
                    {!done && c.proven && f.patient && (
                        <Card title={`Visits of ${f.patient.name}`} note="Day, time and with whom. What for is not shown" area="money" action={f.books ? <Button icon={CalendarPlus} className="!min-h-11" onClick={() => router.visit(`/centre/calls/${c.id}/visit`)}>Book a visit</Button> : undefined}>
                            {f.visits.length ? <ul className="grid gap-3">{f.visits.map((v) => (
                                <li key={v.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg">{day(v.day)}, {v.time}</b><p className="text-mute">With {v.person}</p>
                                    {f.books && (off === v.id ? <div className="mt-2.5 rounded-2xl bg-k-tint p-3.5"><p className="font-semibold">Cancel this visit?</p><div className="mt-2 flex flex-wrap gap-2"><Button quiet className={small} onClick={() => setOff(null)}>Keep it</Button><Button className={small} onClick={() => router.post(`/centre/calls/${c.id}/visits/${v.id}/cancel`, {}, { preserveScroll: true, onSuccess: () => setOff(null) })}>Yes, cancel it</Button></div></div>
                                        : <div className="mt-2.5 flex flex-wrap gap-2"><Button quiet className={small} aria-label={`Move the visit of ${day(v.day)}, ${v.time}`} onClick={() => router.visit(`/centre/calls/${c.id}/visits/${v.id}`)}>Move</Button><Button quiet className={small} aria-label={`Cancel the visit of ${day(v.day)}, ${v.time}`} onClick={() => setOff(v.id)}>Cancel it</Button></div>)}
                                </li>))}</ul> : <p>No visit is planned.</p>}
                        </Card>
                    )}
                    {!done && (
                        <Card title={c.proven ? 'And now?' : '2. If you cannot help now'} area="centres">
                            {f.guard && <p className="mb-3">The care team calls back. You can only write down if the person calls again.</p>}
                            {open === null && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                                {!f.guard && <Button icon={CheckCheck} onClick={() => setOpen('end')}>Finish the call</Button>}
                                <Button quiet icon={Clock} onClick={() => setOpen('later')}>Call again later</Button>
                                {c.about !== 'cover' && c.about !== 'care' && <Button quiet icon={Stethoscope} onClick={() => setOpen('care')}>It is about health</Button>}
                                {f.patient?.fileId && <Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/patients/${f.patient!.fileId}`)}>Open the file</Button>}
                            </div>}
                            {open === 'later' && <Later f={f} onDone={() => setOpen(null)} />}{open === 'care' && <Care f={f} onDone={() => setOpen(null)} />}{open === 'end' && <End f={f} onDone={() => setOpen(null)} />}
                        </Card>
                    )}
                </div>
                <div className="grid gap-4">
                    {!done && <Danger numbers={f.emergency} />}
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{f.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}{l.note && `: ${l.note}`}<span className="block text-mute">{day(l.at.slice(0, 10))}, {l.at.slice(11)}, {l.by}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
