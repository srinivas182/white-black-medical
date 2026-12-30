import { answerWords, leftWords, problemOf, sorted, whoWords } from '@bwm/domain/claims';
import { paperKinds } from '@bwm/domain/proof';
import { daysSay, paidShare, paperSays, stayClaimSays, stayParts, type StayClaimFile, type StayPaper } from '@bwm/domain/stay-claims';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, Eye, FileCheck2, Files, ReceiptText, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** Nobody stands on the bill of a stay, so a person says who answers for the codes. */
function Doctor({ f }: { f: StayClaimFile }) {
    const [on, setOn] = useState(f.doctor === null);
    const form = useForm({ doctor: f.doctor ?? '' });
    const now = f.doctors.find((d) => d.id === f.doctor);
    const may = f.state === 'open';
    return (
        <Card area={f.doctor === null ? 'support' : 'day'} title="Who answers for the codes?" note="This doctor confirms them on the page Claims. Nobody else can">
            {now && !on && <div className="flex flex-wrap items-center gap-3"><p className="min-w-40 flex-1"><b className="font-head text-lg break-words">{now.name}</b><span className="block text-mute">{f.confirmed ? 'Has confirmed the codes' : 'Has not confirmed the codes yet'}</span></p>{may && <Button quiet className={small} onClick={() => setOn(true)}>Choose another one</Button>}</div>}
            {on && may && <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stay-claims/${f.id}/doctor`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOn(false); } }); }}>
                <Field label="Doctor" htmlFor="stay-doctor" error={form.errors.doctor}><select id="stay-doctor" value={form.data.doctor} onChange={(e) => { form.setData('doctor', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{f.doctors.map((d) => <option key={d.id} value={d.id}>{d.name}{d.operated ? ', operated in this stay' : ''}</option>)}</select></Field>
                {f.confirmed && <p>Codes that are confirmed already have to be confirmed again.</p>}
                <div className="flex flex-wrap gap-2.5">{f.doctor !== null && <Button quiet onClick={() => setOn(false)}>Back</Button>}<Button type="submit" icon={UserCheck} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Name this doctor</Button></div></form>}
            {on && !may && <p>Nobody was named.</p>}
        </Card>
    );
}

/** The days of the stay beside the days that were given. */
function Days({ f }: { f: StayClaimFile }) {
    const t = f.time;
    const says = daysSay(t);
    const span = (a: string, b: string) => Math.max(1, Math.round((Date.parse(b) - Date.parse(a)) / 86_400_000) + 1);
    const [stay, yes] = [t.from && t.left ? span(t.from, t.left) : null, t.from && t.until && t.until >= t.from ? span(t.from, t.until) : null];
    const most = Math.max(stay ?? 0, yes ?? 0);
    const bar = (label: string, n: number, colour: string, end: string) => <div><p className="flex justify-between gap-3"><span>{label}</span><b>until {day(end)}</b></p><div className="mt-1 h-4 rounded-full bg-line"><div className={`h-4 rounded-full ${colour}`} style={{ width: `${(100 * n) / most}%` }} /></div></div>;
    return (
        <Card area={says.area} title="Days" note={`${t.nights} ${t.nights === 1 ? 'night' : 'nights'}${t.from ? `, since ${day(t.from)}` : ''}`}>
            {stay !== null && t.left && <div className="grid gap-3">{bar('The stay', stay, 'bg-[#4259e2]', t.left)}{yes !== null && t.until && bar('The yes of the medical aid', yes, yes < stay ? 'bg-[#c2255c]' : 'bg-[#1f8a5b]', t.until)}</div>}
            <p className="mt-3 text-lg font-semibold">{says.words}</p>
            <dl className="mt-2 grid gap-2 sm:grid-cols-2"><div><dt className="text-mute">Number of the yes</dt><dd className="font-semibold break-words">{t.number || 'None'}</dd></div><div><dt className="text-mute">On the claim</dt><dd className="font-semibold break-words">{t.typed || 'None'}</dd></div></dl>
            {f.state === 'open' && t.number !== '' && t.number !== t.typed && <Button quiet className={`mt-3 ${small}`} onClick={() => router.post(`/centre/stay-claims/${f.id}/number`, {}, { preserveScroll: true })}>Take {t.number} over</Button>}
        </Card>
    );
}

function Problems({ f }: { f: StayClaimFile }) {
    const all = sorted(f.problems);
    return (
        <Card area={all.length ? 'support' : 'money'} title={all.length ? 'Before it leaves' : 'Nothing was found'} note="Checked now, each time you open this page">
            {all.length === 0 ? <p>We compared what stands in the program. A medical aid can still have a question.</p> : <ul aria-label="To look at" className="grid gap-2">{all.map((p, i) => { const q = problemOf(p.key); return <li key={i} className={`rounded-2xl border-[1.5px] p-3.5 ${q.stop ? 'border-bad bg-[#fff5f6]' : 'border-warn bg-[#fffaf0]'}`}><p className="flex items-start gap-2 font-semibold">{q.stop ? <CircleAlert size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" /> : <Eye size={20} aria-hidden className="mt-0.5 shrink-0" />}<span className="min-w-0 break-words">{q.title}{p.about && `: ${p.about}`}</span></p><p className="mt-1">{q.todo}</p><p className="mt-1 text-mute">{whoWords[q.who]}. {q.stop ? 'Has to be repaired' : 'Look at it'}</p></li>; })}</ul>}
        </Card>
    );
}

/** What is there before anybody asks. Reading and giving happens on the page Papers and letters. */
function Papers({ f }: { f: StayClaimFile }) {
    return (
        <Card area="control" title="Papers, if they ask" note="Nothing leaves by itself. The doctor releases it, and the patient says yes">
            <ul aria-label="Papers" className="grid gap-2.5">{(Object.keys(f.papers) as StayPaper[]).map((k) => { const p = f.papers[k]; return <li key={k} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5 last:border-0 last:pb-0"><span className="min-w-40 flex-1 break-words"><b>{paperKinds[k].title}</b>{p.state === 'part' && <span className="block text-mute">{p.have} of {p.all}</span>}</span><Pill area={paperSays[p.state].area}>{paperSays[p.state].words}</Pill></li>; })}</ul>
            {f.died && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>This person has died.</b> Papers about health stay here until a health lawyer has said who may agree.</p>}
            {f.proof && <Button quiet icon={Files} className="mt-3 max-sm:w-full" onClick={() => router.visit(`/centre/claims/${f.id}/proof`)}>Papers and letters</Button>}
        </Card>
    );
}

function Operations({ f }: { f: StayClaimFile }) {
    if (f.operations.length === 0) return null;
    return (
        <Card area="setup" title="Operations" note="And what stays in the body">
            <ul className="grid gap-3">{f.operations.map((o) => <li key={o.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">{day(o.day)}</b><Pill area={o.signed ? 'money' : 'support'}>{o.signed ? 'Note is signed' : 'Note is not signed'}</Pill></p>
                {o.implants.length === 0 ? <p className="mt-1 text-mute">Nothing is written down that stays in the body.</p> : <ul className="mt-2 grid gap-2">{o.implants.map((i) => <li key={i.id} className="border-t border-line pt-2 break-words"><b>{i.amount} × {i.name}</b><span className={`block ${i.batch || i.serial ? 'text-mute' : 'font-semibold text-bad'}`}>{[i.batch && `Batch ${i.batch}`, i.serial && `serial number ${i.serial}`].filter(Boolean).join(', ') || 'No batch and no serial number'}</span>{i.vendor && <span className={`block ${i.settled ? 'text-mute' : 'font-semibold'}`}>Brought by {i.vendor}, {i.settled ? 'settled' : 'not settled yet'}</span>}</li>)}</ul>}</li>)}</ul>
        </Card>
    );
}

function Answer({ f, a }: { f: StayClaimFile; a: NonNullable<StayClaimFile['answer']> }) {
    return (
        <Card area={a.kind === 'paid' ? 'money' : 'store'} title={answerWords[a.kind].title} note={`${day(a.day)}. Their words, not ours`}>
            {a.words && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words">{a.words}</p>}
            {a.kind !== 'needs' && <ul aria-label="By part of the stay" className="grid gap-3">{a.parts.map((p) => <li key={p.part}><p className="flex flex-wrap justify-between gap-x-3"><b>{stayParts[p.part]}</b><span className="tabular-nums">{money(p.paid)} of {money(p.asked)}</span></p><div className="mt-1 h-3 rounded-full bg-line" aria-hidden><div className="h-3 rounded-full bg-[#1f8a5b]" style={{ width: `${paidShare(p) ?? 0}%` }} /></div></li>)}</ul>}
            {a.kind !== 'needs' && a.short.length > 0 && <><h3 className="mt-4 font-head text-lg font-bold">Not paid</h3><ul aria-label="Not paid" className="mt-1">{a.short.map((s, i) => <li key={i} className="border-b border-line py-2 last:border-0"><p className="flex justify-between gap-3"><b className="min-w-0 break-words">{s.name}</b><span className="tabular-nums">{money(s.missing)}</span></p><p className="break-words text-mute">{s.words || 'They gave no reason.'}</p></li>)}</ul></>}
            {f.proof && a.kind !== 'paid' && <Button icon={Files} className="mt-4 min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/claims/${f.id}/proof`)}>{a.kind === 'needs' ? 'Get the papers ready' : 'Ask them again'}</Button>}
        </Card>
    );
}

/** One claim of a stay: who answers for it, what does not fit, and what they said. */
export default function StayClaim({ file: f, ...frame }: CentreFrame & { file: StayClaimFile }) {
    const says = stayClaimSays({ state: f.state, doctor: f.doctor, confirmed: f.confirmed, problems: f.problems.map((p) => p.key), answer: f.answer?.kind ?? null });
    const open = f.state === 'open' || f.state === 'ready';
    return (
        <CentreShell at="stayBills" title="Claim of a stay" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/stay-claims')}>All of them</Button><Button quiet icon={ReceiptText} onClick={() => router.visit(`/centre/stay-bills/${f.billStay}`)}>The bill</Button>{f.may.work && <Button quiet icon={FileCheck2} onClick={() => router.visit(`/centre/claims/${f.id}`)}>{f.state === 'open' ? 'Codes, and finish it' : 'The claim'}</Button>}</div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-0"><h2 className="text-3xl break-words">{f.patient.name}</h2><p className="mt-1 text-lg break-words">Born {day(f.patient.birthDate)}, file {f.patient.number}. {f.scheme || 'No medical aid on the bill'}</p><p className="mt-2 flex flex-wrap gap-2"><Pill area={says.area}>{says.words}</Pill>{open && <Pill area={f.days <= 30 ? 'support' : 'centres'}>{leftWords(f.days)}</Pill>}</p></div>
                <p className="sm:text-right"><span className="num block text-4xl">{money(f.cents)}</span>{f.paid > 0 ? `${money(f.paid)} of it came` : `Bill ${f.bill}`}</p>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">{f.answer && <Answer f={f} a={f.answer} />}{open && <Doctor key={f.doctor ?? ''} f={f} />}{open && <Problems f={f} />}<Days f={f} /><Operations f={f} /></div>
                <div className="grid min-w-0 gap-4"><Papers f={f} />
                    <Card area="money" title="On the claim"><ul aria-label="Lines">{f.lines.map((l, i) => <li key={i} className="flex justify-between gap-3 border-b border-line py-2 last:border-0"><span className="min-w-0 break-words"><b>{l.name}</b><span className="block text-mute">{l.count} ×, {stayParts[l.part].toLowerCase()}</span></span><span className="tabular-nums">{money(l.cents)}</span></li>)}</ul></Card>
                    <p className="text-mute">Doctors with their own practice send their own claims. They are not on this one.</p></div>
            </div>
        </CentreShell>
    );
}
