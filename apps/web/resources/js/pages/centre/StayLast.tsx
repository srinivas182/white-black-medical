import { wishTopics, type Stamp, type StayLastPage, type WishTopic } from '@bwm/domain/close-care';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, FileText, Printer } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const Who = ({ s }: { s: Stamp }) => <p className="text-mute break-words">{s.words && <span className="block text-ink">{s.words}</span>}{s.by}, {at(s.on)}</p>;

function Time({ p, onDone }: { p: StayLastPage; onDone: () => void }) {
    const form = useForm({ at: (p.time?.at ?? p.ended).replace(' ', 'T'), doctor: p.time?.doctor ?? '', words: '', key: newKey() });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, at: d.at.replace('T', ' ') })); form.post(`/centre/stays/${p.id}/last/time`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Day and time" htmlFor="t-at" error={form.errors.at}><input id="t-at" type="datetime-local" max={p.now.replace(' ', 'T')} value={form.data.at} onChange={(e) => { form.setData('at', e.target.value); form.clearErrors(); }} /></Field><Field label="Which doctor said it?" htmlFor="t-doctor" error={form.errors.doctor}><input id="t-doctor" maxLength={100} autoComplete="off" value={form.data.doctor} onChange={(e) => { form.setData('doctor', e.target.value); form.clearErrors(); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5">{p.time && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Step({ p, s }: { p: StayLastPage; s: StayLastPage['steps'][number] }) {
    const [does, setDoes] = useState<'skip' | 'undo' | null>(null);
    const [busy, setBusy] = useState(false);
    const [key] = useState(newKey);
    const path = `/centre/stays/${p.id}/last/steps/${s.key.slice(1)}`;
    return (
        <li className="border-b border-line pb-4 last:border-0 last:pb-0"><p className="flex items-start gap-3 text-lg">{s.state === 'done' ? <Check size={24} aria-label="Done" className="mt-0.5 shrink-0" /> : <span aria-hidden className={`mt-1 size-5 shrink-0 rounded-full border-2 ${s.state === 'skip' ? 'border-line' : 'border-ink'}`} />}<span className="min-w-0 break-words"><b>{s.words}</b>{s.paper && <span className="ml-2 inline-flex items-center gap-1 text-base text-mute"><FileText size={18} aria-hidden />Paper</span>}{s.who && <span className="block text-base text-mute">{s.who}</span>}</span></p>
            <div className="mt-1.5 pl-9">{s.stamp && <>{s.state === 'skip' && <p>Not needed here</p>}<Who s={s.stamp} /></>}
                {does ? <WordsForm name="words" path={`${path}/${does}`} label={does === 'skip' ? 'Why is it not needed here?' : 'What was wrong?'} button={does === 'skip' ? 'Not needed here' : 'Open it again'} more={{ key }} onDone={() => setDoes(null)} /> : <div className="mt-2 flex flex-wrap gap-2.5 print:hidden">{s.state === 'open' ? <><Button className={small} disabled={busy} aria-label={`Done: ${s.words}`} onClick={() => router.post(`${path}/done`, { words: '', key }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Done</Button><Button quiet className={small} aria-label={`Not needed here: ${s.words}`} onClick={() => setDoes('skip')}>Not needed here</Button></> : <Button quiet className={small} aria-label={`It was wrong: ${s.words}`} onClick={() => setDoes('undo')}>It was wrong</Button>}</div>}</div></li>
    );
}

function Hand({ p }: { p: StayLastPage }) {
    const form = useForm({ to: '', company: '', second: '', checked: false as boolean, words: '', key: newKey() });
    const text = (k: 'to' | 'company', label: string) => <Field label={label} htmlFor={`g-${k}`} error={form.errors[k]}><input id={`g-${k}`} maxLength={100} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${p.id}/last/hand`, { preserveScroll: true }); }}>
            <div className="grid gap-4 sm:grid-cols-2">{text('to', 'Who takes over?')}{text('company', 'From where?')}</div>
            <Field label="Who looked together with you?" htmlFor="g-second" error={form.errors.second}><select id="g-second" value={form.data.second} onChange={(e) => { form.setData('second', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{p.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Tick on={form.data.checked} onFlip={() => { form.setData('checked', !form.data.checked); form.clearErrors(); }}>We both read the name and the band: {p.patient.name}, born {day(p.patient.birthDate)}, file {p.patient.number}</Tick>{wrong(form.errors.checked)}
            <Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Write it down</Button>
        </form>
    );
}

function Note({ id, onDone }: { id: string; onDone: () => void }) {
    const [key] = useState(newKey);
    return <WordsForm name="words" path={`/centre/stays/${id}/last/notes`} label="What does the next one have to know?" button="Write it down" more={{ key }} onDone={onDone} />;
}

/** Quiet, one step after the other, and always with the name of the person on top. */
export default function StayLast({ page: p, ...frame }: CentreFrame & { page: StayLastPage }) {
    const [time, setTime] = useState(false);
    const [note, setNote] = useState(false);
    const wishes = (Object.keys(wishTopics) as WishTopic[]).filter((k) => ['with', 'customs', 'matters', 'speaks'].includes(k) && p.wishes[k]);
    return (
        <CentreShell at="beds" title="What is still to do" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/last')}>Back to the list</Button><Button quiet onClick={() => router.visit(`/centre/stays/${p.id}`)}>The stay</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print</Button></div>
            <section data-area="setup" className="mb-4 rounded-3xl border-2 border-line bg-white p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">Born {day(p.patient.birthDate)}, {p.patient.age} years, file {p.patient.number}</p>{p.time && <p className="mt-1 text-lg">Died {at(p.time.at)}</p>}</section>
            {wishes.length > 0 && <Card area="support" title="What this person wished" note="Read it first" className="mb-4"><dl className="grid gap-3 sm:grid-cols-2">{wishes.map((k) => <div key={k}><dt className="text-mute">{wishTopics[k]}</dt><dd className="text-lg break-words whitespace-pre-line">"{p.wishes[k]}"</dd></div>)}</dl></Card>}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4"><Card area="setup" title="The time">{p.time && !time ? <><p className="text-lg"><b>{at(p.time.at)}</b>, said by {p.time.doctor}</p><Who s={p.time} /><Button quiet className={`${small} mt-3 print:hidden`} onClick={() => setTime(true)}>Correct it</Button></> : <Time p={p} onDone={() => setTime(false)} />}</Card>
                    <Card area="setup" title="Steps and papers" note="Of your hospital. The official papers are filled in on paper">{p.steps.length === 0 ? <p>Your hospital has not signed its steps yet. Do it as you always did.</p> : <ol className="grid gap-4">{p.steps.map((s) => <Step key={`${s.key}-${s.state}`} p={p} s={s} />)}</ol>}</Card></div>
                <div className="grid min-w-0 gap-4">
                    {p.things > 0 && <p className="rounded-2xl bg-[#fff1cf] p-4"><b>We still keep {p.things === 1 ? 'one thing' : `${p.things} things`} of this person.</b> Give {p.things === 1 ? 'it' : 'them'} to the family by hand.{p.admission && <Button quiet className={`${small} mt-2`} onClick={() => router.visit(`/centre/stays/${p.id}`)}>Open the stay</Button>}</p>}
                    <Card area="setup" title="Who takes over" note="Two people of the hospital look at the name first">{p.hand ? <><p className="text-lg break-words"><b>{p.hand.to}</b>, {p.hand.company}</p><p className="text-mute">{p.hand.by} and {p.hand.second}, {at(p.hand.on)}</p>{p.hand.words && <p>{p.hand.words}</p>}</> : <Hand p={p} />}</Card>
                    <Card area="setup" title="For the next shift">{p.notes.length > 0 && <ul className="mb-3 grid gap-3">{p.notes.map((n, i) => <li key={i}><Who s={n} /></li>)}</ul>}{note ? <Note id={p.id} onDone={() => setNote(false)} /> : <Button quiet className={`${small} print:hidden`} onClick={() => setNote(true)}>Write a line</Button>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
