import type { PictureReport, ReportVersion } from '@bwm/domain/imaging';
import { heads, nexts, talkLangs, type HeadKey, type NextKey, type PlainPhrase, type TalkLang } from '@bwm/domain/plain';
import { router, useForm } from '@inertiajs/react';
import { EyeOff, Phone, Smartphone, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { HandLines } from './follow';
import { when } from './imaging';
import { headIcons, LetterTop } from './plain';
import { Chips, small, taken, todayHere, wrong } from './special';
import { Button, Card, Choice, Field, Pill } from './ui';

export interface ReportSide {
    on: boolean; state: 'wait' | 'out' | 'else' | null; /** "me", or the name of who reads it now. */ reader: string | null; report: PictureReport | null; call: '' | 'open' | 'done'; holder: string; mine: boolean; hands: { name: string; why: string; at: string }[];
    seen: { by: string; at: string } | null; letter: { head: HeadKey; next: NextKey; nextOn: string | null; advice: string; lang: TalkLang; whole: boolean; by: string; opened: string | null } | null; sees: boolean; phrases: PlainPhrase[];
    may: { read: boolean; confirm: boolean; show: boolean; list: boolean };
}
const tick = '!size-6 !min-h-0 shrink-0';

/** One version, the conclusion first: that is what a doctor looks for. */
export function ReportText({ r }: { r: ReportVersion }) {
    return (
        <div className="grid gap-3">
            {r.why && <p className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Version {r.version}. Why it was changed:</b> {r.why}</p>}
            <div><h4 className="font-semibold text-mute">Conclusion</h4><p className="font-head text-xl font-bold break-words whitespace-pre-line">{r.conclusion}</p></div>
            <div><h4 className="font-semibold text-mute">What was seen</h4><p className="text-lg break-words whitespace-pre-line">{r.seen}</p></div>
            {r.limits && <div><h4 className="font-semibold text-mute">What limits it</h4><p className="break-words">{r.limits}</p></div>}
            <p className="break-words"><b>Compared with:</b> {r.compared.length ? r.compared.map((c) => c.words).join('; ') : 'no older picture'}</p>
            <p className="text-mute break-words">Signed by {r.by}, {r.title.toLowerCase()}, {r.registration}, {when(r.at)}. The pictures were {r.readOn}.{r.drafted && ' A computer wrote the first draft, and the words were checked by the person who signed.'}</p>
        </div>
    );
}

/** What the doctor does with it. */
function Confirm({ id, version, open }: { id: string; version: number; open: boolean }) {
    const form = useForm({ words: '', version });
    return (
        <form noValidate className={`grid gap-3 rounded-2xl p-3.5 ${open ? 'border-2 border-bad bg-[#fff5f6]' : 'bg-k-tint'}`} onSubmit={(e) => { e.preventDefault(); form.post(`/centre/imaging/orders/${id}/seen`, { preserveScroll: true }); }}>
            <Field label="What happens now?" unit={open ? undefined : 'if you like'} htmlFor="now" error={form.errors.words}><input id="now" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>I have read it</Button>
        </form>
    );
}

/** The radiologist calls. Also a doctor outside, who has no account here. */
export function Phoned({ id, version }: { id: string; version: number }) {
    const form = useForm({ who: '', reached: true, version });
    const send = (reached: boolean) => { form.transform((d) => ({ ...d, reached })); form.post(`/centre/imaging/orders/${id}/phoned`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset('who'); } }); };
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); send(true); }}>
            <Field label="Whom did you call?" unit="let them say name and finding back" htmlFor="who" error={form.errors.who}><input id="who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Phone} disabled={form.processing}>Knows it now</Button><Button quiet disabled={form.processing} onClick={() => send(false)}>Not reached</Button></div>
        </form>
    );
}

/** What the patient gets: a head, simple words of the doctor, and the next step. */
function ShowForm({ id, s, onDone }: { id: string; s: ReportSide; onDone?: () => void }) {
    const r = s.report!;
    const form = useForm({ version: r.version, head: '' as HeadKey | '', words: s.letter?.advice ?? '', next: '' as NextKey | '', nextOn: '', lang: s.letter?.lang ?? ('en' as TalkLang), whole: false as boolean, told: false as boolean, tell: true as boolean });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const set = <K extends keyof typeof d>(k: K, v: (typeof d)[K]) => { form.setData(k as never, v as never); form.clearErrors(k as never); };
    const dated = d.next !== '' && nexts[d.next].dated;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((y) => ({ ...y, nextOn: dated ? y.nextOn : null })); form.post(`/centre/imaging/orders/${id}/letter`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            {!s.sees && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>This file is not connected to an account.</b> The patient sees nothing until the desk gives a code. Please call as well.</p>}
            <fieldset className="grid gap-2.5"><legend className="mb-1.5 font-semibold">How does it look?</legend>{(Object.keys(heads) as HeadKey[]).filter((k) => !(k === 'well' && r.urgent)).map((k) => <Choice key={k} on={d.head === k} onPick={() => set('head', k)} title={heads[k].title} note={heads[k].note} icon={headIcons[k]} area={heads[k].area} />)}{wrong(e.head)}</fieldset>
            <div><Field label="What does it mean, and what now?" unit="simple words" htmlFor="plain" error={e.words}><textarea id="plain" rows={5} maxLength={2000} value={d.words} onChange={(x) => set('words', x.target.value)} /></Field>
                {s.phrases.length > 0 && <div role="group" aria-label="Ready sentences" className="mt-2 flex flex-wrap gap-2">{s.phrases.map((x) => <Button key={x.id} quiet className={small} onClick={() => set('words', [d.words.trim(), x.words].filter(Boolean).join(' '))}>{x.title}</Button>)}</div>}</div>
            <Field label="Language of your words" htmlFor="lang"><select id="lang" value={d.lang} onChange={(x) => set('lang', x.target.value as TalkLang)}>{Object.entries(talkLangs).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
            <Chips label="What comes next?" options={(Object.keys(nexts) as NextKey[]).map((k) => [k, nexts[k].title])} value={d.next} onPick={(k) => set('next', k)} error={e.next} />
            {dated && <Field label="About which day?" htmlFor="next-on" error={e.nextOn}><input id="next-on" type="date" min={todayHere()} value={d.nextOn} onChange={(x) => set('nextOn', x.target.value)} /></Field>}
            {(d.head === 'talk' || r.urgent) && <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.told} onChange={(x) => set('told', x.target.checked)} className={tick} />I have told the patient myself</label>{wrong(e.told)}</div>}
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.whole} onChange={(x) => set('whole', x.target.checked)} className={tick} /><span>The patient may read the report too<span className="block font-normal text-mute">The words of the radiologist, under yours</span></span></label>
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.tell} onChange={(x) => set('tell', x.target.checked)} className={tick} /><span>Send a message<span className="block font-normal text-mute">It says only that something is new</span></span></label>
            <Button type="submit" icon={Smartphone} className="min-h-14" disabled={form.processing}>Show it to the patient</Button>
        </form>
    );
}

function Patient({ id, s }: { id: string; s: ReportSide }) {
    const [again, setAgain] = useState(false);
    const l = s.letter;
    if (!s.may.show) return <Card area="store" title="The patient" className="mt-4"><p>{l ? 'The patient sees what the doctor wrote.' : 'A doctor decides when the patient sees it.'}</p></Card>;
    return (
        <Card area="store" title="The patient" note={l ? undefined : 'Sees nothing until you show it'} className="mt-4">
            {s.call === 'open' ? <p>First write what happens now. After that you can show it.</p> : s.reader ? <p>The report is being looked at again. Wait for the new one.</p> : l && !again ? <div className="grid gap-3">
                <LetterTop l={l} /><p className="font-semibold">{l.opened ? `Opened on ${when(l.opened)}.` : s.sees ? 'Not opened yet.' : 'Not connected to an account, so the patient cannot open it.'}{l.whole && ' The report of the radiologist can be read too.'}</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setAgain(true)}>Say it in other words</Button><Button quiet icon={EyeOff} className={small} onClick={() => router.post(`/centre/imaging/orders/${id}/hide`, {}, { preserveScroll: true })}>Take it out of the app</Button></div></div>
                : <ShowForm id={id} s={s} onDone={() => setAgain(false)} />}
        </Card>
    );
}

/** On the page of one picture: who reads it, the report, who has it, and what the patient sees. */
export function ReportCard({ id, s }: { id: string; s: ReportSide }) {
    const [busy, setBusy] = useState(false);
    const [out, setOut] = useState(false);
    const [call, setCall] = useState(false);
    const form = useForm({ words: '' });
    const go = (path: string) => router.post(`/centre/imaging/orders/${id}/${path}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const r = s.report;
    const read = s.on && s.may.read && (s.reader === null || s.reader === 'me');
    if (!r) return !s.on ? <Card title="Report" className="mt-4"><p>Nobody has read it here. The report comes as today.</p></Card> : (
        <Card area="money" title="Report" className="mt-4">
            <p className="text-lg">{s.state === 'else' ? 'The report comes from outside.' : s.reader === 'me' ? 'You are reading it.' : s.reader ? `${s.reader} is reading it now.` : s.state === null ? 'It was made before reports were written here.' : 'Waits for the radiologist.'}</p>
            <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full">{read && s.state !== 'else' && <Button className="min-h-14" disabled={busy} onClick={() => go('take')}>{s.reader === 'me' ? 'Go on reading' : 'Read it'}</Button>}
                {s.may.list && (s.state === 'wait' ? !out && <Button quiet onClick={() => setOut(true)}>Somebody outside reads it</Button> : <Button quiet disabled={busy} onClick={() => go('back')}>Put it on the list</Button>)}</div>
            {out && s.state === 'wait' && <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/imaging/orders/${id}/elsewhere`, { preserveScroll: true }); }}><Field label="Who writes the report?" htmlFor="outside" error={form.errors.words}><input id="outside" maxLength={200} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>Take it off the list</Button><Button quiet onClick={() => setOut(false)}>Back</Button></div></form>}
        </Card>
    );
    const open = s.call === 'open';
    return (
        <>
            {open && <p role="alert" className="mt-4 rounded-3xl border-2 border-bad bg-[#fff5f6] p-4 text-lg"><b>The radiologist says that this cannot wait.</b> {s.may.confirm ? 'Act now, then tap “I have read it”.' : ''}{s.holder && <> It stands with <b>{s.holder}</b> now.</>}</p>}
            {s.reader && <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4 text-lg"><TriangleAlert aria-hidden className="mt-1 shrink-0" /><span><b>The report is being looked at again{s.reader === 'me' ? ' by you' : ` by ${s.reader}`}.</b> Do not decide on it.</span></p>}
            <Card area={open ? 'store' : 'money'} title="Report" note={s.seen ? `Read by ${s.seen.by}, ${when(s.seen.at)}` : 'No doctor has read it yet'} className="mt-4">
                {r.urgent && !open && <p className="mb-3"><Pill area="support">Could not wait. Confirmed</Pill></p>}
                <ReportText r={r} />
                <div className="mt-4 grid gap-3">
                    {s.may.confirm && (open || !s.seen) && <Confirm id={id} version={r.version} open={open} />}
                    {open && s.may.read && (call ? <Phoned id={id} version={r.version} /> : <Button quiet icon={Phone} className="sm:justify-self-start" onClick={() => setCall(true)}>I called a doctor</Button>)}
                    {read && <Button quiet className="sm:justify-self-start" disabled={busy} onClick={() => go('take')}>{s.reader === 'me' ? 'Go on with the correction' : 'Correct the report'}</Button>}
                    {r.old.length > 0 && <details><summary className="min-h-11 cursor-pointer py-2 font-semibold">Older versions ({r.old.length}). They do not count any more</summary><div className="mt-2 grid gap-4">{r.old.map((o) => <div key={o.version} className="rounded-2xl border-[1.5px] border-line p-3.5"><ReportText r={o} /></div>)}</div></details>}
                </div>
            </Card>
            {s.hands.length > 0 && <Card title="Who had it" note="While it could not wait" className="mt-4"><HandLines hands={s.hands} /></Card>}
            <Patient id={id} s={s} />
        </>
    );
}
