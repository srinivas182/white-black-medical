import { addCode, claimRules, claimSays, cleanCode, firstCode, goodCode, leftWords, looks, problemOf, stops, whoWords, type ClaimFile, type Code, type ProblemKey } from '@bwm/domain/claims';
import { changeWords, type ChangeKey, type RefusalKey } from '@bwm/domain/code-hints';
import { router, useForm } from '@inertiajs/react';
import { Files, ArrowLeft, ArrowUp, CircleAlert, CircleCheckBig, Eye, Printer, RefreshCw, Search, Send, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { AnswerCard } from '@/kit/answers';
import { ask } from '@/kit/ask';
import { CodeHelp } from '@/kit/codeHelp';
import { when } from '@/kit/lab';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Chips, small, taken, todayHere, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const box = '!size-6 !min-h-0 shrink-0';

/** The person who treated chooses the codes. The program offers what was typed or used before, and never decides. */
function Codes({ c }: { c: ClaimFile }) {
    const form = useForm<{ codes: Code[]; refused: Record<string, RefusalKey>; why: ChangeKey | '' }>({ codes: c.codes, refused: {}, why: '' });
    const [typed, setTyped] = useState('');
    const [found, setFound] = useState<Code[]>([]);
    const [searched, setSearched] = useState('');
    const codes = form.data.codes;
    const put = (next: Code[]) => { form.setData('codes', next); form.clearErrors(); };
    const take = (some: Code[]) => put(some.reduce(addCode, codes));
    const add = (x: Code) => { put(addCode(codes, x)); setTyped(''); setFound([]); };
    useEffect(() => {
        const q = typed.trim();
        if (!c.hasList || q.length < 2) { setFound([]); return; }
        const t = setTimeout(async () => { const got = await ask<{ codes: Code[] }>('GET', `/centre/claims/codes?q=${encodeURIComponent(q)}`); if (got.ok) { setFound(got.data.codes); setSearched(q); } }, 250);
        return () => clearTimeout(t);
    }, [typed, c.hasList]);
    const offer = (title: string, list: Code[]) => { const rest = list.filter((x) => !codes.some((y) => y.code === x.code)); return rest.length > 0 && <div role="group" aria-label={title}><p className="mb-1.5 font-semibold">{title}</p><div className="flex flex-wrap gap-2">{rest.map((x) => <button key={x.code} type="button" className={`${chip(false)} max-w-full text-left`} onClick={() => add(x)}><span className="min-w-0 break-words"><b>{x.code}</b> {x.words}</span></button>)}</div></div>; };
    const errors = form.errors as Record<string, string | undefined>;
    const same = codes.map((x) => x.code).join() === c.codes.map((x) => x.code).join() && c.confirmed;
    const free = cleanCode(typed);
    return (
        <Card area="day" title="Which illness was it?" note="The first code is what you treated. You decide, nobody else">
            {c.question && <p role="alert" className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Claims asks:</b> {c.question}</p>}
            {c.note && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>Your note of that day:</b> {c.note}</p>}
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ codes: d.codes, refused: d.refused, why: d.why || null } as never)); form.put(`/centre/claims/${c.id}/codes`, { preserveScroll: true }); }}>
                {c.hints && <CodeHelp claim={c.id} codes={codes} refused={form.data.refused} onTake={take} onRefuse={(code, why) => form.setData('refused', { ...form.data.refused, [code]: why })} />}
                {codes.length > 0 && <ol className="grid gap-2" aria-label="Codes of this claim">{codes.map((x, i) => <li key={x.code} className={`flex items-center justify-between gap-2 rounded-2xl border-2 p-2.5 pl-3.5 ${i === 0 ? 'border-k bg-k-tint' : 'border-line'}`}><span className="min-w-0 break-words"><b className="font-head text-lg">{x.code}</b> {x.words}{i === 0 && <span className="block text-mute">Treated illness</span>}</span><span className="flex shrink-0 gap-1.5">{i > 0 && <Button quiet icon={ArrowUp} className={small} aria-label={`${x.code} first`} onClick={() => put(firstCode(codes, x.code))}>{''}</Button>}<Button quiet icon={X} className={small} aria-label={`Take ${x.code} out`} onClick={() => put(codes.filter((y) => y.code !== x.code))}>{''}</Button></span></li>)}</ol>}
                <div><Field label="Find a code" unit={c.hasList ? 'words or the start of the code' : 'type the code'} htmlFor="find-code"><input id="find-code" type="search" maxLength={60} autoComplete="off" value={typed} onChange={(e) => setTyped(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (found[0]) add(found[0]); else if (!c.hasList && goodCode(free)) add({ code: free, words: '' }); } }} /></Field>
                    {found.length > 0 && <ul aria-label="Found" className="mt-2 grid max-h-80 gap-1.5 overflow-y-auto" tabIndex={0}>{found.map((x) => <li key={x.code}><button type="button" className="min-h-12 w-full rounded-2xl border-[1.5px] border-line bg-white px-3.5 py-2 text-left break-words hover:bg-k-tint" onClick={() => add(x)}><b>{x.code}</b> {x.words}</button></li>)}</ul>}
                    <p role="status" className="mt-1.5 text-mute empty:hidden">{c.hasList && searched !== '' && searched === typed.trim() && found.length === 0 ? 'Nothing found. Try another word.' : ''}</p>
                    {!c.hasList && goodCode(free) && <Button quiet icon={Search} className={`mt-2 ${small}`} onClick={() => add({ code: free, words: '' })}>Take {free}</Button>}</div>
                {offer('For this patient before', c.before)}
                {offer('You use most', c.often)}
                {c.learns && c.codes.length > 0 && !same && <Chips label="Why do you change it?" options={Object.entries(changeWords) as [ChangeKey, string][]} value={form.data.why} onPick={(why) => form.setData('why', why)} />}
                {wrong(errors.codes ?? Object.entries(errors).find(([k]) => k.startsWith('codes'))?.[1])}
                <Button type="submit" icon={CircleCheckBig} className="min-h-14 sm:justify-self-start" disabled={form.processing || same}>{same ? 'Confirmed' : 'I confirm these codes'}</Button>
            </form>
        </Card>
    );
}

/** The yes of the medical aid, and who sent the patient. */
function Extra({ c }: { c: ClaimFile }) {
    const form = useForm({ auth: c.auth, authUntil: c.authUntil ?? '', referral: c.referral });
    const put = (k: 'auth' | 'authUntil' | 'referral', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <Card area="control" title="Yes before, and who sent the patient" note={c.needs.auth || c.needs.referral ? 'Needed for this service' : 'Only if the medical aid asks for it'}>
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, authUntil: d.authUntil || null } as never)); form.put(`/centre/claims/${c.id}/extra`, { preserveScroll: true }); }}>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Number of the yes" htmlFor="auth" error={form.errors.auth}><input id="auth" maxLength={40} autoComplete="off" value={form.data.auth} onChange={(e) => put('auth', e.target.value)} /></Field><Field label="It counts until" htmlFor="auth-until" error={form.errors.authUntil}><input id="auth-until" type="date" value={form.data.authUntil} onChange={(e) => put('authUntil', e.target.value)} /></Field></div>
                <Field label="Who sent the patient?" unit="name and practice number" htmlFor="referral" error={form.errors.referral}><input id="referral" maxLength={120} autoComplete="off" value={form.data.referral} onChange={(e) => put('referral', e.target.value)} /></Field>
                <Button type="submit" quiet className="sm:justify-self-start" disabled={form.processing || !form.isDirty}>Save</Button>
            </form>
        </Card>
    );
}

/** Everything that was found, with who repairs it and the way there. */
function Problems({ c }: { c: ClaimFile }) {
    const [seen, setSeen] = useState<ProblemKey[]>([]);
    const form = useForm({ looked: [] as ProblemKey[] });
    const [red, odd] = [stops(c.problems), looks(c.problems)];
    const go = (k: ProblemKey) => { const w = problemOf(k).who; return w === 'desk' && c.may.check ? ['Medical aid', `/centre/claims/patients/${c.patientId}`] : k.startsWith('stay_') && c.stay ? k === 'stay_code' && c.may.work ? ['Codes', '/centre/stay-claims/codes'] : ['The stay', `/centre/stay-claims/${c.id}`] : w === 'setup' && c.may.work ? ['Settings', '/centre/claims/setup'] : k === 'paid' || k === 'no_person' ? ['Bill', `/centre/bills/${c.billId}`] : null; };
    const keys = [...new Set(odd.map((p) => p.key))];
    const all = keys.every((k) => seen.includes(k));
    return (
        <Card area={red.length ? 'support' : 'money'} title={red.length ? `${red.length} to repair` : odd.length ? 'Look at this, then it is ready' : 'Everything is there'} note="Checked now, each time you open this page">
            {red.length > 0 && <ul className="grid gap-2">{red.map((p, i) => { const to = go(p.key); return <li key={i} className="rounded-2xl border-[1.5px] border-bad bg-[#fff5f6] p-3.5"><p className="flex items-start gap-2 font-semibold"><CircleAlert size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span className="min-w-0 break-words">{problemOf(p.key).title}{p.about && `: ${p.about}`}</span></p><p className="mt-1">{problemOf(p.key).todo} <span className="text-mute">Who: {whoWords[problemOf(p.key).who]}.</span></p>{to && <Button quiet className={`mt-2 ${small}`} aria-label={`${to[0]}: ${problemOf(p.key).title}`} onClick={() => router.visit(to[1]!)}>{to[0]}</Button>}</li>; })}</ul>}
            {odd.length > 0 && <ul className="mt-3 grid gap-2 first:mt-0">{odd.map((p, i) => <li key={i} className="rounded-2xl border-[1.5px] border-warn bg-[#fffaf0] p-3.5"><p className="flex items-start gap-2 font-semibold"><Eye size={20} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words">{problemOf(p.key).title}{p.about && `: ${p.about}`}</span></p><p className="mt-1">{problemOf(p.key).todo}</p>{c.may.work && red.length === 0 && <label className="mt-2 flex min-h-11 items-center gap-3"><input type="checkbox" className={box} checked={seen.includes(p.key)} onChange={(e) => setSeen(e.target.checked ? [...seen, p.key] : seen.filter((k) => k !== p.key))} /><span>I have looked. It is right<span className="sr-only">: {problemOf(p.key).title}</span></span></label>}</li>)}</ul>}
            {c.may.work && red.length === 0 && <Button icon={CircleCheckBig} className="mt-4 min-h-14 max-sm:w-full" disabled={!all || form.processing} onClick={() => { form.transform(() => ({ looked: seen })); form.post(`/centre/claims/${c.id}/ready`, { preserveScroll: true }); }}>The claim is ready</Button>}
            {!c.may.work && red.length === 0 && <p className="mt-3">Somebody who works with claims finishes it.</p>}
        </Card>
    );
}

/** On its way. Nobody changes it now, and it never goes out twice. */
function Going({ c }: { c: ClaimFile }) {
    const [stop, setStop] = useState(false);
    const job = c.link?.job;
    const lost = job?.state === 'lost';
    useEffect(() => { if (lost) return; const t = setInterval(() => router.reload({ only: ['claim'] }), 4_000); return () => clearInterval(t); }, [lost]);
    return (
        <Card area={lost ? 'support' : 'setup'} title={lost ? 'No answer' : 'On its way'} note={job ? `Sent ${when(job.at)}` : undefined}>
            {lost ? <p>We tried {job.tries} times. <b>We do not know if the medical aid has it.</b> Ask again here: that never sends it twice. Or call them first, then go on by hand.</p>
                : <p role="status">{job?.next ? <><b>No answer yet.</b> Next try {when(job.next)}. First we ask if it has arrived, so it never goes out twice.</> : 'Most answers come within a minute. You can go on with other work.'}</p>}
            {c.may.work && lost && (stop ? <WordsForm path={`/centre/claims/${c.id}/stop`} name="words" label="What did the medical aid say on the phone?" button="Go on by hand" onDone={() => setStop(false)} /> : <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={RefreshCw} onClick={() => router.post(`/centre/claims/${c.id}/again`, {}, { preserveScroll: true })}>Ask again</Button><Button quiet onClick={() => setStop(true)}>I have called them</Button></div>)}
        </Card>
    );
}

/** Finished. Through the link with one tap, or by hand. */
function Ready({ c }: { c: ClaimFile }) {
    const [hand, setHand] = useState(false);
    const form = useForm({ way: '' as keyof typeof claimRules.giveWays | '', on: todayHere(), reference: '' });
    return (
        <Card area="money" title="Ready" note={c.ready ? `${c.ready.by}, ${when(c.ready.at)}` : undefined}>
            {c.link?.works && c.may.work ? <div className="mb-3"><p className="mb-3">Nothing has left the program yet.</p><Button icon={Send} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/claims/${c.id}/send`, {}, { preserveScroll: true })}>Send it to the medical aid</Button></div> : <p className="mb-3">Nothing has left the program. {c.link ? 'The link is not connected' : 'We have no link to the medical aids yet'}, so send it yourself and write it down here.</p>}
            {c.may.work && c.link?.works && !hand && <Button quiet className={small} onClick={() => setHand(true)}>I send it by hand</Button>}
            {c.may.work && (hand || !c.link?.works) && <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${c.id}/given`, { preserveScroll: true }); }}>
                <Button quiet icon={Printer} className="sm:justify-self-start" onClick={() => router.visit(`/centre/claims/${c.id}/paper`)}>The claim on paper</Button>
                <Chips label="How did you send it?" options={Object.entries(claimRules.giveWays) as [keyof typeof claimRules.giveWays, string][]} value={form.data.way} onPick={(way) => { form.setData('way', way); form.clearErrors('way'); }} error={form.errors.way} />
                <div className="grid gap-3 sm:grid-cols-2"><Field label="On which day?" htmlFor="given-on" error={form.errors.on}><input id="given-on" type="date" max={todayHere()} value={form.data.on} onChange={(e) => { form.setData('on', e.target.value); form.clearErrors('on'); }} /></Field><Field label="Reference" unit="if you got one" htmlFor="given-ref" error={form.errors.reference}><input id="given-ref" maxLength={60} autoComplete="off" value={form.data.reference} onChange={(e) => { form.setData('reference', e.target.value); form.clearErrors('reference'); }} /></Field></div>
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>It is sent</Button>
            </form>}
        </Card>
    );
}

function CloseForm({ c, onDone }: { c: ClaimFile; onDone: () => void }) {
    const form = useForm({ reason: '' as keyof typeof claimRules.closeReasons | '', words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/${c.id}/close`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Why is there no claim?" options={Object.entries(claimRules.closeReasons) as [keyof typeof claimRules.closeReasons, string][]} value={form.data.reason} onPick={(reason) => { form.setData('reason', reason); form.clearErrors(); }} error={form.errors.reason} />
            <Field label="In a few words" htmlFor="close-words" error={form.errors.words}><input id="close-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>No claim</Button></div>
        </form>
    );
}

/** The bill was cancelled, but the medical aid has the claim and could still pay. */
function TakeBack({ c, t }: { c: ClaimFile; t: NonNullable<ClaimFile['takeBack']> }) {
    const waits = t.state === 'waiting';
    useEffect(() => { if (!waits) return; const i = setInterval(() => router.reload({ only: ['claim'] }), 4_000); return () => clearInterval(i); }, [waits]);
    return (
        <Card area={t.state === 'done' ? 'money' : 'support'} title={t.state === 'done' ? 'Taken back at the medical aid' : 'The medical aid still has this claim'}>
            {t.state === 'done' ? <p>They do not pay it. The reference stands below under What happened.</p> : waits ? <p role="status">We ask them now. Most answers come within a minute.</p>
                : <><p>The bill is cancelled, so nobody is to pay it.{t.state === 'refused' && <> <b>They say:</b> {t.reason}</>}{t.state === 'lost' && ' They did not answer.'}</p><Button className="mt-3 min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/claims/${c.id}/take-back`, {}, { preserveScroll: true })}>{t.state === 'none' ? 'Take it back there' : 'Ask again'}</Button></>}
        </Card>
    );
}

export default function Claim({ claim: c, ...frame }: CentreFrame & { claim: ClaimFile }) {
    const [more, setMore] = useState<'' | 'extra' | 'ask' | 'back' | 'theirs' | 'close'>('');
    const [code, setCode] = useState(false);
    const says = claimSays(c);
    const open = c.state === 'open';
    const linked = c.given?.way === 'Through the link';
    return (
        <CentreShell at="claims" title="Claim" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button>{c.may.work && <Button quiet onClick={() => router.visit(`/centre/bills/${c.billId}`)}>Bill {c.bill}</Button>}{c.stay && <Button quiet onClick={() => router.visit(`/centre/stay-claims/${c.id}`)}>The stay</Button>}</div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-0"><h2 className="text-3xl break-words">{c.patient}</h2><p className="mt-1 text-lg break-words">{c.scheme || 'No medical aid'}, {day(c.day)}. Treated by {c.person || 'nobody'}</p><p className="mt-2 flex flex-wrap gap-2"><Pill area={says.area}>{says.words}</Pill>{(open || c.state === 'ready') && <Pill area={c.days <= 30 ? 'support' : 'centres'}>{leftWords(c.days)}</Pill>}</p></div>
                <p className="num text-4xl">{money(c.cents)}</p>
            </section>
            {c.backUntil && open && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>The medical aid sent it back.</b> Repair it until {day(c.backUntil)}.{c.link?.job?.state === 'refused' && c.link.job.reason && <> They say: {c.link.job.reason}</>}</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {open && c.may.confirm && <Codes key={c.confirmedAt ?? c.id} c={c} />}
                    {open && (!c.may.confirm || c.confirmed) && <Problems key={c.problems.map((p) => p.key).join()} c={c} />}
                    {c.state === 'ready' && <Ready c={c} />}
                    {c.state === 'going' && <Going c={c} />}
                    {c.state === 'given' && c.given && <Card area="centres" title={linked ? 'The medical aid has it' : 'Sent by hand'}><p>{c.given.way}, {day(c.given.on)}{!linked && `, by ${c.given.by}`}.{c.given.reference && ` Reference ${c.given.reference}.`}</p>{linked && !c.answer?.now && c.link?.job && c.link.job.cents !== null && <p className="mt-2 rounded-2xl bg-k-tint p-3">They say they pay <b>{money(c.link.job.cents)}</b>{c.link.job.cents < c.cents && <>, the patient {money(c.cents - c.link.job.cents)}</>}. The money comes straight to your account.</p>}</Card>}
                    {c.answer && <AnswerCard key={`${c.answer.now?.id}${c.answer.now?.confirmed?.at}`} c={c} a={c.answer} />}
                    {c.proof && <Card area="control" title="Papers and letters" note="When they want to know more, or pay too little"><Button quiet icon={Files} className="max-sm:w-full" onClick={() => router.visit(`/centre/claims/${c.id}/proof`)}>Open</Button></Card>}
                    {c.takeBack && <TakeBack c={c} t={c.takeBack} />}
                    {c.state === 'closed' && <Card title="No claim"><p>{c.closed}.</p></Card>}
                    {open && c.may.work && (c.needs.auth || c.needs.referral || c.auth || c.referral || more === 'extra') && <Extra key={`${c.auth}${c.authUntil}${c.referral}`} c={c} />}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="On the claim">
                        <ul aria-label="Services">{c.lines.map((l) => <li key={l.id} className="flex justify-between gap-3 border-b border-line py-2"><span className="min-w-0 break-words"><b>{l.name}</b><span className="block text-mute">{l.quantity} ×, {l.code ? `code ${l.code}` : 'no code'}</span></span><span className="tabular-nums">{money(l.cents)}</span></li>)}</ul>
                        <dl className="mt-3 grid gap-2">{([['Codes', c.confirmed && c.codes.length ? c.codes.map((x) => x.code).join(', ') : 'Not confirmed'], ['Confirmed by', c.confirmed && c.confirmedAt ? `${c.confirmedBy}, ${when(c.confirmedAt)}` : ''], ['Member number', c.aid ? `${c.aid.member}${c.aid.dependant ? `, dependant ${c.aid.dependant}` : ''}` : ''], ['Main member', c.member]] as const).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl>
                    </Card>
                    <Card area="centres" title="What the medical aid said" note="It is no promise to pay">
                        {c.check ? <p>{day(c.check.day)}, {claimRules.checkWays[c.check.way].toLowerCase()}: {claimRules.active[c.check.active].toLowerCase()}. {claimRules.left[c.check.left]}{c.check.cents !== null && `, ${money(c.check.cents)} left`}.{c.check.reference && ` Reference ${c.check.reference}.`}</p> : <p>Nobody has asked yet.</p>}
                        {c.share && <p className="mt-2 rounded-2xl bg-k-tint p-3"><b>Our guess:</b> the medical aid pays {money(c.share.aid)}, the patient {money(c.share.patient)}.</p>}
                        {c.may.check && <Button quiet className={`mt-3 ${small}`} onClick={() => router.visit(`/centre/claims/patients/${c.patientId}`)}>Medical aid of the patient</Button>}
                    </Card>
                    {c.may.work && c.state !== 'gone' && c.state !== 'going' && <Card title="More">
                        {(more === '' || more === 'extra') && <div className="flex flex-wrap gap-2">{open && c.person && <Button quiet className={small} onClick={() => setMore('ask')}>Ask about the codes</Button>}{open && more !== 'extra' && !c.needs.auth && !c.needs.referral && !c.auth && !c.referral && <Button quiet className={small} onClick={() => setMore('extra')}>Add a yes or a referral</Button>}{!open && <Button quiet className={small} onClick={() => setMore('back')}>Open it again</Button>}{c.state === 'given' && <Button quiet className={small} onClick={() => setMore('theirs')}>The medical aid sent it back</Button>}{(open || c.state === 'ready') && <Button quiet className={small} onClick={() => setMore('close')}>No claim</Button>}</div>}
                        {more === 'ask' && <WordsForm path={`/centre/claims/${c.id}/ask`} name="words" label="What do you want to know?" button="Ask" onDone={() => setMore('')} />}
                        {(more === 'back' || more === 'theirs') && <WordsForm path={`/centre/claims/${c.id}/back`} name="words" more={{ theirs: more === 'theirs', code: more === 'theirs' && code }} extra={more === 'theirs' && c.learns ? <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className={box} checked={code} onChange={(e) => setCode(e.target.checked)} /><span>It is about the code of the illness</span></label> : undefined} label={more === 'theirs' ? 'What do they say?' : 'Why?'} button="Open it again" onDone={() => setMore('')} />}
                        {more === 'close' && <CloseForm c={c} onDone={() => setMore('')} />}
                    </Card>}
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{c.history.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
