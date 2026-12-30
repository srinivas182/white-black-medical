import { appealWords, handWays, noWhys, paperKinds, proofRules, proofWays, type ClaimProofPage, type DoorRow, type NoWhy, type PaperKind, type ProofAsk, type ProofLetter, type ProofPaperRow } from '@bwm/domain/proof';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, DoorOpen, FilePenLine, FileText, Plus, Send, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day, money } from '@/kit/money';
import { chip } from '@/kit/passport';
import type { CentreFrame } from '@/kit/page';
import { Body, Looks } from '@/kit/proof';
import { Chips, small, taken, todayHere, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';
const plus = (iso: string, n: number) => new Date(Date.parse(`${iso}T00:00:00Z`) + n * 86_400_000).toISOString().slice(0, 10);

/** What they ask, in their words. Only what they asked for is chosen. */
function AskForm({ p, onDone }: { p: ClaimProofPage; onDone: () => void }) {
    const form = useForm({ day: p.answer?.kind === 'needs' ? p.answer.day : p.today, until: plus(p.today, proofRules.askDays), words: p.answer?.kind === 'needs' ? p.answer.words : '', kinds: [] as PaperKind[] });
    const e = form.errors as Record<string, string | undefined>;
    const flip = (k: PaperKind) => { form.setData('kinds', form.data.kinds.includes(k) ? form.data.kinds.filter((x) => x !== k) : [...form.data.kinds, k]); form.clearErrors('kinds'); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/claims/${p.claim.id}/proof`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="What do they ask?" unit="in their words" htmlFor="a-words" error={e.words}><textarea id="a-words" rows={2} maxLength={500} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
            <fieldset><legend className="mb-1.5 font-semibold">What do they need for that? <span className="font-normal text-mute">Never more than they ask</span></legend><div className="flex flex-wrap gap-2">{p.kinds.map((k) => <button key={k} type="button" aria-pressed={form.data.kinds.includes(k)} className={chip(form.data.kinds.includes(k))} onClick={() => flip(k)}>{paperKinds[k].title}</button>)}</div>{wrong(e.kinds ?? e['kinds.0'])}</fieldset>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Asked on" htmlFor="a-day" error={e.day}><input id="a-day" type="date" max={p.today} value={form.data.day} onChange={(ev) => { form.setData('day', ev.target.value); form.clearErrors('day'); }} /></Field><Field label="They want it until" htmlFor="a-until" error={e.until}><input id="a-until" type="date" value={form.data.until} onChange={(ev) => { form.setData('until', ev.target.value); form.clearErrors('until'); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

/** The person who treated decides about one paper. */
function Release({ p, paper }: { p: ClaimProofPage; paper: ProofPaperRow }) {
    const [no, setNo] = useState(false);
    const form = useForm({ words: '', minimum: false, needed: false, source: '', looked: false });
    const e = form.errors as Record<string, string | undefined>;
    // Made from what is signed already, so there is nothing to choose.
    const ready = ['theatre', 'implants', 'home'].includes(paper.kind);
    const list = paper.kind === 'result' ? p.sources?.results : paper.kind === 'opnote' ? p.sources?.notes : p.sources?.scripts;
    const draft = p.drafts[ready ? paper.kind : form.data.source];
    const words = paper.kind === 'result' ? ['Which result?', 'There is no result that the patient has seen.'] : paper.kind === 'opnote' ? ['Which operation?', 'No note of an operation is signed.'] : ['Which prescription?', 'There is no prescription.'];
    const tick = (k: 'minimum' | 'needed' | 'looked', words: string) => <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data[k]} onChange={(ev) => { form.setData(k, ev.target.checked); form.clearErrors(k); }} /><span>{words}</span></label>{wrong(e[k])}</div>;
    if (no) return <div className="mt-3"><Chips<NoWhy> label="Why not?" options={Object.entries(noWhys) as [NoWhy, string][]} value="" onPick={(why) => router.post(`/centre/claims/papers/${paper.id}/refuse`, { why }, { preserveScroll: true })} /><Button quiet className={`mt-2 ${small}`} onClick={() => setNo(false)}>Back</Button></div>;
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(ev) => { ev.preventDefault(); form.transform((d) => ({ ...d, source: d.source || null, seen: draft?.seen || null } as never)); form.post(`/centre/claims/papers/${paper.id}/release`, { preserveScroll: true }); }}>
            {paper.kind === 'report' ? <>
                {p.note && <p className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Your note of that day:</b> {p.note}</p>}
                <Field label="Your answer" unit="only what the question needs" htmlFor={`w-${paper.id}`} error={e.words}><textarea id={`w-${paper.id}`} rows={5} maxLength={1500} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
                {p.country === 'ZA' && tick('minimum', 'This belongs to the prescribed minimum benefits. I say so as the person who treated')}
            </> : ready ? <p>The program makes this paper from what is written down and signed. Read it here. It leaves only after the yes of the patient.</p> : list?.length ? <Chips label={words[0]!} options={list.map((s) => [s.id, `${s.name}, ${day(s.day)}`])} value={form.data.source} onPick={(source) => { form.setData('source', source); form.clearErrors('source'); }} error={e.source} /> : <p>{words[1]}</p>}
            {draft && (draft.body ? <section aria-label="The paper as it would leave" tabIndex={0} className="max-h-[32rem] overflow-y-auto rounded-2xl border-[1.5px] border-line bg-k-tint p-3.5"><Body kind={paper.kind} body={draft.body} /></section> : <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>We cannot make it.</b> {draft.why}</p>)}
            {tick('needed', 'Something very private stands in it, and the question cannot be answered without it')}
            {tick('looked', 'I have looked. It is right, and not more than they ask')}
            <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} onClick={() => setNo(true)}>We do not give it</Button><Button type="submit" icon={Check} className="max-sm:flex-1" disabled={form.processing || (paper.kind !== 'report' && (ready ? !draft?.body : !list?.length))}>Release it</Button></div>
        </form>
    );
}

function Agree({ a }: { a: ProofAsk }) {
    const form = useForm({ yes: true, way: '' as 'paper' | 'here' | '', read: false });
    const send = (yes: boolean) => { form.transform((d) => ({ ...d, yes })); form.post(`/centre/claims/asks/${a.id}/agree`, { preserveScroll: true }); };
    return (
        <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p><b>The patient can read and answer in the app.</b> Or here at the desk: print the papers and let the patient read them.</p>
            <Chips label="How does the patient say it?" options={[['paper', 'Signed on paper'], ['here', 'Said it here']]} value={form.data.way} onPick={(way) => { form.setData('way', way); form.clearErrors('way'); }} error={form.errors.way} />
            <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.read} onChange={(e) => { form.setData('read', e.target.checked); form.clearErrors('read'); }} /><span>The patient has read the papers, and knows that a no is allowed</span></label>{wrong(form.errors.read)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet disabled={form.processing} onClick={() => send(false)}>The patient says no</Button><Button icon={Check} disabled={form.processing} onClick={() => send(true)}>The patient says yes</Button></div></div>
    );
}

/** Written down after somebody has sent it by hand. */
function ByHand({ path, onDone }: { path: string; onDone: () => void }) {
    const form = useForm({ way: '' as 'site' | 'paper' | '', on: todayHere() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Chips label="How did you send it?" options={handWays} value={form.data.way} onPick={(way) => { form.setData('way', way); form.clearErrors('way'); }} error={form.errors.way} />
            <Field label="On which day?" htmlFor="h-on" error={form.errors.on}><input id="h-on" type="date" max={todayHere()} value={form.data.on} onChange={(e) => { form.setData('on', e.target.value); form.clearErrors('on'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>It is sent</Button></div>
        </form>
    );
}

/** One named person. Link and code go two different ways. */
function DoorForm({ id, scheme, onDone }: { id: string; scheme: string; onDone: () => void }) {
    const form = useForm({ name: '', company: scheme, days: proofRules.doorDays[0]! });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${id}/opening`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Who may look?" unit="one person" htmlFor="d-name" error={form.errors.name}><input id="d-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field><Field label="Works at" htmlFor="d-company" error={form.errors.company}><input id="d-company" maxLength={100} autoComplete="off" value={form.data.company} onChange={(e) => { form.setData('company', e.target.value); form.clearErrors('company'); }} /></Field></div>
            <Chips label="For how long?" options={proofRules.doorDays.map((d) => [String(d), `${d} days`])} value={String(form.data.days)} onPick={(d) => form.setData('days', Number(d))} error={form.errors.days} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={DoorOpen} disabled={form.processing}>Let this person look</Button></div>
        </form>
    );
}

function Fresh({ f }: { f: { link: string; code: string; name: string } }) {
    const [copied, setCopied] = useState(false);
    return (
        <section role="region" aria-label="Link and code" className="mt-4 rounded-3xl border-2 border-k bg-white p-4"><p className="text-lg"><b>For {f.name}. We show this once.</b></p>
            <ol className="mt-3 grid gap-3"><li><b>1. Send the link by email.</b><span className="mt-1 block rounded-2xl bg-k-tint p-3 break-all">{f.link}</span><Button quiet icon={Copy} className={`mt-2 ${small}`} onClick={() => void navigator.clipboard?.writeText(f.link).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy the link'}</Button></li><li><b>2. Tell the code by phone.</b> Never in the same email.<span className="mt-1 block font-head text-3xl font-bold tracking-wider">{f.code}</span></li></ol></section>
    );
}

function AskCard({ p, a, onDoor }: { p: ClaimProofPage; a: ProofAsk; onDoor: () => void }) {
    const [hand, setHand] = useState(false);
    const open = a.state === 'open';
    return (
        <Card area={open && a.days < 0 ? 'support' : 'day'} title={open ? 'They want to know more' : 'Papers that were given'} note={open ? `Until ${day(a.until)}, ${a.days < 0 ? `${-a.days} days late` : `${a.days} days left`}` : a.givenOn && a.givenWay ? `${day(a.givenOn)}. ${proofWays[a.givenWay]}` : undefined}>
            <p className="rounded-2xl bg-k-tint p-3.5 break-words"><b>They ask:</b> {a.words}</p>
            <ul aria-label="Papers" className="mt-3 grid gap-2.5">{a.papers.map((x) => <li key={x.id} aria-label={paperKinds[x.kind].title} className="rounded-2xl border-[1.5px] border-line p-3.5">
                <div className="flex flex-wrap items-center gap-2.5"><span className="min-w-40 flex-1"><b className="font-head text-lg">{paperKinds[x.kind].title}</b>{x.at && <span className="block text-mute">{x.by}, {when(x.at)}</span>}{x.why && <span className="block">{noWhys[x.why]}</span>}</span><Pill area={x.state === 'ready' ? 'money' : x.state === 'no' ? 'support' : 'day'}>{x.state === 'ready' ? 'Ready' : x.state === 'no' ? 'Not given' : 'Waits'}</Pill>{x.state === 'ready' && <Button quiet icon={FileText} className={small} aria-label={`Read: ${paperKinds[x.kind].title}`} onClick={() => router.visit(`/centre/claims/papers/${x.id}`)}>Read</Button>}</div>
                {open && x.state === 'wanted' && (p.may.release ? <Release p={p} paper={x} /> : <p className="mt-2 text-mute">Only the person who treated releases it.</p>)}</li>)}</ul>
            {a.agreed && <p className="mt-3 font-semibold">The patient said {a.agreed}{a.agreedAt && `, ${when(a.agreedAt)}`}{a.agreedWay === 'app' && ', in the app'}.</p>}
            {open && p.may.work && <>
                {a.health && a.agreed === null && !a.papers.some((x) => x.state === 'wanted') && (p.died ? <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>This person has died.</b> Papers about health stay here until a health lawyer has said who may agree.</p> : <Agree a={a} />)}
                {a.missing.length > 0 ? <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Nothing leaves yet.</b> {a.missing.join(' ')}</p> : hand ? <ByHand path={`/centre/claims/asks/${a.id}/give`} onDone={() => setHand(false)} /> : <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={DoorOpen} className="min-h-14 max-sm:w-full" onClick={onDoor}>Let them look here</Button><Button quiet icon={Send} onClick={() => setHand(true)}>I sent it by hand</Button></div>}
                <Button quiet className={`mt-3 ${small}`} onClick={() => router.post(`/centre/claims/asks/${a.id}/drop`, {}, { preserveScroll: true })}>They do not need it any more</Button></>}
        </Card>
    );
}

/** Only sentences that this claim proves. A person adds own words, reads and signs. */
function Write({ p, draft }: { p: ClaimProofPage; draft: ProofLetter | undefined }) {
    const can = p.sentences.filter((s) => s.words);
    const form = useForm({ keys: draft ? draft.keys.filter((k) => can.some((s) => s.key === k)) : can.map((s) => s.key).filter((k) => k !== 'late'), own: draft?.own ?? '' });
    const step = draft?.step ?? p.step;
    return (
        <Card area="control" title={step === 2 ? 'Ask the council to look at it' : `Ask again for ${money(p.claim.open)}`} note={p.answer?.until && step === 1 ? `Best before ${day(p.answer.until)}` : undefined}>
            {p.answer?.words && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>They say:</b> {p.answer.words}</p>}
            {step === 2 && <p className="mb-3">First ask the patient. The council wants that somebody asked the medical aid before, and that stands in the letter.</p>}
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${p.claim.id}/appeal`); }}>
                <fieldset><legend className="mb-1.5 font-semibold">This claim proves</legend><ul className="grid gap-2">{can.map((s) => <li key={s.key}><label className="flex min-h-11 items-start gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><input type="checkbox" className={box} checked={form.data.keys.includes(s.key)} onChange={(e) => form.setData('keys', e.target.checked ? [...form.data.keys, s.key] : form.data.keys.filter((k) => k !== s.key))} /><span className="min-w-0 break-words"><b>{s.title}</b><span className="block font-normal">{s.words}</span>{s.key === 'late' && <span className="mt-1 block font-normal text-mute">This counts when they call the claim wrong. Not sure? Leave it out, or ask somebody who knows the law.</span>}</span></label></li>)}</ul></fieldset>
                {can.length < p.sentences.length && <details className="rounded-2xl bg-k-tint p-3.5"><summary className="min-h-7 cursor-pointer font-semibold">What we cannot write, and why</summary><ul className="mt-2 grid gap-1.5">{p.sentences.filter((s) => !s.words).map((s) => <li key={s.key}><b>{s.title}.</b> {s.not}</li>)}</ul></details>}
                <Field label="Your own words" unit="nothing about the illness" htmlFor="l-own" error={form.errors.own}><textarea id="l-own" rows={3} maxLength={1000} value={form.data.own} onChange={(e) => { form.setData('own', e.target.value); form.clearErrors(); }} /></Field>
                <Button type="submit" icon={FilePenLine} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Write the letter</Button>
            </form>
        </Card>
    );
}

function Result({ l, today, onDone }: { l: ProofLetter; today: string; onDone: () => void }) {
    const form = useForm({ silent: false, amount: '', words: '', on: today });
    const e = form.errors as Record<string, string | undefined>;
    const late = l.due !== null && l.due < today;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/claims/appeals/${l.id}/result`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            {late && <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.silent} onChange={(ev) => form.setData('silent', ev.target.checked)} /><span>They did not answer</span></label>}
            {!form.data.silent && <><Field label="How much do they pay now?" unit="0 when nothing" htmlFor="r-amount" error={e.amount}><input id="r-amount" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.amount} onChange={(ev) => { form.setData('amount', ev.target.value); form.clearErrors('amount'); }} /></Field><Field label="What do they say?" htmlFor="r-words" error={e.words}><input id="r-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field></>}
            <Field label="On which day?" htmlFor="r-on" error={e.on}><input id="r-on" type="date" max={today} value={form.data.on} onChange={(ev) => { form.setData('on', ev.target.value); form.clearErrors('on'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function LetterCard({ l, today, onDoor }: { l: ProofLetter; today: string; onDoor: () => void }) {
    const [more, setMore] = useState<'' | 'hand' | 'result'>('');
    const post = (what: string) => router.post(`/centre/claims/appeals/${l.id}/${what}`, {}, { preserveScroll: true });
    return (
        <Card area={appealWords[l.state].area} title={`Letter to ${l.to || 'the medical aid'}`} note={`We ask for ${money(l.cents)}`}>
            <p className="flex flex-wrap items-center gap-2"><Pill area={appealWords[l.state].area}>{appealWords[l.state].title}</Pill>{l.signer && <span className="text-mute">Signed by {l.signer}</span>}</p>
            {l.givenOn && <p className="mt-2">Sent {day(l.givenOn)}.{l.state === 'given' && l.due && ` They should answer until ${day(l.due)}.`}{l.resultOn && ` Answer ${day(l.resultOn)}.`}{l.won ? <> They pay <b>{money(l.won)}</b> more.</> : ''}</p>}
            <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet={l.state !== 'draft'} icon={l.state === 'draft' ? FilePenLine : FileText} onClick={() => router.visit(`/centre/claims/appeals/${l.id}`)}>{l.state === 'draft' ? 'Read and sign' : 'Read the letter'}</Button>
                {l.state === 'signed' && more === '' && <>{l.step === 1 && <Button icon={DoorOpen} onClick={onDoor}>Let them look here</Button>}<Button quiet icon={Send} onClick={() => setMore('hand')}>I sent it by hand</Button></>}
                {l.state === 'given' && more === '' && <Button onClick={() => setMore('result')}>They answered</Button>}
                {(l.state === 'draft' || l.state === 'signed') && <Button quiet className={small} onClick={() => post('away')}>Do not send it</Button>}</div>
            {more === 'hand' && <ByHand path={`/centre/claims/appeals/${l.id}/sent`} onDone={() => setMore('')} />}{more === 'result' && <Result l={l} today={today} onDone={() => setMore('')} />}
        </Card>
    );
}

function DoorCard({ d, work }: { d: DoorRow; work: boolean }) {
    const [q, setQ] = useState('');
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><Looks d={d} />
            {d.questions.map((x) => <div key={x.id} className="mt-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>{x.words}</b><span className="block text-mute">{when(x.at)}</span>{x.answer ? <p className="mt-1">{x.answer}</p> : q === x.id ? <WordsForm path={`/centre/claims/askings/${x.id}`} name="words" label="Your answer" button="Answer" onDone={() => setQ('')} /> : <Button className={`mt-2 ${small}`} aria-label={`Answer: ${x.words}`} onClick={() => setQ(x.id)}>Answer</Button>}</div>)}
            {work && d.live && <Button quiet className={`mt-3 ${small}`} aria-label={`Close the page for ${d.who}`} onClick={() => router.post(`/centre/claims/openings/${d.id}/stop`, {}, { preserveScroll: true })}>Close it now</Button>}</li>
    );
}

/** One claim: what they want to see, the letter that asks again, and who looks. */
export default function ClaimProof({ page: p, fresh, ...frame }: CentreFrame & { page: ClaimProofPage; fresh: { link: string; code: string; name: string } | null }) {
    const [asking, setAsking] = useState(false);
    const [door, setDoor] = useState(false);
    const c = p.claim;
    const open = p.asks.some((a) => a.state === 'open');
    const draft = p.letters.find((l) => l.state === 'draft');
    const toDoor = () => { setDoor(true); setTimeout(() => document.getElementById('doors')?.scrollIntoView({ block: 'center' }), 50); };
    return (
        <CentreShell at="claims" title="Papers and letters" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims/proof')}>All of them</Button><Button quiet onClick={() => router.visit(`/centre/claims/${c.id}`)}>The claim</Button></div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0"><h2 className="text-3xl break-words">{c.patient}</h2><p className="mt-1 text-lg break-words">{c.scheme}, {day(c.day)}, bill {c.bill}</p></div><p className="sm:text-right"><span className="num block text-4xl">{money(c.open)}</span>still open of {money(c.cents)}</p></section>
            {fresh && <Fresh f={fresh} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {asking && <Card area="day" title="They want to know more"><AskForm p={p} onDone={() => setAsking(false)} /></Card>}
                    {!asking && !open && p.may.work && c.state === 'given' && <Card title="Do they ask for papers?" note="Choose only what they ask for. The person who treated releases what is about health, and the patient says yes"><Button icon={Plus} className="max-sm:w-full" onClick={() => setAsking(true)}>Write down what they ask</Button></Card>}
                    {p.asks.filter((a) => a.state === 'open').map((a) => <AskCard key={`${a.id}${a.agreed}`} p={p} a={a} onDoor={toDoor} />)}
                    {(p.step !== null || draft) && <Write key={draft?.id ?? 'new'} p={p} draft={draft} />}
                    {p.answer && !p.answer.read && ['less', 'none'].includes(p.answer.kind) && <p className="rounded-3xl bg-[#fff1cf] p-4">They pay too little? First write down in the claim what came. Then a letter can ask again.</p>}
                    {p.letters.map((l) => <LetterCard key={`${l.id}${l.state}`} l={l} today={p.today} onDoor={toDoor} />)}
                    {p.asks.filter((a) => a.state === 'given').map((a) => <AskCard key={a.id} p={p} a={a} onDoor={toDoor} />)}
                    {!p.may.work && p.asks.length === 0 && <Card title="Nothing waits for you"><p>Nobody asks for papers about this claim.</p></Card>}
                </div>
                <div id="doors" className="min-w-0"><Card area="control" title="Who can look" note="One named person, for some days, only papers of this claim. The patient sees each look">
                    {p.doors.length ? <ul className="grid gap-2.5">{p.doors.map((d) => <DoorCard key={d.id} d={d} work={p.may.work} />)}</ul> : <p>Nobody from outside.</p>}
                    {p.may.work && c.state === 'given' && (door ? <DoorForm id={c.id} scheme={c.scheme} onDone={() => setDoor(false)} /> : <Button quiet icon={DoorOpen} className="mt-3" onClick={() => setDoor(true)}>Let somebody look</Button>)}
                </Card></div>
            </div>
        </CentreShell>
    );
}
