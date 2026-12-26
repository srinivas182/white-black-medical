import { newKey } from '@bwm/domain/bill';
import { contactWords, type CounselRoomFile, type SafetyPlan, type TalkNote } from '@bwm/domain/people-care';
import { router, useForm } from '@inertiajs/react';
import { Eye, HeartHandshake, LockKeyhole, NotebookPen, Pencil, PhoneCall, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, PatientHero, small, taken, todayHere, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const parts = { told: 'What we talked about', think: 'What I think', plan: 'What we do next' } as const;

function Talk({ room, old, onDone }: { room: string; old?: TalkNote; onDone: () => void }) {
    const form = useForm({ key: newKey(), day: old?.day ?? todayHere(), told: old?.body.told ?? '', think: old?.body.think ?? '', plan: old?.body.plan ?? '', next: '', corrects: old?.id ?? null as string | null, why: '' });
    const set = (k: 'told' | 'think' | 'plan' | 'day' | 'next' | 'why', v: string) => { form.setData(k, v); form.clearErrors(); };
    const words = (k: keyof typeof parts, rows: number) => <Field label={parts[k]} htmlFor={k} error={k === 'told' ? form.errors.told : undefined}><textarea id={k} rows={rows} maxLength={6000} value={form.data[k]} onChange={(e) => set(k, e.target.value)} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/counsel/${room}/talk`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {words('told', 5)}{words('think', 3)}{words('plan', 2)}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Day of the talk" htmlFor="day" error={form.errors.day}><input id="day" type="date" value={form.data.day} onChange={(e) => set('day', e.target.value)} /></Field>
                {!old && <Field label="Next contact, at the latest" htmlFor="next" error={form.errors.next}><input id="next" type="date" value={form.data.next} onChange={(e) => set('next', e.target.value)} /></Field>}
            </div>
            {old && <Field label="Why do you correct it?" htmlFor="why" error={form.errors.why}><input id="why" maxLength={200} value={form.data.why} onChange={(e) => set('why', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={LockKeyhole} className="flex-1" disabled={form.processing}>Save behind the lock</Button></div>
        </form>
    );
}

function Contact({ room, onDone }: { room: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), how: '', words: '', next: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/counsel/${room}/contact`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What came of it?" options={Object.entries(contactWords)} value={form.data.how} onPick={(k) => { form.setData('how', k); form.clearErrors(); }} error={form.errors.how} />
            <Field label="A few words" htmlFor="contact-words"><input id="contact-words" maxLength={500} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <Field label="Next contact, at the latest" htmlFor="contact-next" error={form.errors.next}><input id="contact-next" type="date" value={form.data.next} onChange={(e) => { form.setData('next', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Safety({ room, old, onDone }: { room: string; old: SafetyPlan | null; onDone: () => void }) {
    const form = useForm({ key: newKey(), helps: old?.helps ?? '', agreed: old?.agreed ?? '', worse: old?.worse ?? '', people: old?.people ?? [{ name: '', phone: '' }], contact: '', share: old?.team ? (old.because ? 'without' : 'yes') : 'no', because: old?.because ?? '' });
    const errors = form.errors as Record<string, string>;
    const set = (k: 'helps' | 'agreed' | 'worse' | 'contact' | 'because', v: string) => { form.setData(k, v); form.clearErrors(); };
    const area = (k: 'helps' | 'agreed' | 'worse', label: string) => <Field label={label} htmlFor={`s-${k}`} error={errors[k]}><textarea id={`s-${k}`} rows={2} maxLength={1500} value={form.data[k]} onChange={(e) => set(k, e.target.value)} /></Field>;
    const person = (i: number, change: Partial<{ name: string; phone: string }>) => { form.setData('people', form.data.people.map((p, j) => (j === i ? { ...p, ...change } : p))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, people: d.people.filter((p) => p.name || p.phone) })); form.post(`/centre/counsel/${room}/safety`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>Write it together with the patient, in the words of the patient.</p>
            {area('helps', 'What helps when it is hard?')}{area('agreed', 'What did you agree, also to make the home safer?')}{area('worse', 'What does the patient do when it gets worse?')}
            <fieldset className="grid gap-2.5"><legend className="mb-1.5 font-semibold">Who can the patient call?</legend>
                {form.data.people.map((p, i) => <div key={i} className="grid gap-2.5 sm:grid-cols-[1fr_1fr_auto]"><div><input aria-label={`Name of person ${i + 1}`} placeholder="Name" maxLength={80} value={p.name} onChange={(e) => person(i, { name: e.target.value })} />{wrong(errors[`people.${i}.name`])}</div><div><input aria-label={`Phone of person ${i + 1}`} type="tel" placeholder="Phone" maxLength={30} value={p.phone} onChange={(e) => person(i, { phone: e.target.value })} />{wrong(errors[`people.${i}.phone`])}</div><Button quiet icon={Trash2} aria-label={`Take out person ${i + 1}`} onClick={() => form.setData('people', form.data.people.filter((_, j) => j !== i))}>{''}</Button></div>)}
                {form.data.people.length < 4 && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('people', [...form.data.people, { name: '', phone: '' }])}>Add a person</Button>}
            </fieldset>
            <Field label="When do you talk again, at the latest?" htmlFor="s-contact" error={errors.contact}><input id="s-contact" type="date" value={form.data.contact} onChange={(e) => set('contact', e.target.value)} /></Field>
            <Chips label="May the care team here read this plan? Not the notes" options={[['no', 'No'], ['yes', 'Yes, the patient agrees'], ['without', 'Without a yes: serious danger']]} value={form.data.share} onPick={(k) => { form.setData('share', k); form.clearErrors(); }} />
            {form.data.share === 'without' && <Field label="Which danger, and why could you not wait for a yes?" htmlFor="s-because" error={errors.because}><input id="s-because" maxLength={300} value={form.data.because} onChange={(e) => set('because', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={HeartHandshake} className="flex-1" disabled={form.processing}>Save the safety plan</Button></div>
        </form>
    );
}

export function PlanWords({ p }: { p: SafetyPlan }) {
    return (
        <><dl className="grid gap-3">
            {([['What helps', p.helps], ['What we agreed', p.agreed], ['When it gets worse', p.worse]] as const).map(([t, w]) => <div key={t}><dt className="font-semibold">{t}</dt><dd className="break-words whitespace-pre-line">{w}</dd></div>)}
            {p.people.length > 0 && <div><dt className="font-semibold">Who to call</dt><dd className="grid gap-1">{p.people.map((x) => <a key={x.name + x.phone} href={`tel:${x.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center font-semibold break-words underline">{x.name}, {x.phone}</a>)}</dd></div>}
        </dl>
        <p className="mt-3 text-mute">{p.by}, {day(p.day)}.{p.contact && ` They talk again by ${day(p.contact)}.`}</p></>
    );
}

function Doors({ f }: { f: CounselRoomFile }) {
    const [ask, setAsk] = useState<'let' | 'hand' | 'end' | null>(null);
    const form = useForm({ who: '', until: f.until, yes: '' });
    const hand = useForm({ to: '', yes: false });
    const now = f.doors.filter((d) => !d.closed && !d.over);
    return (
        <Card title="Who can open it" note="You, and whom the patient allows">
            {now.length > 0 && <ul className="mb-3 grid gap-2">{now.map((d) => <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-0 break-words"><b>{d.name}</b><span className="block text-mute">reads until {day(d.until)}</span></span><Button quiet className={small} aria-label={`Close it for ${d.name}`} onClick={() => router.post(`/centre/counsel/${f.id}/doors/${d.id}/shut`, {}, { preserveScroll: true })}>Close</Button></li>)}</ul>}
            {ask === null && f.state === 'on' && <div className="grid gap-2.5"><Button quiet icon={Eye} onClick={() => setAsk('let')}>Let a colleague read</Button><Button quiet onClick={() => setAsk('hand')}>Hand over to another counsellor</Button><Button quiet onClick={() => setAsk('end')}>Close this file</Button></div>}
            {ask === 'let' && <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/counsel/${f.id}/doors`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setAsk(null); form.reset(); } } }); }}>
                <Chips label="Who?" options={f.team.map((t) => [t.id, t.name])} value={form.data.who} onPick={(k) => { form.setData('who', k); form.clearErrors(); }} error={form.errors.who} />
                <Field label="Until" htmlFor="until" error={form.errors.until}><input id="until" type="date" value={form.data.until} onChange={(e) => form.setData('until', e.target.value)} /></Field>
                <Field label="How did the patient say yes?" htmlFor="yes" error={form.errors.yes}><input id="yes" maxLength={200} value={form.data.yes} onChange={(e) => { form.setData('yes', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(null)}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Let this colleague read</Button></div>
            </form>}
            {ask === 'hand' && <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); hand.post(`/centre/counsel/${f.id}/hand-over`, { preserveScroll: true }); }}>
                {f.counsellors.length === 0 ? <p>There is no other counsellor in your team.</p> : <><Chips label="To whom?" options={f.counsellors.map((t) => [t.id, t.name])} value={hand.data.to} onPick={(k) => { hand.setData('to', k); hand.clearErrors(); }} error={hand.errors.to} />
                    <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={hand.data.yes} onChange={(e) => { hand.setData('yes', e.target.checked); hand.clearErrors(); }} /><span>The patient said yes. After this I cannot open the file any more</span></label>{wrong(hand.errors.yes)}</div></>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(null)}>Back</Button>{f.counsellors.length > 0 && <Button type="submit" className="flex-1" disabled={hand.processing}>Hand over</Button>}</div>
            </form>}
            {ask === 'end' && <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>The notes stay, locked. A safety plan is not shared any more, and nobody is reminded to call.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(null)}>Back</Button><Button className="flex-1" onClick={() => router.post(`/centre/counsel/${f.id}/end`)}>Yes, close it</Button></div></div>}
        </Card>
    );
}

export default function Counsel({ file: f, ...frame }: CentreFrame & { file: CounselRoomFile }) {
    const [open, setOpen] = useState<'talk' | 'contact' | 'safety' | string | null>(null);
    const writes = f.mine && f.state === 'on';
    // Typing is a sign of life for the lock. Otherwise long notes would end at a closed door.
    const typed = useRef(false);
    useEffect(() => {
        const mark = () => { typed.current = true; };
        window.addEventListener('keydown', mark);
        const timer = setInterval(() => {
            if (!typed.current) return;
            typed.current = false;
            void fetch('/centre/counsel/awake', { method: 'POST', headers: { 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '') } }).catch(() => undefined);
        }, 120_000);
        return () => { window.removeEventListener('keydown', mark); clearInterval(timer); };
    }, []);
    const talks = f.notes.filter((n) => n.kind === 'talk' && !n.old);
    return (
        <CentreShell at="counsel" title="Private file" frame={frame}>
            <PatientHero p={f.patient} text={f.state === 'ended' ? 'This file is closed.' : f.next ? (f.late ? `Somebody should have talked by ${day(f.next)}.` : `Next contact by ${day(f.next)}.`) : 'No day is set for the next contact.'}>
                <Button quiet icon={LockKeyhole} className="max-sm:w-full" onClick={() => router.post('/centre/counsel/close')}>Lock it now</Button>
            </PatientHero>
            <Tiles tiles={[
                { area: 'support', icon: NotebookPen, value: String(talks.length), label: 'Talks' }, { area: f.late ? 'store' : 'money', icon: PhoneCall, value: f.next ? day(f.next).split(' ').slice(0, 2).join(' ') : 'None', label: 'Next contact', note: f.late ? 'The day has come' : undefined },
                { area: 'centres', icon: HeartHandshake, value: f.plan ? 'Yes' : 'None', label: 'Safety plan', note: f.plan ? (f.plan.team ? 'The care team reads it' : 'Only you') : undefined }, { area: 'control', icon: Eye, value: String(f.doors.filter((d) => !d.closed && !d.over).length), label: 'Colleagues who read' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-4">
                    {writes && open !== 'talk' && open !== 'contact' && <div className="flex flex-wrap gap-2.5"><Button icon={NotebookPen} className="max-sm:w-full" onClick={() => setOpen('talk')}>Write down a talk</Button><Button quiet icon={PhoneCall} className="max-sm:w-full" onClick={() => setOpen('contact')}>I called</Button></div>}
                    {open === 'talk' && <Card title="A talk"><Talk room={f.id} onDone={() => setOpen(null)} /></Card>}
                    {open === 'contact' && <Card title="Between two talks"><Contact room={f.id} onDone={() => setOpen(null)} /></Card>}
                    <Card title="Notes" note={`Written by ${f.with}. Nobody can change a line`}>
                        {f.notes.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-3">{f.notes.map((n) => (
                            <li key={n.id} className={`rounded-2xl border-[1.5px] border-line p-3.5 ${n.old ? 'opacity-70' : ''}`}>
                                <div className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{n.kind === 'talk' ? 'Talk' : contactWords[n.body.how ?? ''] ?? 'Contact'}, {day(n.day)}</b>{n.old && <Pill area="setup">Old version</Pill>}{n.why && <Pill area="day">Corrected: {n.why}</Pill>}</div>
                                {open === n.id ? <div className="mt-3"><Talk room={f.id} old={n} onDone={() => setOpen(null)} /></div> : <>
                                    {n.kind === 'talk' ? (Object.keys(parts) as (keyof typeof parts)[]).filter((k) => n.body[k]).map((k) => <div key={k} className="mt-2"><span className="font-semibold">{parts[k]}</span><p className="break-words whitespace-pre-line">{n.body[k]}</p></div>) : n.body.words && <p className="mt-1 break-words">{n.body.words}</p>}
                                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2"><span className="text-mute">{n.by}, {day(n.at.slice(0, 10))}, {n.at.slice(11)}</span>{writes && n.kind === 'talk' && !n.old && n.by === frame.me.name && <Button quiet icon={Pencil} className={small} aria-label={`Correct the talk of ${day(n.day)}`} onClick={() => setOpen(n.id)}>Correct</Button>}</div>
                                </>}
                            </li>
                        ))}</ul>}
                    </Card>
                </div>
                <div className="grid gap-4">
                    <Card title="Safety plan" note="For the days when somebody is in danger">
                        {open === 'safety' ? <Safety room={f.id} old={f.plan} onDone={() => setOpen(null)} /> : <>
                            {f.plan ? <><div className="mb-3"><Pill area={f.plan.team ? 'money' : 'support'}>{f.plan.team ? (f.plan.because ? 'Shared without a yes' : 'The care team reads it') : 'Only you read it'}</Pill></div><PlanWords p={f.plan} />{f.plan.because && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3 break-words">{f.plan.because}</p>}</> : <p>None yet. Is somebody in danger now? Do not leave the person alone, and call for help first.</p>}
                            {writes && <Button quiet icon={HeartHandshake} className="mt-3 w-full" onClick={() => setOpen('safety')}>{f.plan ? 'Write a new version' : 'Make a safety plan'}</Button>}
                        </>}
                    </Card>
                    {f.mine && <Doors f={f} />}
                    {f.mine && <Card title="Who opened it">{f.looks.length ? <ul className="grid gap-1.5">{f.looks.slice(0, 10).map((l, i) => <li key={i} className="break-words">{l.name}<span className="block text-mute">{day(l.at.slice(0, 10))}, {l.at.slice(11)}</span></li>)}</ul> : <p>Nobody yet.</p>}</Card>}
                </div>
            </div>
        </CentreShell>
    );
}
