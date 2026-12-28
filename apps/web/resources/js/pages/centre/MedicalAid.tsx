import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { claimRules, type MedicalAidPage } from '@bwm/domain/claims';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, PlugZap, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type K<T extends 'checkWays' | 'active' | 'left' | 'agreeWays'> = keyof (typeof claimRules)[T] & string;
const list = <T extends 'checkWays' | 'active' | 'left' | 'agreeWays'>(of: T) => (Object.entries(claimRules[of]) as [K<T>, string][]).filter(([k]) => k !== 'link');

/** The answer of the medical aid, in five taps. */
function Asked({ id }: { id: string }) {
    const blank = { way: '' as K<'checkWays'> | '', active: '' as K<'active'> | '', left: '' as K<'left'> | '', amount: '', reference: '', words: '', key: newKey() };
    const form = useForm(blank);
    const put = (x: Partial<typeof blank>) => { form.setData((d) => ({ ...d, ...x })); form.clearErrors(...(Object.keys(x) as (keyof typeof blank)[])); };
    return (
        <Card area="centres" title="What did the medical aid say?" note="Call, or look on their website">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/patients/${id}/asked`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ ...blank, key: newKey() }); } }); }}>
                <Chips label="How did you ask?" options={list('checkWays')} value={form.data.way} onPick={(way) => put({ way })} error={form.errors.way} />
                <Chips label="Is this person a member?" options={list('active')} value={form.data.active} onPick={(active) => put({ active })} error={form.errors.active} />
                <Chips label="Is there money left for this visit?" options={list('left')} value={form.data.left} onPick={(left) => put({ left })} error={form.errors.left} />
                <div className="grid gap-3 sm:grid-cols-2"><Field label="How much is left?" unit={`${land().moneyName}, if they said it`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(e) => put({ amount: e.target.value })} /></Field><Field label="Reference" unit="if you got one" htmlFor="reference" error={form.errors.reference}><input id="reference" maxLength={60} autoComplete="off" value={form.data.reference} onChange={(e) => put({ reference: e.target.value })} /></Field></div>
                <Field label="What else?" unit="if you want" htmlFor="words" error={form.errors.words}><input id="words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => put({ words: e.target.value })} /></Field>
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Write it down</Button>
            </form>
        </Card>
    );
}

/** One tap, and the answer comes by itself. */
function AskNow({ p }: { p: MedicalAidPage }) {
    const job = p.link!.job;
    const waits = job?.state === 'waiting';
    const [busy, setBusy] = useState(false);
    useEffect(() => { if (!waits) return; const t = setInterval(() => router.reload({ only: ['page'] }), 4_000); return () => clearInterval(t); }, [waits]);
    return (
        <Card area="money" title="Ask through the link" note="Scheme, member number, birth date and your practice number go there. No name and no illness">
            {waits ? <p role="status" className="mb-3 rounded-2xl bg-k-tint p-3.5"><b>We wait for the answer.</b> {job.note && `${job.note} `}{job.next ? `Next try ${when(job.next)}.` : 'You can go on. It comes here by itself.'}</p> : job?.state === 'lost' && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>No answer after {job.tries} tries.</b> Try again, or call and write it down below.</p>}
            <Button icon={PlugZap} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => router.post(`/centre/claims/patients/${p.patient.id}/ask-now`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{waits ? 'Try again now' : 'Ask now'}</Button>
        </Card>
    );
}

/** What counts for every claim of one patient: the membership, the yes of the patient, and what the medical aid said. */
export default function MedicalAid({ page: p, ...frame }: CentreFrame & { page: MedicalAidPage }) {
    const member = useForm({ member: p.member });
    const yes = useForm({ way: '' as K<'agreeWays'> | '', yes: true as boolean });
    const say = (v: boolean) => { yes.transform((d) => ({ ...d, yes: v })); yes.post(`/centre/claims/patients/${p.patient.id}/agree`, { preserveScroll: true }); };
    return (
        <CentreShell at="claims" title="Medical aid" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/patients/${p.patient.id}`)}>File of the patient</Button><Button quiet onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1">Born {day(p.patient.birthDate)}, file {p.patient.number}</p>{p.aid ? <p className="mt-2 text-lg break-words"><b>{p.aid.scheme}</b>{p.aid.plan && `, ${p.aid.plan}`}. Member {p.aid.member}, {p.aid.dependant ? `dependant ${p.aid.dependant}` : 'no dependant code'}</p> : <p className="mt-2 text-lg">No medical aid stands in the file. The patient pays.</p>}
                <Button quiet className={`mt-3 ${small}`} onClick={() => router.visit(`/centre/patients/${p.patient.id}`)}>Correct it in the file</Button></section>
            {p.aid && <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">{p.link?.works && <AskNow p={p} />}{p.link?.works ? <details className="rounded-3xl border-[1.5px] border-line p-1.5"><summary className="flex min-h-12 cursor-pointer items-center px-4 font-semibold">I asked by phone or on their website</summary><Asked id={p.patient.id} /></details> : <Asked id={p.patient.id} />}
                    {p.checks.length > 0 && <Card title="Answers until now" note="Nobody can change them"><ul className="grid gap-2">{p.checks.map((c) => <li key={c.id} className="border-b border-line pb-2 break-words last:border-0"><span className="flex flex-wrap items-center gap-2"><b>{day(c.day)}</b><Pill area={c.active === 'yes' ? 'money' : 'support'}>{claimRules.active[c.active]}</Pill></span>{claimRules.left[c.left]}{c.cents !== null && `, ${money(c.cents)} left`}. {c.words}{c.reference && ` Reference ${c.reference}.`}<span className="block text-mute">{c.way === 'link' ? `Through the link, asked by ${c.by}` : `${claimRules.checkWays[c.way]}, ${c.by}`}</span></li>)}</ul></Card>}</div>
                <div className="grid min-w-0 gap-4">
                    <Card area="support" title="May the illness go to the medical aid?" note="The code on the claim says what illness it is">
                        <p className="mb-3">{p.agreed === null ? <b>Not asked yet.</b> : <><b>{p.agreed === 'yes' ? 'Yes' : 'No'}</b>, {day(p.agreedOn!)}. {p.agreedWay}, written down by {p.agreedBy}.</>}</p>
                        <p className="mb-3 rounded-2xl bg-k-tint p-3.5">Say: “We send your medical aid a code for your illness, so that it can pay. Is that fine? If not, you pay the bill yourself. You can change your mind at any time.”</p>
                        <Chips label="How did the patient say it?" options={list('agreeWays')} value={yes.data.way} onPick={(way) => { yes.setData('way', way); yes.clearErrors(); }} error={yes.errors.way} />
                        <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Check} disabled={yes.processing} onClick={() => say(true)}>The patient says yes</Button><Button quiet icon={X} disabled={yes.processing} onClick={() => say(false)}>The patient says no</Button></div>
                    </Card>
                    <Card area="day" title="Who is the main member?" note="The person whose name is on the card">
                        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); member.put(`/centre/claims/patients/${p.patient.id}/member`, { preserveScroll: true }); }}>
                            <Field label="Surname and first letters" htmlFor="member" error={member.errors.member}><input id="member" maxLength={80} autoComplete="off" value={member.data.member} onChange={(e) => { member.setData('member', e.target.value); member.clearErrors(); }} /></Field>
                            <Button type="submit" quiet className="sm:justify-self-start" disabled={member.processing || !member.isDirty}>Save</Button>
                        </form>
                    </Card>
                </div>
            </div>}
        </CentreShell>
    );
}
