import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { shownCode, type FiledItem, type ScriptFile } from '@bwm/domain/script';
import { tooEarly, type PharmacyNext } from '@bwm/domain/repeat';
import { Head, router, useForm } from '@inertiajs/react';
import { Ban, Check, CircleCheck, Clock, KeyRound, LogOut, MessageCircleQuestion, PenLine, Phone, ShieldAlert, ShieldCheck, TriangleAlert } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { todayHere } from '@/kit/special';
import { ParcelCard, type Who } from '@/kit/parcel';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

type File = Omit<ScriptFile, 'id' | 'number'>;
const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;

function Frame({ children, colour }: { children: ReactNode; colour?: string | null }) {
    return <main data-area="money" style={ownStyle(colour)} className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="Check a prescription" />{children}</main>;
}

function Door({ code }: { code: string }) {
    const form = useForm({ code: code ? shownCode(code) : '', born: '' });
    return (
        <Frame>
            <div className="mx-auto max-w-xl">
                <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For pharmacies</p></div></header>
                <Notice message={useMessage()} />
                <section className="hero rounded-3xl p-6 sm:p-8">
                    <h1 className="text-4xl">Check a prescription</h1><p className="mt-2 text-lg">You need no account. You see one prescription, for half an hour.</p>
                    <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/rx/open'); }}>
                        <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                        <Field label="Birth date of the patient" htmlFor="born" error={form.errors.born}><input id="born" type="date" value={form.data.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors(); }} /></Field>
                        <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                    </form>
                </section>
                <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Check the ID of the patient as you always do. The code stands on the paper or on the phone of the patient.</span></p>
            </div>
        </Frame>
    );
}

function Give({ i, n, who, line, onDone }: { i: FiledItem; n: number; who: Who; line: PharmacyNext['lines'][number]; onDone: () => void }) {
    const most = Math.min(i.left - line.held, i.quantity);
    const form = useForm({ item: n, amount: String(most), pharmacy: who.pharmacy ?? '', pharmacist: who.pharmacist ?? '', registration: who.registration ?? '', note: '', real: false as boolean, key: newKey() });
    const field = (k: 'amount' | 'pharmacy' | 'pharmacist' | 'registration' | 'note') => ({ id: `${k}-${n}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/rx/give', { preserveScroll: 'errors', onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') { onDone(); window.scrollTo(0, 0); } } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="How many do you give?" unit={`${i.unit}, at most ${most}`} htmlFor={`amount-${n}`} error={form.errors.amount}><input {...field('amount')} inputMode="numeric" autoComplete="off" maxLength={4} /></Field>
                <Field label="Pharmacy and town" htmlFor={`pharmacy-${n}`} error={form.errors.pharmacy}><input {...field('pharmacy')} maxLength={100} autoComplete="organization" /></Field>
                <Field label="Your name" htmlFor={`pharmacist-${n}`} error={form.errors.pharmacist}><input {...field('pharmacist')} maxLength={80} autoComplete="name" /></Field>
                <Field label="Your number at the Pharmacy Council" htmlFor={`registration-${n}`} error={form.errors.registration}><input {...field('registration')} maxLength={30} autoComplete="off" /></Field>
                <div className="sm:col-span-2"><Field label="Remark" unit="for the doctor, for example another brand" htmlFor={`note-${n}`} error={form.errors.note}><input {...field('note')} maxLength={200} autoComplete="off" /></Field></div>
            </div>
            {tooEarly(line.due, todayHere()) && <p className="rounded-2xl bg-[#fff1cf] p-3">The next one is due on {day(line.due!)}. Earlier only with a reason in the remark.</p>}
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.real} onChange={(e) => { form.setData('real', e.target.checked); form.clearErrors('real'); }} className="!size-6 shrink-0" />I have checked that this prescription is real, and who the patient is</label>
            {form.errors.real && <p role="alert" className="font-semibold text-bad">{form.errors.real}</p>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Write down that it is given</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

function Ask({ who, onDone }: { who: Who; onDone: () => void }) {
    const form = useForm({ words: '', pharmacy: who.pharmacy ?? '', pharmacist: who.pharmacist ?? '', phone: who.phone ?? '', key: newKey() });
    const field = (k: 'words' | 'pharmacy' | 'pharmacist' | 'phone') => ({ id: `ask-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="mt-3 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/rx/ask', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') { onDone(); window.scrollTo(0, 0); } } }); }}>
            <Field label="Your question" htmlFor="ask-words" error={form.errors.words}><textarea {...field('words')} rows={3} maxLength={500} /></Field>
            <Field label="Pharmacy and town" htmlFor="ask-pharmacy" error={form.errors.pharmacy}><input {...field('pharmacy')} maxLength={100} /></Field>
            <Field label="Your name" htmlFor="ask-pharmacist" error={form.errors.pharmacist}><input {...field('pharmacist')} maxLength={80} /></Field>
            <Field label="Phone for the doctor" htmlFor="ask-phone" error={form.errors.phone}><input {...field('phone')} type="tel" maxLength={30} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" disabled={form.processing}>Send the question</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

/** What the pharmacist must know first, before reading anything. */
function verdict(f: File): { bad: boolean; title: string; text: string; icon: typeof Ban } {
    if (f.state === 'stopped') return { bad: true, icon: Ban, title: 'Stopped by the doctor. Give nothing', text: `${f.stopped?.why}, ${f.stopped ? when(f.stopped.at) : ''}` };
    if (f.state === 'given') return { bad: true, icon: CircleCheck, title: 'All of it has been given', text: 'The patient needs a new prescription.' };
    if (f.state === 'ended') return { bad: true, icon: Clock, title: 'Too old. Give nothing', text: 'It was not used in time. The patient needs a new prescription.' };
    if (f.signed === 'practice') return { bad: true, icon: Ban, title: 'Practice only. Give nothing', text: 'This was written for training. The signature is not real.' };
    if (f.seal && !f.seal.fits) return { bad: true, icon: TriangleAlert, title: 'The signature does not fit. Give nothing', text: 'Call the doctor.' };
    if (f.signed === 'paper') return { bad: false, icon: PenLine, title: 'Only with the paper, signed by hand', text: 'Look at the signature on the paper. It must be written with a pen. A photo or a copy does not count.' };
    return { bad: false, icon: ShieldCheck, title: 'Signed electronically, and not changed', text: `Certificate of ${f.seal?.by} from ${f.seal?.issuer}, accreditation ${f.seal?.accreditation}, ${f.seal ? when(f.seal.at) : ''}` };
}

export default function Rx({ open, code, who }: { open: { file: File; look: OwnLook; next: PharmacyNext } | null; code: string; who: Who | null }) {
    const [giving, setGiving] = useState<number | null>(null);
    const [asking, setAsking] = useState(false);
    const message = useMessage();
    if (!open) return <Door code={code} />;
    const { file: f, look, next } = open;
    const { prescriber: d, patient: p } = f;
    const v = verdict(f);
    const Icon = v.icon;
    return (
        <Frame colour={look.colour}>
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-4"><OwnLogo logo={look.logo} className="h-14 max-w-48 !p-0" /><div className="min-w-0"><h1 className="text-3xl break-words">{p.name}</h1><p className="text-mute">Prescription of {day(f.day)}</p></div></div><Button quiet icon={LogOut} onClick={() => router.post('/rx/close')}>Close it</Button></header>
            <Notice message={message} />
            <section className={`mb-4 flex items-start gap-4 rounded-3xl p-5 ${v.bad ? 'bg-[#fde7ea]' : f.signed === 'paper' ? 'bg-[#fff1cf]' : 'bg-[#e2f5ec]'}`}><Icon size={34} aria-hidden className="shrink-0" /><div className="min-w-0"><h2 className="text-2xl break-words">{v.title}</h2><p className="mt-1 text-lg break-words">{v.text}</p></div></section>
            <p className="mb-4 flex items-start gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><ShieldAlert size={28} aria-hidden className="shrink-0 text-bad" /><span className="min-w-0 break-words"><b>Allergies, as the doctor wrote:</b> {f.allergies}</span></p>
            {f.reasons.map((r) => <p key={r.words} className="mb-4 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4 text-lg"><TriangleAlert size={28} aria-hidden className="shrink-0" /><span className="min-w-0 break-words"><b>{r.words}.</b> The doctor has seen it and writes: {r.because}</span></p>)}
            <div className="grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4">{f.items.map((i, n) => (
                    <Card key={n} title={`${i.name} ${i.strength}`} note={`${i.form}, Schedule ${i.schedule}`}>
                        <p className="text-lg break-words">{i.how}</p>
                        <dl className="mt-3 grid gap-3 sm:grid-cols-3"><div><dt className="text-mute">Each time</dt><dd className="font-head text-xl font-bold">{i.quantity} {i.unit}</dd>{i.words && <dd>{i.words}</dd>}</div><div><dt className="text-mute">In all</dt><dd className="font-head text-xl font-bold">{i.times === 1 ? 'Once' : `${i.times} times`}</dd><dd>until {day(i.until)}</dd>{i.every && <dd>{i.every} days between two times</dd>}</div><div><dt className="text-mute">Still left</dt><dd className="font-head text-xl font-bold">{i.left} {i.unit}</dd>{next.lines[n]!.held > 0 && <dd>{next.lines[n]!.held} of it lie ready</dd>}{next.lines[n]!.due && <dd>next from {day(next.lines[n]!.due)}</dd>}</div></dl>
                        {i.given.length > 0 && <div className="mt-3 rounded-2xl bg-k-tint p-3"><p className="font-semibold">Given before</p><ul>{i.given.map((g) => <li key={g.id} className="break-words">{when(g.at)}: {g.amount}, {g.pharmacy}{g.note && `. ${g.note}`}</li>)}</ul></div>}
                        {!v.bad && i.left > next.lines[n]!.held && (giving === n ? <Give i={i} line={next.lines[n]!} n={n} who={who ?? {}} onDone={() => setGiving(null)} /> : <Button icon={Check} className="mt-4 max-sm:w-full" aria-label={`Give ${i.name}`} onClick={() => setGiving(n)}>Give this medicine</Button>)}
                    </Card>
                ))}</div>
                <div className="grid min-w-0 gap-4">
                    <ParcelCard key={`${next.parcel?.state}${next.parcel?.since}`} items={f.items} next={next} who={who ?? {}} alive={!v.bad} />
                    <Card area="centres" title="Patient"><p className="font-bold break-words">{p.name}</p><p>{p.age}, {p.sex}</p><p>ID number: {p.id || 'none in the file'}</p><p className="break-words">{p.address}</p></Card>
                    <Card area="support" title="Doctor"><p className="font-bold break-words">{d.name}</p><p>{d.qualification}</p><p>{land().offices.council.name} {d.registration}</p>{d.practice && <p>Practice {d.practice}</p>}<p className="mt-2 break-words">{d.centre}</p><p className="whitespace-pre-line">{d.address}</p>{d.phone && <a href={`tel:${d.phone}`} className="mt-1 inline-flex min-h-11 items-center gap-2 font-bold underline underline-offset-4"><Phone size={19} aria-hidden />{d.phone}</a>}<p className="mt-2 text-mute">The doctor typed the numbers. Compare them with the register of the {land().offices.council.name} when in doubt.</p></Card>
                    <Card area="day" title="Ask the doctor">
                        {f.questions.map((q) => <div key={q.id} className="mb-3 rounded-2xl bg-k-tint p-3"><p className="break-words">“{q.words}”</p>{q.answer ? <p className="mt-1 break-words"><b>{q.answeredBy || 'Answer'}:</b> {q.answer}</p> : <Pill area="day" icon={Clock}>No answer yet</Pill>}</div>)}
                        {asking ? <Ask who={who ?? {}} onDone={() => setAsking(false)} /> : <Button quiet icon={MessageCircleQuestion} className="w-full" onClick={() => setAsking(true)}>Write a question</Button>}
                    </Card>
                </div>
            </div>
        </Frame>
    );
}
