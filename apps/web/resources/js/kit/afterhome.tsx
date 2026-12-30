import { doorWords, myAnswer, partWords, thingWords, type AfterAnswer, type MyAfter, type NextDoor, type NextReport } from '@bwm/domain/after-home';
import { newKey } from '@bwm/domain/bill';
import { dial } from '@bwm/domain/going-home';
import { lineWords } from '@bwm/domain/stay-medicines';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleX, HeartPulse, Phone, Stethoscope } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { shortDay } from '@/kit/MyShell';
import { Chips, small } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const clock = (at: string) => `${shortDay(at.slice(0, 10))}, ${at.slice(11)}`;

/** One report, for whoever reads it: the hospital, the patient, the next doctor. */
export function ReportWords({ r, mine = false }: { r: NextReport; mine?: boolean }) {
    const m = r.medicines;
    const part = (title: string, key: string, body: ReactNode) => <section key={key} className="border-t border-line pt-3 first:border-0 first:pt-0"><h3 className="font-head text-lg font-bold">{title}</h3>{body}</section>;
    return (
        <div className="grid gap-3">
            {r.asks.length > 0 && <section className="rounded-2xl bg-k-tint p-3.5"><h3 className="font-head text-lg font-bold">{mine ? t`What we ask the next doctor to do` : 'What we ask you to do'}</h3><ul className="mt-1.5 grid gap-1.5">{r.asks.map((a, i) => <li key={i} className="flex items-start gap-2.5 break-words"><span aria-hidden className="mt-2.5 size-2 shrink-0 rounded-full bg-k" /><span className="min-w-0">{a.day && <b>{mine ? t`Until ${shortDay(a.day)}` : `Until ${shortDay(a.day)}`}: </b>}{a.words}</span></li>)}</ul></section>}
            {r.parts.map((p) => part(mine ? partWords(p.key) : p.title, p.key, <p className="mt-1 break-words whitespace-pre-line">{p.words}</p>))}
            {part(mine ? t`Your medicines` : 'Medicines at home', 'medicines', !m ? <p className="mt-1">{mine ? t`There is no list yet.` : <b>No list was released. Ask the hospital, and do not read this as "none".</b>}</p> : <>{m.old && !mine && <p className="mt-1 font-bold">Something changed after this list was written. Ask the hospital which one counts.</p>}<ul className="mt-1 grid gap-1.5">{m.lines.map((l, i) => <li key={i} className="break-words"><b>{l.name}</b>, {lineWords(l.state as 'go')}{l.how && `. ${l.how}`}{l.for && <span className="block text-mute">{l.for}</span>}</li>)}</ul></>)}
            {part(mine ? t`Whom the doctor calls` : 'Questions? Call', 'contact', <p className="mt-1 break-words">{r.contact.name}: <a className="inline-flex min-h-11 items-center font-bold whitespace-nowrap underline" href={dial(r.contact.phone)}>{r.contact.phone}</a></p>)}
        </div>
    );
}

function Questions({ q, path }: { q: NonNullable<MyAfter['questions']>; path: string }) {
    const form = useForm({ rule: q.rule, answers: {} as Record<string, AfterAnswer>, words: '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/after`, { onSuccess: () => window.scrollTo(0, 0) }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{t`Do you feel very ill now?`}</b> {t`Do not write here. Call. The numbers stand on this page.`}</p>
            {q.list.map((l) => <div key={l.key} className="rounded-2xl border-[1.5px] border-line p-3.5"><Chips label={l.words} options={(['yes', 'no', 'unknown'] as AfterAnswer[]).map((a) => [a, myAnswer(a)])} value={form.data.answers[l.key] ?? ''} onPick={(a) => { form.setData('answers', { ...form.data.answers, [l.key]: a as AfterAnswer }); form.clearErrors(`answers.${l.key}` as never); }} error={errors[`answers.${l.key}`]} /></div>)}
            <Field label={t`Do you want to tell us more?`} unit={t`can stay empty`} htmlFor="after-words" error={errors.words}><textarea id="after-words" rows={2} maxLength={600} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <Button type="submit" className="min-h-14" disabled={form.processing}>{t`Send it`}</Button>
        </form>
    );
}

/** How is it at home? An answer that worries says "call" at once, and does not wait for a person who reads it. */
export function HowAreYou({ a, path, numbers }: { a: MyAfter; path: string; numbers: { title: string; number: string }[] }) {
    const s = a.said;
    if (a.questions) return <Card area="support" title={t`How are you at home?`} note={t`A few short questions of the hospital`} className="mb-4 print:hidden"><Questions key={a.questions.rule} q={a.questions} path={path} /></Card>;
    if (!s) return null;
    const waits = s.look && !s.phone && !s.seen;
    return (
        <Card area={waits ? 'store' : 'support'} title={waits ? t`Please call now` : t`How are you at home?`} note={s.phone ? t`You talked with the hospital, ${clock(s.at)}` : t`You answered, ${clock(s.at)}`} className="mb-4 print:hidden">
            {waits && <div className="mb-3 grid gap-3"><p className="text-lg"><b>{t`One of your answers can mean that you need help.`}</b> {t`Do not wait for us.`}</p><div className="flex flex-wrap gap-2.5">{numbers.map((n) => <a key={`${n.title}${n.number}`} href={dial(n.number)} className="flex min-h-14 flex-1 basis-52 items-center gap-3 rounded-2xl bg-bad px-4 py-2 font-semibold break-words text-white"><Phone size={24} aria-hidden className="shrink-0" /><span className="min-w-0">{n.title}<b className="num block font-head text-xl">{n.number}</b></span></a>)}</div></div>}
            <details><summary className="min-h-11 cursor-pointer py-2 font-semibold">{t`What you said`}</summary><ul className="grid gap-1.5">{s.answers.map((x, i) => <li key={i} className="break-words">{x.words} <b>{myAnswer(x.answer)}</b></li>)}</ul>{s.words && <p className="mt-2 break-words">"{s.words}"</p>}</details>
            {s.agreed && <p className="mt-2 rounded-2xl bg-k-tint p-3.5 break-words"><b>{t`What we agreed:`}</b> {s.agreed}</p>}
            {s.seen && <p className="mt-2 flex items-start gap-2 font-semibold"><Check size={22} aria-hidden className="shrink-0 text-good" />{t`${s.seen.by} has looked at it, ${clock(s.seen.at)}`}</p>}
            {!waits && <p className="mt-2 text-mute">{t`Has something changed? Then please call.`}</p>}
        </Card>
    );
}

export function MyThings({ a }: { a: MyAfter }) {
    if (a.things.length === 0) return null;
    return (
        <Card area="day" title={t`Things for your home`}><ul className="grid gap-3">{a.things.map((x) => <li key={x.id} className="border-b border-line pb-3 break-words last:border-0 last:pb-0"><b className="font-head text-lg">{x.name}</b><span className="block">{thingWords(x.state)}{x.needed && ['wanted', 'asked'].includes(x.state) && `, ${shortDay(x.needed)}`}</span>{x.back && x.state !== 'back' && <span className="block">{t`It goes back on ${shortDay(x.back)}`}</span>}{(x.from || x.phone) && <span className="block text-mute">{x.from}{x.phone && <> <a className="inline-flex min-h-11 items-center font-semibold whitespace-nowrap underline" href={dial(x.phone)}>{x.phone}</a></>}</span>}</li>)}</ul></Card>
    );
}

function Doctor({ d, path, priv }: { d: NextDoor; path: string; priv: boolean }) {
    const [busy, setBusy] = useState(false);
    const say = (answer: 'yes' | 'no' | 'stop') => router.post(`${path}/doctors/${d.id}/${answer}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <li className="grid gap-2 rounded-2xl bg-k-tint p-3.5"><p className="flex items-start gap-3"><Stethoscope size={24} aria-hidden className="mt-0.5 shrink-0 text-k" /><span className="min-w-0 break-words"><b className="font-head text-lg">{d.who.name}</b><span className="block">{d.who.practice}</span></span></p><p>{doorWords(d)}</p>
            {d.state === 'asked' && <>{priv && <p className="rounded-2xl bg-white p-3"><b>{t`It tells something very private.`}</b> {t`Read it well before you decide.`}</p>}<p className="text-mute">{t`Your yes counts only for this doctor and this report. If you say no, your care stays the same.`}</p><div className="flex flex-wrap gap-2.5"><Button icon={Check} className="flex-auto max-sm:w-full" disabled={busy} aria-label={`${t`Yes, this doctor may read it`}: ${d.who.name}`} onClick={() => say('yes')}>{t`Yes, this doctor may read it`}</Button><Button quiet className="flex-auto max-sm:w-full" disabled={busy} aria-label={t`No, not ${d.who.name}`} onClick={() => say('no')}>{t`No`}</Button></div></>}
            {['yes', 'open'].includes(d.state) && <Button quiet icon={CircleX} className={`${small} justify-self-start`} disabled={busy} aria-label={t`Stop it: ${d.who.name}`} onClick={() => say('stop')}>{t`Stop it`}</Button>}</li>
    );
}

/** The patient reads exactly what goes out, and decides who gets it. */
export function MyReport({ a, path }: { a: MyAfter; path: string }) {
    const r = a.report;
    const [open, setOpen] = useState(false);
    if (!r) return null;
    const asked = r.doors.some((d) => d.state === 'asked');
    return (
        <Card area="control" title={t`The report for your next doctor`} note={t`Signed by ${r.signed!.by}, ${shortDay(r.signed!.at.slice(0, 10))}`} action={asked ? <Pill area="day">{t`Your answer`}</Pill> : undefined}>
            <p className="mb-3">{t`It is written for doctors. Is a word not clear? Ask us.`}</p>
            <Button quiet icon={HeartPulse} aria-expanded={open} onClick={() => setOpen(!open)}>{open ? t`Close the report` : t`Read the report`}</Button>
            {open && <div className="mt-4"><ReportWords r={r} mine /></div>}
            {r.doors.length > 0 && <ul className="mt-4 grid gap-3">{r.doors.map((d) => <Doctor key={d.id} d={d} path={path} priv={r.private} />)}</ul>}
        </Card>
    );
}
