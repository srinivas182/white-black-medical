import { afterCheck, answerWords, reportParts, thingSteps, type AfterAnswer, type AfterFile as File, type AfterStep, type HomeThing, type NextDoor, type NextReport, type NextTalk, type ReportPart, type ThingState } from '@bwm/domain/after-home';
import { newKey } from '@bwm/domain/bill';
import { dial } from '@bwm/domain/going-home';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, House, KeyRound, Pencil, Phone, PhoneCall, PhoneOff, Plus, Printer, Signature, Stethoscope, X } from 'lucide-react';
import { useState } from 'react';
import { ReportWords } from '@/kit/afterhome';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Errors = Record<string, string | undefined>;
const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const kinds: Record<AfterStep['kind'], string> = { asked: 'asked in the app', said: 'answered in the app', called: 'called', missed: 'called, nobody took the phone', stop: 'wrote that nobody calls any more' };

function Call({ f, onDone }: { f: File; onDone: () => void }) {
    const r = f.rule!;
    const form = useForm({ rule: r.id, answers: {} as Record<string, AfterAnswer>, who: '', words: '', agreed: '', key: newKey() });
    const e = form.errors as Errors;
    const text = (id: 'words' | 'agreed', label: string) => <Field label={label} unit="can stay empty" htmlFor={`c-${id}`} error={e[id]}><textarea id={`c-${id}`} rows={2} maxLength={600} value={form.data[id]} onChange={(x) => form.setData(id, x.target.value)} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/after-home/${f.stay}/called`, { onSuccess: (p) => { if (taken(p)) { onDone(); window.scrollTo(0, 0); } } }); }}>
            {r.questions.map((q) => <div key={q.key} className="rounded-2xl border-[1.5px] border-line p-3.5"><Chips label={q.words} options={(['yes', 'no', 'unknown'] as AfterAnswer[]).map((a) => [a, answerWords[a]])} value={form.data.answers[q.key] ?? ''} onPick={(a) => { form.setData('answers', { ...form.data.answers, [q.key]: a as AfterAnswer }); form.clearErrors(`answers.${q.key}` as never); }} error={e[`answers.${q.key}`]} /></div>)}
            <Field label="With whom did you talk?" htmlFor="c-who" error={e.who}><input id="c-who" maxLength={100} autoComplete="off" value={form.data.who} onChange={(x) => { form.setData('who', x.target.value); form.clearErrors('who'); }} /></Field>
            {text('words', 'What did this person say?')}{text('agreed', 'What did you agree? The patient can read it')}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Words({ path, label, send, onDone, more = {}, min }: { path: string; label: string; send: string; onDone: () => void; more?: Record<string, string>; min?: string }) {
    const form = useForm({ words: '', key: newKey(), ...more });
    return <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}><Field label={label} unit={min} htmlFor="w-words" error={form.errors.words}><textarea id="w-words" rows={2} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{send}</Button></div></form>;
}

/** How this person is. The answer that worries stands on top until a doctor has looked. */
function Check1({ f }: { f: File }) {
    const [does, setDoes] = useState<'call' | 'missed' | 'stop' | 'seen' | null>(null);
    const path = `/centre/after-home/${f.stay}`;
    const last = f.steps.find((s) => (s.kind === 'said' || s.kind === 'called') && !s.seen && (s.look || (s.kind === 'said' && s.words !== '')));
    const back = () => setDoes(null);
    const may = f.gone && f.rule && !f.died;
    return (
        <Card area={f.check === 'look' ? 'store' : 'day'} title="How is it at home?" note={!f.rule ? 'No questions are signed yet' : f.due ? `Asked from ${day(f.due)}` : `${f.rule.days} ${f.rule.days === 1 ? 'day' : 'days'} after going home`}>
            {last && <div className={`mb-4 rounded-2xl border-2 p-3.5 ${last.look ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><p className="font-head text-lg font-bold">{last.look ? 'This worries. A doctor has to look now' : 'Read what this person writes'}</p><Said s={last} />
                {last.look && !f.can.sign ? <p className="mt-2 font-semibold">Tell a doctor by voice. Is it urgent? Send an ambulance.</p> : does === 'seen' ? <Words path={`${path}/seen/${last.id}`} label="What happens now?" send="I have looked at it" onDone={back} /> : <Button className="mt-3" icon={Check} onClick={() => setDoes('seen')}>{last.look ? 'I have looked at it' : 'I have read it'}</Button>}</div>}
            {does === 'call' ? <Call f={f} onDone={back} /> : does === 'missed' ? <Words path={`${path}/missed`} label="Something to add?" min="can stay empty" send="Nobody took the phone" onDone={back} /> : does === 'stop' ? <Words path={`${path}/stop`} label="Why does nobody call any more?" send="Nobody calls any more" onDone={back} />
                : may && does !== 'seen' && <div className="flex flex-wrap gap-2.5"><Button quiet={!['call', 'lost', 'look'].includes(f.check) || (f.check === 'look' && f.can.sign)} icon={PhoneCall} onClick={() => setDoes('call')}>We talked</Button><Button quiet icon={PhoneOff} onClick={() => setDoes('missed')}>Nobody took the phone</Button>{!['done', 'stop', 'read', 'look'].includes(f.check) && <Button quiet onClick={() => setDoes('stop')}>Do not call any more</Button>}</div>}
            {f.steps.length === 0 ? <p className="mt-3 text-mute">Nobody has asked yet.</p> : <ul className="mt-4 grid gap-3">{f.steps.filter((s) => s !== last).map((s) => <li key={s.id} className="border-t border-line pt-3 break-words"><b>{s.by}</b> {kinds[s.kind]}<span className="block text-mute">{clock(s.at)}</span><Said s={s} />{s.seen && <p className="mt-1.5 rounded-2xl bg-k-tint p-3"><b>{s.seen.by}:</b> {s.seen.words}<span className="block text-mute">{clock(s.seen.at)}</span></p>}</li>)}</ul>}
        </Card>
    );
}

const Said = ({ s }: { s: AfterStep }) => <div className="mt-1 grid gap-1 break-words">{s.answers.map((a, i) => <p key={i} className={a.look ? 'font-semibold text-bad' : ''}>{a.words} <b>{answerWords[a.answer]}</b></p>)}{s.words && <p>"{s.words}"</p>}{s.who && <p className="text-mute">Talked with {s.who}</p>}{s.agreed && <p><b>Agreed:</b> {s.agreed}</p>}</div>;

function AddThing({ f, onDone }: { f: File; onDone: () => void }) {
    const form = useForm({ name: '', from: '', phone: '', needed: '', back: '', key: newKey() });
    const set = (k: 'name' | 'from' | 'phone' | 'needed' | 'back') => ({ id: `t-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(); } });
    return (
        <form noValidate className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/after-home/${f.stay}/things`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What does this person need at home?" htmlFor="t-name" error={form.errors.name}><input {...set('name')} maxLength={120} autoComplete="off" /></Field>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Who brings or lends it?" unit="can stay empty" htmlFor="t-from" error={form.errors.from}><input {...set('from')} maxLength={120} autoComplete="off" /></Field><Field label="Phone" unit="can stay empty" htmlFor="t-phone" error={form.errors.phone}><input {...set('phone')} type="tel" maxLength={30} /></Field><Field label="Needed on" unit="can stay empty" htmlFor="t-needed" error={form.errors.needed}><input {...set('needed')} type="date" /></Field><Field label="Goes back on" unit="only when it is lent" htmlFor="t-back" error={form.errors.back}><input {...set('back')} type="date" /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Put it on the list</Button></div>
        </form>
    );
}

const nextStep: Record<ThingState, [ThingState, string][]> = { wanted: [['asked', 'It is arranged'], ['there', 'It is there']], asked: [['there', 'It is there']], there: [['shown', 'Shown how it works'], ['back', 'It went back']], shown: [['back', 'It went back']], back: [], off: [] };

function Thing({ f, x }: { f: File; x: HomeThing }) {
    const [busy, setBusy] = useState(false);
    const go = (state: ThingState) => router.post(`/centre/after-home/${f.stay}/things/${x.id}`, { state, words: '', key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const next = nextStep[x.state].filter(([s]) => s !== 'back' || x.back);
    return (
        <li className="border-b border-line pb-3 last:border-0 last:pb-0"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 basis-48 font-head text-lg break-words">{x.name}</b><Pill area={x.late ? 'store' : ['there', 'shown'].includes(x.state) ? 'money' : ['back', 'off'].includes(x.state) ? 'setup' : 'day'}>{x.late ? 'Late' : thingSteps[x.state]}</Pill></div>
            <p className="break-words text-mute">{[x.late && thingSteps[x.state], x.from, x.needed && `needed on ${day(x.needed)}`, x.back && `goes back on ${day(x.back)}`].filter(Boolean).join(', ')}{x.phone && <> <a className="inline-flex min-h-11 items-center font-semibold whitespace-nowrap underline" href={dial(x.phone)}>{x.phone}</a></>}</p><p className="text-mute">{x.by}, {clock(x.at)}</p>
            {f.can.write && !['back', 'off'].includes(x.state) && <div className="mt-2 flex flex-wrap gap-2.5">{next.map(([s, words]) => <Button key={s} quiet className={small} disabled={busy} aria-label={`${words}: ${x.name}`} onClick={() => go(s)}>{words}</Button>)}{['wanted', 'asked'].includes(x.state) && <Button quiet className={small} disabled={busy} aria-label={`Not needed: ${x.name}`} onClick={() => go('off')}>Not needed</Button>}</div>}</li>
    );
}

function WriteReport({ f, onDone }: { f: File; onDone: () => void }) {
    const from = f.draft ?? f.report;
    const parts = Object.keys(reportParts) as ReportPart[];
    const begin: Partial<Record<ReportPart, string>> = { for: f.begin.for, done: f.begin.done };
    const form = useForm({ parts: Object.fromEntries(parts.map((k) => [k, from ? (from.parts.find((p) => p.key === k)?.words ?? '') : (begin[k] ?? '')])) as Record<ReportPart, string>, asks: from?.asks.map((a) => ({ words: a.words, day: a.day ?? '' })) ?? ([] as { words: string; day: string }[]), name: from?.contact.name ?? f.begin.contact.name, phone: from?.contact.phone ?? f.begin.contact.phone, key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <Card area="control" title={f.report ? 'A new version of the report' : 'The report for the next doctor'} note="For doctors, not for the patient. The patient can read it" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((v) => ({ ...v, asks: v.asks.map((a) => ({ ...a, day: a.day || null })) }) as never); form.post(`/centre/after-home/${f.stay}/report`, { onSuccess: (p) => { if (taken(p)) { onDone(); window.scrollTo(0, 0); } } }); }}>
            {!from && f.begin.for !== '' && <p className="rounded-2xl bg-[#e8ecff] p-3.5">The first two parts come from the page for home. That was written for the patient: make it exact for a doctor.</p>}
            {parts.map((k) => <Field key={k} label={reportParts[k]} unit={['for', 'done', 'now'].includes(k) ? undefined : 'can stay empty'} htmlFor={`r-${k}`} error={e[`parts.${k}`]}><textarea id={`r-${k}`} rows={k === 'done' ? 4 : 2} maxLength={2000} value={d.parts[k]} onChange={(x) => set({ parts: { ...d.parts, [k]: x.target.value } })} /></Field>)}
            <fieldset className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-head text-lg font-bold">What should the next doctor do?</legend>{d.asks.map((a, i) => <div key={i} className="grid items-end gap-2 sm:grid-cols-[1fr_11rem_auto]"><Field label={`Please do ${i + 1}`} htmlFor={`r-a${i}`} error={e[`asks.${i}.words`]}><input id={`r-a${i}`} maxLength={300} autoComplete="off" value={a.words} onChange={(x) => set({ asks: d.asks.map((y, j) => (j === i ? { ...y, words: x.target.value } : y)) })} /></Field><Field label="Until" unit="can stay empty" htmlFor={`r-d${i}`} error={e[`asks.${i}.day`]}><input id={`r-d${i}`} type="date" value={a.day} onChange={(x) => set({ asks: d.asks.map((y, j) => (j === i ? { ...y, day: x.target.value } : y)) })} /></Field><Button quiet icon={X} aria-label={`Take out line ${i + 1}`} onClick={() => set({ asks: d.asks.filter((_, j) => j !== i) })}>{''}</Button></div>)}<Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => set({ asks: [...d.asks, { words: '', day: '' }] })}>One more line</Button></fieldset>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Whom does the next doctor call here?" htmlFor="r-name" error={e.name}><input id="r-name" maxLength={120} autoComplete="off" value={d.name} onChange={(x) => set({ name: x.target.value })} /></Field><Field label="Phone" htmlFor="r-phone" error={e.phone}><input id="r-phone" type="tel" maxLength={30} value={d.phone} onChange={(x) => set({ phone: x.target.value })} /></Field></div>
            <p>The medicines are not written here. The list for home of the day of the signature goes in by itself.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function Draft({ f, r, onEdit }: { f: File; r: NextReport; onEdit: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area="day" title="Not signed yet" note={`Written by ${r.by}, ${clock(r.at)}. Nobody outside sees it`} className="mb-4"><ReportWords r={r} />
            <p className="mt-3 text-mute">The medicines come in with the signature.{f.report && ' A yes to the old version does not count for this one.'}</p>
            {f.can.sign && <form noValidate className="mt-4 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/after-home/reports/${r.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and it is right</Tick>{wrong(form.errors.read)}<div className="flex flex-wrap gap-2.5"><Button quiet icon={Pencil} onClick={onEdit}>Change it</Button><Button type="submit" icon={Signature} className="flex-1" disabled={form.processing}>Sign it</Button></div></form>}
        </Card>
    );
}

function AskWho({ r, onDone }: { r: NextReport; onDone: () => void }) {
    const form = useForm({ name: '', practice: '', phone: '', key: newKey() });
    const set = (k: 'name' | 'practice' | 'phone') => ({ id: `n-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(); } });
    return <form noValidate className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/after-home/reports/${r.id}/ask`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}><Field label="Which doctor?" unit="the patient says who" htmlFor="n-name" error={form.errors.name}><input {...set('name')} maxLength={120} autoComplete="off" /></Field><div className="grid gap-4 sm:grid-cols-2"><Field label="Practice or clinic" htmlFor="n-practice" error={form.errors.practice}><input {...set('practice')} maxLength={120} autoComplete="off" /></Field><Field label="Phone there" htmlFor="n-phone" error={form.errors.phone}><input {...set('phone')} type="tel" maxLength={30} /></Field></div><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Ask the patient</Button></div></form>;
}

function Answer({ d, f, priv }: { d: NextDoor; f: File; priv: boolean }) {
    const form = useForm({ yes: null as boolean | null, by: '', told: false as boolean });
    const e = form.errors as Errors;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-white p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/after-home/doors/${d.id}/answer`, { preserveScroll: true }); }}>
            <p>{f.inApp ? 'The patient can answer in the app. Or write here what was said at the bed or by phone.' : 'This person is not in the app. Ask at the bed or by phone.'}</p>
            {priv && <p className="rounded-2xl bg-[#fff1cf] p-3"><b>The report tells something very private.</b> Say that before you ask.</p>}
            <Chips label={`May ${d.who.name} read the report?`} options={[['yes', 'Yes'], ['no', 'No']]} value={form.data.yes === null ? '' : form.data.yes ? 'yes' : 'no'} onPick={(v) => { form.setData('yes', v === 'yes'); form.clearErrors(); }} error={e.yes} />
            <Field label="Who said it?" htmlFor="y-by" error={e.by}><input id="y-by" maxLength={100} autoComplete="off" value={form.data.by} onChange={(x) => { form.setData('by', x.target.value); form.clearErrors(); }} /></Field>
            {form.data.yes && <><Tick on={form.data.told} onFlip={() => { form.setData('told', !form.data.told); form.clearErrors(); }}>This person knows what stands in the report, and that no is all right too</Tick>{wrong(e.told)}</>}
            <Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Write the answer down</Button>
        </form>
    );
}

function Talk({ d, t, may }: { d: NextDoor; t: NextTalk; may: boolean }) {
    const [open, setOpen] = useState(false);
    return <li className={`rounded-2xl border-2 bg-white p-3 break-words ${t.reply ? 'border-line' : 'border-bad'}`}><b>{t.words}</b><span className="block text-mute">{d.who.name}, {clock(t.at)}</span>{t.reply ? <p className="mt-1.5">{t.reply.words}<span className="block text-mute">{t.reply.by}, {clock(t.reply.at)}</span></p> : may && (open ? <Words path={`/centre/after-home/doors/${d.id}/reply/${t.id}`} label="Your answer" send="Answer it" onDone={() => setOpen(false)} /> : <Button className={`${small} mt-2`} aria-label={`Answer: ${t.words}`} onClick={() => setOpen(true)}>Answer</Button>)}</li>;
}

const doorPills: Record<NextDoor['state'], [string, 'day' | 'money' | 'setup' | 'centres' | 'store']> = { asked: ['The patient is asked', 'centres'], yes: ['The patient said yes', 'day'], no: ['The patient said no', 'setup'], open: ['Open', 'money'], over: ['The time is over', 'setup'], stopped: ['Stopped', 'setup'] };
const whys: Record<string, string> = { centre: 'by the hospital', patient: 'by the patient', codes: 'after too many wrong codes', newer: 'because there is a newer report' };

function Door({ f, d, r, made }: { f: File; d: NextDoor; r: NextReport; made: { link: string; code: string } | null }) {
    const [busy, setBusy] = useState(false);
    const go = (what: 'open' | 'stop') => router.post(`/centre/after-home/doors/${d.id}/${what}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const [words, area] = d.late ? (['Not read, call', 'store'] as const) : d.state === 'open' && !d.read ? (['Not read yet', 'centres'] as const) : d.state === 'open' ? (['Read', 'money'] as const) : doorPills[d.state];
    return (
        <li className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><p className="min-w-0 flex-1 basis-52 break-words"><b className="font-head text-lg">{d.who.name}</b><span className="block">{d.who.practice}, <a className="inline-flex min-h-11 items-center font-semibold whitespace-nowrap underline" href={dial(d.who.phone)}>{d.who.phone}</a></span></p><Pill area={area}>{words}</Pill></div>
            <div className="text-mute">{d.answer && <p>{d.answer.by} said {d.state === 'no' ? 'no' : 'yes'} {d.answer.how === 'app' ? 'in the app' : 'to us'}, {clock(d.answer.at)}</p>}{d.opened && <p>Link made {clock(d.opened)}{d.until && d.state === 'open' && `, works until ${clock(d.until)}`}</p>}{d.read && <p>Opened first {clock(d.read)}</p>}{d.state === 'stopped' && <p>Stopped {whys[d.why ?? ''] ?? ''}</p>}</div>
            {d.took && <p className="flex items-start gap-2 font-semibold"><Check size={22} aria-hidden className="shrink-0 text-good" />{d.took.by} has read it and goes on with the care, {clock(d.took.at)}</p>}
            {d.state === 'asked' && <Answer d={d} f={f} priv={r.private} />}
            {made && <div className="grid gap-3 rounded-2xl border-2 border-k bg-white p-3.5"><p><b>Shown only now.</b> Send the link to the practice. Tell the code by phone, never in the same message.</p><p className="break-all" data-testid="next-link">{made.link}</p><Button quiet icon={Copy} className={`${small} justify-self-start`} onClick={() => void navigator.clipboard?.writeText(made.link)}>Copy the link</Button><p>Code<b className="num block font-head text-3xl tracking-wider" data-testid="next-code">{made.code}</b></p></div>}
            {d.talk.length > 0 && <ul className="grid gap-2">{d.talk.map((t) => <Talk key={t.id} d={d} t={t} may={f.can.sign} />)}</ul>}
            <div className="flex flex-wrap gap-2.5">{d.state === 'yes' && <Button icon={KeyRound} disabled={busy} onClick={() => go('open')}>Make the link and the code</Button>}{d.state === 'open' && !made && <Button quiet icon={KeyRound} className={small} disabled={busy} onClick={() => go('open')}>New link and code</Button>}{['asked', 'yes', 'open'].includes(d.state) && <Button quiet className={small} disabled={busy} aria-label={`Stop it: ${d.who.name}`} onClick={() => go('stop')}>Stop it</Button>}</div>
        </li>
    );
}

/** One person after going home: how it is, the things, and the report for the next doctor. */
export default function AfterFile({ file: f, door, ...frame }: CentreFrame & { file: File; door: { id: string; link: string; code: string } | null }) {
    const [does, setDoes] = useState<'report' | 'thing' | 'who' | null>(null);
    const s = afterCheck(f);
    const back = () => setDoes(null);
    const write = () => { setDoes('report'); window.scrollTo(0, 0); };
    return (
        <CentreShell at="goingHome" title="After going home" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/after-home')}>Everybody</Button><Button quiet icon={House} onClick={() => router.visit(`/centre/going-home/${f.stay}`)}>Page for home</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{f.patient.name}</h2><p className="mt-1 text-lg">{f.gone ? `Went home ${clock(f.gone)}` : 'Is still here'}</p><p>File {f.patient.number}, {f.patient.age} years, born {day(f.patient.birthDate)}</p></div><Pill area={f.died ? 'setup' : s.area}>{f.died ? 'Has died' : s.words}</Pill></div>
                {f.patient.phone && !f.died && <div className="mt-4"><a href={dial(f.patient.phone)} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-4 font-semibold"><Phone size={20} aria-hidden />Call {f.patient.phone}</a></div>}</section>
            {f.died ? <p className="rounded-3xl border-2 border-ink bg-white p-4 text-lg">This person has died. Nobody calls, and nothing is sent. Talk with the family.</p> : <>
                {does === 'report' && <WriteReport f={f} onDone={back} />}
                {f.draft && does !== 'report' && <Draft key={f.draft.id} f={f} r={f.draft} onEdit={write} />}
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <div className="grid min-w-0 gap-4"><Check1 key={f.steps.length} f={f} />
                        <Card area="centres" title="Things for the home" note="Nothing is ordered here. Somebody arranges it">{f.things.length === 0 ? <p className="text-mute">Nothing is needed so far.</p> : <ul className="grid gap-3">{f.things.map((x) => <Thing key={x.id} f={f} x={x} />)}</ul>}{f.can.write && (does === 'thing' ? <AddThing f={f} onDone={back} /> : <Button quiet icon={Plus} className={`${small} mt-4`} onClick={() => setDoes('thing')}>One more thing</Button>)}</Card></div>
                    <div className="grid min-w-0 gap-4">
                        <Card area="control" title="Report for the next doctor" note={f.report ? `Signed by ${f.report.signed!.by}, ${clock(f.report.signed!.at)}` : 'It goes out only after a yes of the patient'}>
                            {!f.report ? <p>{f.draft ? 'It waits for the signature.' : f.can.sign ? 'Nobody has written it yet.' : 'A doctor writes it.'}</p> : <><ul className="grid gap-3">{f.doors.map((d) => <Door key={d.id} f={f} d={d} r={f.report!} made={door?.id === d.id ? door : null} />)}</ul>{f.doors.length === 0 && does !== 'who' && <p>Nobody outside can read it. Ask the patient who treats this person at home.</p>}
                                {does === 'who' ? <AskWho r={f.report} onDone={back} /> : <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet={f.doors.length > 0} icon={Stethoscope} onClick={() => setDoes('who')}>{f.doors.length > 0 ? 'Another doctor' : 'Who may read it?'}</Button><Button quiet icon={Printer} onClick={() => router.visit(`/centre/after-home/${f.stay}/paper`)}>On paper</Button></div>}
                                <details className="mt-4"><summary className="min-h-11 cursor-pointer py-2 font-semibold">What stands in it</summary><div className="mt-2"><ReportWords r={f.report} /></div></details></>}
                            {f.can.sign && !f.draft && does !== 'report' && <Button quiet={!!f.report} icon={Pencil} className="mt-4" onClick={write}>{f.report ? 'New version' : 'Write the report'}</Button>}
                        </Card></div>
                </div></>}
        </CentreShell>
    );
}
