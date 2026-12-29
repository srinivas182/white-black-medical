import { newKey } from '@bwm/domain/bill';
import { operationLook, type OperationFile as File, type SheetQuestion } from '@bwm/domain/before-operation';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, Clock, FolderOpen, Phone, UtensilsCrossed, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const say = (a: string) => (a === 'yes' ? 'Yes' : a === 'no' ? 'No' : a === 'unknown' ? 'Does not know' : a);
const tells = (q: SheetQuestion, a: string) => (q.kind === 'yesno' ? a === 'unknown' || a === q.tell : q.tell === 'yes');
const steps = { answers: 'answered the questions', times: 'knows the hours', read: 'has read it', ask: 'asked', no: 'does not want it', again: 'prepares again', seen: 'looked after it', reply: 'answered' } as const;

function Time({ f, onDone }: { f: File; onDone: () => void }) {
    const form = useForm({ day: f.at?.slice(0, 10) ?? f.day, time: f.at?.slice(11) ?? '' });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-white p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ at: d.day && d.time ? `${d.day} ${d.time}` : null }) as never); form.post(`/centre/operations/${f.id}/time`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Day it begins" htmlFor="new-day" error={errors.at}><input id="new-day" type="date" min={f.day} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field><Field label="Time it begins" unit="empty: nobody knows" htmlFor="new-time"><input id="new-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} /></Field>
            <p className="sm:col-span-2">All hours without food move with it. The patient has to read them again.</p><div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Change the time</Button></div>
        </form>
    );
}

/** What somebody says by phone. The same questions, and the name of who said it. */
function Write({ f, onDone }: { f: File; onDone: () => void }) {
    const form = useForm<{ sheet: string; key: string; told: string; answers: Record<string, string> }>({ sheet: f.sheet, key: newKey(), told: '', answers: f.answers?.said ?? {} });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (k: string, v: string) => { form.setData('answers', { ...form.data.answers, [k]: v }); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/operations/${f.id}/answers`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Who tells you?" unit="for example the patient, by phone" htmlFor="told" error={errors.told}><input id="told" maxLength={100} autoComplete="off" value={form.data.told} onChange={(e) => { form.setData('told', e.target.value); form.clearErrors(); }} /></Field>
            {f.questions.map((q) => (q.kind === 'yesno' ? <Chips key={q.key} label={q.words} about={q.words} options={[['yes', 'Yes'], ['no', 'No'], ['unknown', 'Does not know']]} value={(form.data.answers[q.key] ?? '') as 'yes' | ''} onPick={(v) => put(q.key, v)} error={errors[`answers.${q.key}`]} /> : <Field key={q.key} label={q.words} htmlFor={`w-${q.key}`} error={errors[`answers.${q.key}`]}><textarea id={`w-${q.key}`} rows={2} maxLength={400} value={form.data.answers[q.key] ?? ''} onChange={(e) => put(q.key, e.target.value)} /></Field>))}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Reply({ f, a }: { f: File; a: File['asks'][number] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '', talked: false as boolean, key: newKey() });
    const send = (talked: boolean) => { form.transform((d) => ({ ...d, talked })); form.post(`/centre/operations/${f.id}/reply/${a.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); };
    return (
        <li className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><p className="font-head text-lg font-bold break-words">{a.words}</p><p className="text-mute">{a.by}, {clock(a.at)}</p>
            {a.reply ? <p className="rounded-2xl bg-k-tint p-3 break-words">{a.reply.words ?? 'They talked about it.'} <span className="block text-mute">{a.reply.by}, {clock(a.reply.at)}</span></p> : f.on && (open ? <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send(false); }}><Field label="Your answer" unit="in simple words, the patient reads it" htmlFor={`reply-${a.id}`} error={form.errors.words}><textarea id={`reply-${a.id}`} rows={2} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Send the answer</Button></div></form>
                : <div className="flex flex-wrap gap-2.5"><Button className={small} aria-label={`Answer: ${a.words}`} onClick={() => setOpen(true)}>Answer</Button><Button quiet className={small} disabled={form.processing} aria-label={`We talked about it: ${a.words}`} onClick={() => send(true)}>We talked about it</Button></div>)}
        </li>
    );
}

/** One person before an operation. What needs somebody stands on top. */
export default function OperationFile({ file: f, ...frame }: CentreFrame & { file: File }) {
    const [does, setDoes] = useState<'time' | 'off' | 'write' | 'knows' | 'seen' | 'refused' | null>(null);
    const look = operationLook({ ...f.state, at: f.at });
    const back = () => setDoes(null);
    const need = f.questions.filter((q) => f.answers && tells(q, f.answers.said[q.key] ?? ''));
    const rest = f.questions.filter((q) => !need.includes(q));
    const row = (q: SheetQuestion, bad: boolean) => <div key={q.key} className={bad ? 'rounded-2xl border-2 border-bad bg-[#fff5f6] p-3' : 'border-b border-line pb-2.5 last:border-0'}><dt className="break-words">{q.words}</dt><dd className="font-head text-lg font-bold break-words">{say(f.answers!.said[q.key] ?? '')}</dd></div>;
    return (
        <CentreShell at="operations" title="Before the operation" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/operations')}>All</Button><Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/coming/${f.plan}`)}>The stay</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{f.patient.name}</h2><p className="mt-1 text-lg break-words">{f.name}. {f.at ? `Begins ${clock(f.at)}` : `${day(f.day)}, nobody has said the time yet`}</p><p>File {f.patient.number}, {f.patient.age} years, born {day(f.patient.birthDate)}</p></div><Pill area={look.area}>{look.words}</Pill></div>
                {f.on && (does === 'time' ? <Time f={f} onDone={back} /> : does === 'off' ? <div className="mt-4 flex flex-wrap items-center gap-2.5 rounded-2xl bg-white p-4"><p className="min-w-48 flex-1">Take it off the list? The stay stays planned.</p><Button quiet onClick={back}>Back</Button><Button onClick={() => router.post(`/centre/operations/${f.id}/off`)}>Take it off</Button></div> : <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Clock} onClick={() => setDoes('time')}>{f.at ? 'Another time' : 'Say the time'}</Button>{f.patient.phone && <a href={`tel:${f.patient.phone}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-4 font-semibold"><Phone size={20} aria-hidden />Call</a>}<Button quiet icon={X} onClick={() => setDoes('off')}>Not planned any more</Button></div>)}</section>
            {!f.inApp && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>This person is not in the app.</b> Read the questions by phone, and say the hours aloud.</p>}
            {f.child && <p className="mt-4 rounded-2xl bg-[#e8ecff] p-4"><b>Younger than 18.</b> Who has to say yes, and who has to be there, your hospital has settled with a lawyer. This page does not decide it.</p>}
            {f.refused && <Card area="store" title="Does not want this operation" note={`${f.refused.by}, ${clock(f.refused.at)}`} className="mt-4"><p className="text-lg break-words">{f.refused.words || 'No reason was written. Nobody has to give one.'}</p>{f.refused.seen.map((m, i) => <p key={i} className="mt-2 break-words"><b>{m.by}, {clock(m.at)}:</b> {m.words}</p>)}{f.on && (does === 'refused' ? <WordsForm path={`/centre/operations/${f.id}/seen/${f.refused.id}`} name="words" more={{ key: newKey() }} label="What did you talk about?" button="Write it down" onDone={back} /> : <Button className="mt-3" onClick={() => setDoes('refused')}>I have talked with this person</Button>)}</Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="Answers from home" note={f.answers ? `${f.answers.by}, ${clock(f.answers.at)}` : undefined}>
                        {does === 'write' ? <Write f={f} onDone={back} /> : f.questions.length === 0 ? <p>Your hospital asks nothing for this operation.</p> : f.answers ? <>
                            {need.length > 0 && <div className="mb-4"><p className="mb-2 flex items-center gap-2 font-semibold"><CircleAlert size={20} aria-hidden className="text-bad" />Your hospital wants somebody to look at this</p><dl className="grid gap-2.5">{need.map((q) => row(q, true))}</dl>{f.answers.seen.map((m, i) => <p key={i} className="mt-2 break-words"><b>{m.by}, {clock(m.at)}:</b> {m.words}</p>)}{f.on && (does === 'seen' ? <WordsForm path={`/centre/operations/${f.id}/seen/${f.answers.id}`} name="words" more={{ key: newKey() }} label="What did you do?" button="Write it down" onDone={back} /> : <Button quiet={f.state.unseen === null} className="mt-3" onClick={() => setDoes('seen')}>{f.state.unseen === null ? 'Add something' : 'I have looked after it'}</Button>)}</div>}
                            <dl className="grid gap-2.5">{rest.map((q) => row(q, false))}</dl></> : <p>Nothing yet.</p>}
                        {does !== 'write' && f.on && f.questions.length > 0 && <Button quiet className={`${small} mt-3`} onClick={() => setDoes('write')}>Write down what the person says</Button>}
                    </Card>
                    <Card area="control" title="Questions of the patient">{f.asks.length === 0 ? <p>None yet.</p> : <ul className="grid gap-2.5">{f.asks.map((a) => <Reply key={a.id} f={f} a={a} />)}</ul>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card area="store" title="Hours without food and drink" note={f.state.times ? 'This person knows them' : 'This person has not said yet that they are clear'}>{f.stops.length === 0 ? <p>Your hospital has written none for this operation.</p> : <ul className="grid gap-2">{f.stops.map((s) => <li key={s.key} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2 last:border-0"><b className="break-words">{s.words}</b><span>{s.until ? `until ${clock(s.until)}` : 'no time yet'}</span></li>)}</ul>}
                        {f.on && f.at && f.stops.length > 0 && !f.state.times && (does === 'knows' ? <WordsForm path={`/centre/operations/${f.id}/times`} name="told" more={{ sheet: f.sheet, at: Math.floor(f.stops[0]!.stamp! + f.stops[0]!.minutes * 60), key: newKey() }} label="To whom did you say it?" button="Write it down" onDone={back} /> : <Button quiet icon={UtensilsCrossed} className="mt-3" onClick={() => setDoes('knows')}>I have said the hours by phone</Button>)}
                        <p className="mt-3 text-mute">{f.told ? (f.reminded ? 'The reminder went out.' : 'The message went out, the reminder comes before the first hour.') : 'A message goes out in the next hour of the day.'}</p></Card>
                    <Card area="support" title="What was read"><p>{f.state.read ? <>Read in <b>{f.state.read}</b>.</> : 'Not read yet.'} That is no consent. Talk with the patient, and write the consent as your hospital does it.</p></Card>
                    <Card title="Every step">{f.lines.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{f.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0"><b>{l.by}</b> {steps[l.kind]}{l.lang && ` in ${l.lang}`}{l.words && `: ${l.words}`}<span className="block text-mute">{clock(l.at)}{l.old && ', about an older version'}</span></li>)}</ul>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
