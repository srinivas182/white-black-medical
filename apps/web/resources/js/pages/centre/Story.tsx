import { allergyFrom } from '@bwm/domain/ward-paper';
import { farNow, type StoryPage } from '@bwm/domain/note';
import { resultSays, type StoryOrders } from '@bwm/domain/follow';
import { imageArea, imageSays, type ImageState } from '@bwm/domain/imaging';
import { sampleArea, sampleSays, type SampleState } from '@bwm/domain/lab';
import type { Entry } from '@bwm/domain/passport';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, BookHeart, CalendarDays, CircleAlert, Eye, EyeOff, FlaskConical, HeartPulse, Hourglass, Info, MessagesSquare, NotebookPen, Pencil, ScrollText, ShieldAlert, Signature, Siren, Stethoscope, TriangleAlert, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { FollowItem } from '@/kit/follow';
import { HealthLines } from '@/kit/Health';
import { day } from '@/kit/money';
import { NoteForm } from '@/kit/NoteForm';
import { NextRound } from '@/kit/nextperson';
import type { CentreFrame } from '@/kit/page';
import { Parts, Story as Lines, Trends } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const when = (at: string) => (at.length > 10 ? `${day(at.slice(0, 10))}, ${at.slice(11)}` : day(at));

/** The doctor reads it, and signs it too or sends it back. */
function Second({ e, base }: { e: Entry; base: string }) {
    const c = e.note!.check!;
    const form = useForm({ agree: true, words: '' });
    const answer = (agree: boolean) => { form.transform((d) => ({ ...d, agree })); form.post(`${base}/notes/${e.id}/check`, { preserveScroll: true, preserveState: 'errors' }); };
    const look = { waits: ['day', Hourglass, 'Waits for a doctor'], agreed: ['money', BadgeCheck, `Signed by ${c.doctor} too`], change: ['store', Undo2, `${c.doctor} asks for a change`] } as const;
    const [area, Icon, words] = look[c.state];
    return (
        <div data-area={area} className="grid gap-2 rounded-2xl bg-k-tint p-3.5">
            <p className="flex items-start gap-2"><Icon size={20} aria-hidden className="mt-0.5 shrink-0 text-k-ink" /><span className="min-w-0 break-words"><b>{words}</b>{c.at && <span className="block text-mute">{when(c.at)}</span>}</span></p>
            {c.question && <p className="break-words"><b>Question:</b> {c.question}</p>}
            {c.answer && <p className="break-words"><b>Answer:</b> {c.answer}</p>}
            {c.mayAnswer && (
                <form noValidate className="grid gap-2.5" onSubmit={(ev) => { ev.preventDefault(); answer(true); }}>
                    <Field label="Your words" unit="needed when you send it back" htmlFor={`check-${e.id}`} error={form.errors.words}><input id={`check-${e.id}`} autoComplete="off" maxLength={500} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors(); }} /></Field>
                    <div className="flex flex-wrap gap-2.5"><Button quiet icon={Undo2} disabled={form.processing} onClick={() => answer(false)}>Send it back</Button><Button type="submit" icon={Signature} className="flex-1 sm:flex-none" disabled={form.processing}>Sign it too</Button></div>
                </form>
            )}
        </div>
    );
}

/** Below a note: who reads it, the older versions, and what the writer can do. */
function UnderNote({ e, base, onCorrect }: { e: Entry; base: string; onCorrect: (e: Entry) => void }) {
    const [old, setOld] = useState(false);
    const n = e.note;
    if (!n || n.locked) return null;
    return (
        <div className="mt-3 grid gap-2.5">
            {n.check && <Second e={e} base={base} />}
            <p className="flex flex-wrap gap-1.5">{n.closed && <Pill area="control" icon={EyeOff}>Only you</Pill>}{n.open && <Pill area="money" icon={Eye}>The patient can read it</Pill>}</p>
            {n.late && <p><b>Written later,</b> on {when(n.signed)}: {n.late}</p>}
            {n.older[0] && <p><b>Corrected</b> on {when(n.signed)}: {n.older[0].why}</p>}
            {old && n.older.map((o) => <div key={o.id} className="rounded-2xl bg-[#f1f4fa] p-3.5"><p className="text-mute">Older version, signed {when(o.at)}</p><Parts parts={o.parts} crossed /></div>)}
            <div className="flex flex-wrap gap-2">
                {n.older.length > 0 && <Button quiet className="!min-h-11 !px-3.5 !text-base" aria-expanded={old} onClick={() => setOld(!old)}>{old ? 'Hide the old version' : 'Show the old version'}</Button>}
                {n.mine && <Button quiet icon={Pencil} className="!min-h-11 !px-3.5 !text-base" aria-label={`Correct the note of ${when(e.at)}`} onClick={() => onCorrect(e)}>Correct</Button>}
                {n.mine && !n.closed && <Button quiet icon={n.open ? EyeOff : Eye} className="!min-h-11 !px-3.5 !text-base" aria-label={`${n.open ? 'Close' : 'Open'} the note of ${when(e.at)} for the patient`} onClick={() => router.put(`${base}/notes/${e.id}/open`, { open: !n.open }, { preserveScroll: true })}>{n.open ? 'Close for the patient' : 'Let the patient read it'}</Button>}
            </div>
        </div>
    );
}

/** A result in the story: what is with it now, and the way to it. */
function UnderResult({ e }: { e: Entry }) {
    const s = resultSays(e.result!);
    return <p className="mt-2 flex flex-wrap items-center gap-2"><Pill area={s.area} icon={s.area === 'support' ? CircleAlert : undefined}>{s.words}</Pill><Button quiet={!e.result!.call} className="!min-h-11 !px-3.5 !text-base" aria-label={`Read ${e.title} of ${when(e.at)}`} onClick={() => router.visit(`/centre/tests/results/${e.id}`)}>Read</Button></p>;
}

/** The conclusion of the radiologist stands above. Here: does somebody still have to read it? */
function UnderPicture({ e }: { e: Entry }) {
    const r = e.report;
    return <p className="mt-2 flex flex-wrap items-center gap-2">{r ? <Pill area={r.call ? 'store' : r.again || !r.seen ? 'day' : 'money'} icon={r.call ? CircleAlert : undefined}>{r.call ? 'Cannot wait' : r.again ? 'Looked at again' : r.seen ? 'Report read' : 'New report'}</Pill> : <Pill area="setup">No report yet</Pill>}{r && <span className="text-mute">Report by {r.by}</span>}<Button quiet={!r?.call} className="!min-h-11 !px-3.5 !text-base" aria-label={`Open the picture of ${when(e.at)}`} onClick={() => router.visit(`/centre/imaging/orders/${e.id}`)}>{r ? 'Open the report' : 'Open the picture'}</Button></p>;
}

/** What is new, what waits, and what has to be done later. */
function Waiting({ o, results, today, patient }: { o: StoryOrders; results: Entry[]; today: string; patient: string }) {
    const fresh = results.filter((e) => e.result && (e.result.call || !e.result.seen));
    return (
        <>
            <Card area="support" title="Results" note={o.tests ? 'New ones and what waits. All of them stand in the story' : 'Your role does not see results'}>
                {fresh.length > 0 && <ul className="mb-3 grid gap-2.5">{fresh.map((e) => <li key={e.id} className={`rounded-2xl border-[1.5px] p-3 ${e.result!.call ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><b className="font-head text-lg break-words">{e.title}</b>{e.text && <p className="break-words">{e.text}</p>}<UnderResult e={e} /></li>)}</ul>}
                {o.waiting.length > 0 && <ul className="grid gap-2">{o.waiting.map((w) => <li key={w.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{w.what}</b>{w.urgent && ', urgent'}<span className="block text-mute">Ordered {day(w.at)}</span></span>{w.kind === 'test' ? <Pill area={sampleArea({ state: w.state as SampleState, late: false })}>{sampleSays({ state: w.state as SampleState, late: false })}</Pill> : <Pill area={imageArea({ state: w.state as ImageState, late: false })}>{imageSays({ state: w.state as ImageState, late: false })}</Pill>}</li>)}</ul>}
                {!fresh.length && !o.waiting.length && <p>Nothing new, and nothing waits.</p>}
                {o.tests && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/tests/patients/${patient}`)}>All tests</Button>}
            </Card>
            {o.follow.length > 0 && <Card area="day" title="Do not forget" note="Open for this patient"><ul className="grid gap-2.5">{o.follow.map((r) => <FollowItem key={r.id} r={r} people={o.people} today={today} name={false} />)}</ul></Card>}
        </>
    );
}

/** Everything about the care of one patient, and the note next to it. */
export default function Story({ patient, today, visit, next, told, allergies: known, urgent, levels, draft, closedFirst, entries, more, shared, help, templates, second, orders, round, nextRound, ...frame }: CentreFrame & StoryPage) {
    const page: StoryPage = { patient, today, visit, next, told, allergies: known, urgent, levels, draft, closedFirst, entries, more, shared, help, templates, second, orders, round };
    const base = `/centre/patients/${patient.id}`;
    const [form, setForm] = useState<'none' | 'new' | Entry>(draft || help?.mine || new URLSearchParams(window.location.search).has('listen') || visit?.state === 'inside' ? 'new' : 'none');
    const far = farNow(entries, levels.on);
    const notes = entries.filter((e) => e.kind === 'note');
    const visits = entries.filter((e) => e.kind === 'visit');
    const allergies = [...(known?.map((a) => `${a.words} (${allergyFrom[a.from]}, ${day(a.day)})`) ?? []), ...(shared?.allergies.map((a) => [a.name, a.what].filter(Boolean).join(', ')) ?? [])];
    const now = shared?.medicines.filter((m) => !m.ended) ?? [];
    const write = (f: 'new' | Entry) => { setForm(f); window.scrollTo(0, 0); };
    return (
        <CentreShell at="patients" title="Story and notes" frame={frame} night={!!round}>
            {nextRound && form === 'none' && <NextRound n={nextRound} main />}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{patient.name}</h2><p className="mt-1 text-lg">{patient.age} years old, born {day(patient.birthDate)}, file {patient.number}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">{round && <Button quiet icon={ArrowLeft} className="min-h-14" onClick={() => router.visit(`/centre/stays/${round}/round`)}>The round</Button>}{frame.can.care && <Button quiet icon={HeartPulse} className="min-h-14" onClick={() => router.visit(`${base}/care`)}>Vitals and treatment</Button>}{frame.can.prescribe && <Button quiet icon={ScrollText} className="min-h-14" onClick={() => router.visit(`${base}/scripts/new`)}>Prescription</Button>}{frame.talks !== null && !patient.unchecked && <Button quiet icon={MessagesSquare} className="min-h-14" onClick={() => router.visit(`${base}/ask`)}>Ask a doctor</Button>}{form === 'none' && <Button quiet={!!nextRound} icon={NotebookPen} className="min-h-14" onClick={() => write('new')}>Write a note</Button>}</div>
            </section>
            {patient.unchecked && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>Check who this is.</b> Ask for the name and birth date before you go on.</p>}
            {urgent && <p className="mt-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><Siren size={28} aria-hidden className="shrink-0 text-bad" /><span><b>{urgent.urgency === 'now' ? 'Needs help now.' : 'Cannot wait long.'}</b> {urgent.because}</span></p>}
            {allergies.length > 0 && <p className="mt-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><ShieldAlert size={28} aria-hidden className="shrink-0 text-bad" /><span><b>Allergies:</b> {allergies.join('; ')}. Ask again before you give anything.</span></p>}
            {allergies.length === 0 && <p className="mt-4 flex items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 text-lg"><ShieldAlert size={28} aria-hidden className="shrink-0" /><span><b>Allergies are not known here.</b> Ask before you give anything.</span></p>}
            {far.length > 0 && <p role="alert" className="mt-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><TriangleAlert size={28} aria-hidden className="shrink-0 text-bad" /><span><b>{far.join(', ')}.</b> {levels.words['3']}.{levels.test && ' Test levels, no doctor has approved them.'}</span></p>}
            <Tiles tiles={[
                { area: 'day', icon: NotebookPen, value: String(notes.length), label: 'Notes', note: notes[0] ? `Last ${when(notes[0].at)}` : 'None yet' },
                { area: 'centres', icon: Stethoscope, value: String(visits.length), label: 'Visits', note: visits[0] ? `Last ${when(visits[0].at)}` : 'None yet' },
                { area: 'control', icon: CalendarDays, value: next ? day(next.at.slice(0, 10)) : 'None', label: 'Next visit', note: next ? `${next.at.slice(11)}, ${next.what}` : 'Nothing booked' },
                { area: 'store', icon: BookHeart, value: shared ? 'Open' : 'Closed', label: 'Health passport', note: shared ? `Until ${shared.until}` : 'Only the patient opens it' },
            ]} />
            <div className={`mt-4 grid items-start gap-4 ${form === 'none' ? 'lg:grid-cols-2' : 'lg:grid-cols-[1.25fr_1fr]'}`}>
                {form !== 'none' && <NoteForm key={typeof form === 'string' ? 'new' : form.id} page={page} old={typeof form === 'string' ? undefined : form} onBack={() => setForm('none')} />}
                <div className={`grid min-w-0 gap-4 ${form === 'none' ? 'lg:col-span-2 lg:grid-cols-2' : ''}`}>
                    {told && <Card area="store" title="Written by the patient" note="Before the visit. Ask again before you rely on it."><HealthLines health={told} /></Card>}
                    {shared?.shows.includes('basics') && <Card area="money" title="Medicines" note="Shared by the patient, not checked">{now.length === 0 ? <p>Nothing written down.</p> : <ul className="grid gap-2.5">{now.map((m) => <li key={m.id} className="rounded-2xl border-[1.5px] border-line p-3"><b className="font-head text-lg break-words">{m.name}</b><span className="block break-words">{[m.how, m.from && `from ${m.from}`].filter(Boolean).join(', ')}</span></li>)}</ul>}</Card>}
                    {orders ? <Waiting o={orders} results={entries.filter((e) => e.kind === 'test')} today={today} patient={patient.id} /> : <Card area="support" title="Results" note="What waits and what is urgent"><p className="flex items-start gap-3"><FlaskConical aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Laboratory results do not come in here yet. Look for them where you look today.</span></p>{frame.lab != null && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/tests/patients/${patient.id}`)}>Where are the samples?</Button>}</Card>}
                    <Card area="centres" title="From other doctors" note={shared ? 'Marked with the name of the other centre. This may not be all.' : 'Only when the patient shares it'}><Button quiet icon={BookHeart} className="w-full" onClick={() => router.visit(`${base}/passport`)}>{shared ? 'Open the health passport' : 'Ask for the health passport'}</Button></Card>
                </div>
            </div>
            <Trends entries={entries} from={shared?.shows.includes('vitals') ? 'from all centres' : 'measured here'} note="Judge each value yourself." />
            <Lines title="The story" entries={entries} find paperAt={`${base}/passport/papers`} more={more ? 'The newest 200 lines are shown.' : null} actions={(e) => e.kind === 'advice' && frame.talks !== null ? <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-label={`Open the question of ${when(e.at)}`} onClick={() => router.visit(`/centre/talks/${e.id}`)}>Open the question</Button> : e.kind === 'script' && e.centre === frame.centre.name ? <Button quiet className="mt-2 !min-h-11 !px-3.5 !text-base" aria-label={`Open the prescription of ${when(e.at)}`} onClick={() => router.visit(`/centre/scripts/${e.id}`)}>Open the prescription</Button> : e.kind === 'test' && e.result ? <UnderResult e={e} /> : e.kind === 'picture' ? <UnderPicture e={e} /> : <UnderNote e={e} base={base} onCorrect={write} />} />
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>Everybody who opens this page is written down. The desk does not see notes.</span></p>
            {frame.can.patients && <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit(base)}>File of the patient</Button>}
        </CentreShell>
    );
}
