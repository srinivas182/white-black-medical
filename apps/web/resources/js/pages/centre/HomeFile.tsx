import { newKey } from '@bwm/domain/bill';
import { homeLook, homeTopics, topicKeys, type HomeAsk, type HomeFile as File, type HomeKind, type HomePaper, type HomeTopic } from '@bwm/domain/going-home';
import { lineWords } from '@bwm/domain/stay-medicines';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BedDouble, Check, CircleAlert, Ear, HeartPulse, Languages as Tongue, Pencil, Phone, Printer, Signature } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { Languages, LinesEditor, PageLines, toDraft, toSend, Translate, type Draft } from '@/kit/gohome';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

const kinds: HomeKind[] = ['why', 'done', 'home', 'now', 'call', 'next', 'contact'];
const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const steps: Record<string, string> = { said: 'said back', heard: 'listened to', read: 'has read it', given: 'gave the paper to', ask: 'asked', reply: 'answered' };

/** The sheet fills in, a person writes what belongs to this patient. */
function Write({ f, onDone }: { f: File; onDone: () => void }) {
    const from = f.draft ?? f.paper;
    const form = useForm<{ sheet: string | null; lines: Draft[]; asksUntil: string; key: string }>({ sheet: from?.sheet ?? null, lines: from?.lines.map(toDraft) ?? [], asksUntil: from?.asksUntil && from.asksUntil >= f.today ? from.asksUntil : '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (more: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...more })); form.clearErrors(); };
    // Another sheet takes the lines of the old one away, and keeps what somebody wrote.
    const pick = (id: string) => { const old = f.sheets.find((s) => s.id === form.data.sheet)?.lines ?? []; const now = f.sheets.find((s) => s.id === id)?.lines ?? []; put({ sheet: id || null, lines: [...now.map(toDraft), ...form.data.lines.filter((l) => !old.some((o) => o.key === l.key && o.words === l.words)).map((l) => ({ ...l, key: '' }))] }); };
    return (
        <Card area="setup" title={f.paper ? 'A new version' : 'Write the page'} note="In words that somebody without school can follow" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, lines: toSend(d.lines), asksUntil: d.asksUntil || null }) as never); form.post(`/centre/going-home/${f.stay}`, { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {f.sheets.length > 0 && <Field label="Begin with a sheet of the hospital" unit="then change what is different here" htmlFor="h-sheet" error={errors.sheet}><select id="h-sheet" value={form.data.sheet ?? ''} onChange={(e) => pick(e.target.value)}><option value="">Without a sheet</option>{f.sheets.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>}
            <LinesEditor lines={form.data.lines} kinds={kinds} errors={errors} today={f.today} onChange={(lines) => put({ lines })} />
            <p>The medicines are not written here. They come from the medicine list for home, so nobody writes them twice.</p>
            <Field label="Questions in the app until" unit="empty: only by phone" htmlFor="h-until" error={errors.asksUntil}><input id="h-until" type="date" min={f.today} value={form.data.asksUntil} onChange={(e) => put({ asksUntil: e.target.value })} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function Sign({ f, p, onEdit }: { f: File; p: HomePaper; onEdit: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area="day" title={f.paper ? 'The new version is not signed' : 'Not signed yet'} note={`Written by ${p.by}, ${clock(p.at)}. The patient does not see it`} className="mb-4">
            <PageLines lines={p.lines} text={p.texts.en!} />
            {f.paper && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>The patient has the old page.</b> After the signature the new one counts, and it is said back again.</p>}
            {f.can.sign ? <form noValidate className="mt-4 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/going-home/pages/${p.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and it is right for this patient</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} className="min-h-14" disabled={form.processing}>Sign it</Button></form> : <p className="mt-4">A doctor has to sign it. Ask for it early, so nobody waits at the door.</p>}
            {f.can.write && <Button quiet icon={Pencil} className="mt-3" onClick={onEdit}>Change it</Button>}
        </Card>
    );
}

/** The patient says it, a person listens. What was not clear is explained again: the fault is in our words. */
function Hear({ f, p, topic, onDone }: { f: File; p: HomePaper; topic: HomeTopic; onDone: () => void }) {
    const said = f.said[topic];
    const form = useForm({ topic, words: said?.right === null ? said.words : '', who: said?.right === null ? said.by : '', right: null as boolean | null, key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/going-home/pages/${p.id}/heard`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p className="rounded-2xl bg-white p-3.5 text-lg"><b>Ask like this:</b> "I want to be sure that I explained it well. {homeTopics[topic].ask}"</p>
            <Field label="Who says it?" unit="the patient, or who helps at home" htmlFor="h-who" error={errors.who}><input id="h-who" maxLength={100} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="What did this person say?" unit="in short" htmlFor="h-words" error={errors.words}><textarea id="h-words" rows={2} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Chips label="Was it clear?" options={[['yes', 'Yes, it is right'], ['no', 'I explain it once more']]} value={form.data.right === null ? '' : form.data.right ? 'yes' : 'no'} onPick={(v) => { form.setData('right', v === 'yes'); form.clearErrors(); }} error={errors.right} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Back({ f, p }: { f: File; p: HomePaper }) {
    const [does, setDoes] = useState<HomeTopic | null>(null);
    return (
        <Card area="centres" title="Said back in own words" note="No test and no points. It keeps nobody here"><ul className="grid gap-3">{topicKeys.map((k) => { const s = f.said[k]; return (
            <li key={k} data-area={!s ? 'centres' : s.right ? 'money' : s.right === null ? 'support' : 'store'} className="rounded-2xl bg-k-tint p-3.5"><div className="flex flex-wrap items-center gap-3"><IconBox icon={s?.right ? Check : Ear} /><b className="min-w-32 flex-1 font-head text-lg">{homeTopics[k].title}</b><Pill area={!s ? 'centres' : s.right ? 'money' : s.right === null ? 'support' : 'store'}>{!s ? 'Not yet' : s.right ? 'Clear' : s.right === null ? 'Listen to it' : 'Explain once more'}</Pill></div>
                {s && <p className="mt-2 break-words">"{s.words}" <span className="block text-mute">{s.by}, {clock(s.at)}{s.heard && `, heard by ${s.heard}`}</span></p>}
                {does === k ? <Hear f={f} p={p} topic={k} onDone={() => setDoes(null)} /> : <Button quiet={!!s?.right} className={`${small} mt-3`} aria-label={`${s ? 'Hear it again' : 'Hear it'}: ${homeTopics[k].title}`} onClick={() => setDoes(k)}>{s ? 'Hear it again' : 'Hear it'}</Button>}</li>); })}</ul></Card>
    );
}

function Reply({ f, a }: { f: File; a: HomeAsk }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '', talked: false as boolean, key: newKey() });
    const send = (talked: boolean) => { form.transform((d) => ({ ...d, talked })); form.post(`/centre/going-home/${f.stay}/reply/${a.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); };
    return (
        <li className={`grid gap-2 rounded-2xl border-2 p-3.5 ${a.reply ? 'border-line' : 'border-bad bg-[#fff5f6]'}`}><p className="font-head text-lg font-bold break-words">{a.words}</p><p className="text-mute">{a.by}, {clock(a.at)}</p>
            {a.reply ? <p className="rounded-2xl bg-k-tint p-3 break-words">{a.reply.words ?? 'They talked about it.'} <span className="block text-mute">{a.reply.by}, {clock(a.reply.at)}</span></p> : open ? <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send(false); }}><Field label="Your answer" unit="in simple words, the patient reads it" htmlFor={`reply-${a.id}`} error={form.errors.words}><textarea id={`reply-${a.id}`} rows={2} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Send the answer</Button></div></form>
                : <div className="flex flex-wrap gap-2.5"><Button className={small} aria-label={`Answer: ${a.words}`} onClick={() => setOpen(true)}>Answer</Button><Button quiet className={small} disabled={form.processing} aria-label={`We talked about it: ${a.words}`} onClick={() => send(true)}>We talked about it</Button></div>}
        </li>
    );
}

function Give({ f, p, onDone }: { f: File; p: HomePaper; onDone: () => void }) {
    const form = useForm({ who: '', lang: 'en', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/going-home/pages/${p.id}/given`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {p.langs.length > 1 && <Chips label="In which language?" options={p.langs.map((l) => [l.key, l.title])} value={form.data.lang} onPick={(v) => form.setData('lang', v)} />}
            <Field label="Who has the paper now?" htmlFor="g-who" error={form.errors.who}><input id="g-who" maxLength={100} autoComplete="off" placeholder={f.patient.name} value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>The paper is given</Button></div>
        </form>
    );
}

/** One patient who goes home: the page, what was said back, the paper, and questions from home. */
export default function HomeFile({ file: f, ...frame }: CentreFrame & { file: File }) {
    const [does, setDoes] = useState<'write' | 'words' | 'give' | null>(null);
    const [lang, setLang] = useState('en');
    const back = () => setDoes(null);
    const begin = (what: 'write' | 'words') => { setDoes(what); window.scrollTo(0, 0); };
    const look = homeLook({ ...f.state, draft: f.draft !== null });
    const p = f.paper;
    const shown = p?.texts[lang] ? lang : 'en';
    return (
        <CentreShell at="goingHome" title="Page for home" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/going-home')}>All</Button><Button quiet icon={BedDouble} onClick={() => router.visit(`/centre/stays/${f.stay}`)}>The stay</Button>{frame.new.includes('after-home') && <Button quiet icon={HeartPulse} onClick={() => router.visit(`/centre/after-home/${f.stay}`)}>Things and next doctor</Button>}</div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{f.patient.name}</h2><p className="mt-1 text-lg">{f.gone ? `Went home ${clock(f.gone)}` : f.may ? 'May go now' : 'Is still here'}{f.place && `. ${f.place}`}</p><p>File {f.patient.number}, {f.patient.age} years, born {day(f.patient.birthDate)}</p></div><Pill area={look.area}>{look.words}</Pill></div>
                {!does && <div className="mt-4 flex flex-wrap gap-2.5">{!p && !f.draft && f.can.write && <Button icon={Pencil} className="min-h-14 max-sm:w-full" onClick={() => begin('write')}>Write the page</Button>}{f.patient.phone && <a href={`tel:${f.patient.phone}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line bg-white px-4 font-semibold"><Phone size={20} aria-hidden />Call</a>}</div>}</section>
            {does === 'write' && <Write f={f} onDone={back} />}
            {does === 'words' && p && <Translate title="This page in another language" path={`/centre/going-home/pages/${p.id}/words`} text={p.texts.en!} missing={p.missing} onDone={back} />}
            {f.asks.some((a) => !a.reply) && <Card area="store" title="Questions from home" note="Does it sound urgent? Then call, do not write" className="mb-4"><ul className="grid gap-2.5">{f.asks.filter((a) => !a.reply).map((a) => <Reply key={a.id} f={f} a={a} />)}</ul></Card>}
            {f.draft && does !== 'write' && <Sign key={f.draft.id} f={f} p={f.draft} onEdit={() => begin('write')} />}
            {!f.medicines ? <p className="mb-4 flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-4"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>No medicine list for home is released.</b> The page then says that the patient has to ask before leaving.</span></p> : f.medicines.old && <p className="mb-4 flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-4"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>The medicines changed after the list was released.</b> Release a new list for home before this person goes.</span></p>}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    {p && <Card area="money" title="The page" note={`Signed by ${p.signed!.by}, ${clock(p.signed!.at)}`}>
                        {p.langs.length > 1 && <div className="mb-4"><Chips label="Read it in" options={p.langs.map((l) => [l.key, l.title])} value={shown} onPick={setLang} /></div>}
                        <PageLines lines={p.lines} text={p.texts[shown]!} lang={shown} />
                        <Languages words={p.words} text={p.texts.en!} me={f.me} may={f.can.write} of="this page" />
                        {f.can.write && !does && <div className="mt-4 flex flex-wrap gap-2.5">{!f.draft && <Button quiet icon={Pencil} className={small} onClick={() => begin('write')}>New version</Button>}<Button quiet icon={Tongue} className={small} onClick={() => begin('words')}>Another language</Button></div>}
                    </Card>}
                    {f.medicines && <Card area="control" title="Medicines for home" note={`Released by ${f.medicines.by}, ${clock(f.medicines.at)}`}><ul className="grid gap-2">{f.medicines.lines.map((l, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0"><b>{l.name}</b>, {lineWords(l.state as 'go')}<span className="block">{l.how}</span></li>)}</ul></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {p && <Back f={f} p={p} />}
                    {p && <Card area="support" title="On paper and in the app"><p>{f.state.given ? 'The paper was given.' : 'Nobody has written that the paper was given.'} {f.inApp ? (f.state.read ? `Read in the app in ${f.state.read}.` : 'The page is in the app, not read yet.') : 'This person is not in the app. Give the paper.'}</p>
                        <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Printer} className={small} onClick={() => router.visit(`/centre/going-home/${f.stay}/paper?lang=${shown}`)}>Print it in large letters</Button>{does !== 'give' && <Button quiet icon={Check} className={small} onClick={() => setDoes('give')}>The paper is given</Button>}</div>{does === 'give' && <Give f={f} p={p} onDone={back} />}</Card>}
                    {f.asks.some((a) => a.reply) && <Card area="control" title="Answered"><ul className="grid gap-2.5">{f.asks.filter((a) => a.reply).map((a) => <Reply key={a.id} f={f} a={a} />)}</ul></Card>}
                    <Card title="Every step">{f.steps.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{f.steps.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0"><b>{l.by}</b> {steps[l.kind]}{l.topic && ` "${homeTopics[l.topic].title}"`}{l.lang && ` in ${l.lang}`}{l.words && `: ${l.words}`}{l.right === false && ' Explained once more.'}<span className="block text-mute">{clock(l.at)}{l.old && ', about an older version'}</span></li>)}</ul>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
