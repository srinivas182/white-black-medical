import { newKey } from '@bwm/domain/bill';
import { clock, heads, nexts, plainRules, talkLangs, type HeadKey, type NextKey, type PlainSide, type TalkLang } from '@bwm/domain/plain';
import type { Value } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { CircleStop, EyeOff, Mic, Phone, Send, Smartphone, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { when } from './lab';
import { day } from './money';
import { DoctorVoice, headIcons, LetterTop, NumberLine, PlainLines } from './plain';
import { Chips, small, taken, todayHere, wrong } from './special';
import { Button, Card, Choice, Field, Notice, Pill, type Message } from './ui';
import { useRecorder } from './useRecorder';

/** Some words in the own voice and language of the doctor. The server lets this page use the microphone, see BenchController::result. */
function Voice({ sound, seconds, onDone, onDrop, error, by }: { sound: Blob | null; seconds: number; onDone: (s: Blob, n: number) => void; onDrop: () => void; error?: string; by: string }) {
    const [message, setMessage] = useState<Message | null>(null);
    const [src, setSrc] = useState('');
    const recorder = useRecorder((s, n) => onDone(s, Math.max(1, n)), { most: plainRules.voiceSeconds, forPhones: true });
    useEffect(() => { if (!sound) { setSrc(''); return; } const u = URL.createObjectURL(sound); setSrc(u); return () => URL.revokeObjectURL(u); }, [sound]);
    if (recorder.on) return <div className="grid gap-3 rounded-2xl bg-k-tint p-4 text-center"><p className="num text-4xl" role="timer" aria-label={`${recorder.seconds} seconds`}>{clock(recorder.seconds)}</p><div role="meter" aria-label="How loud it is" aria-valuemin={0} aria-valuemax={100} aria-valuenow={recorder.loud} className="h-3 overflow-hidden rounded-full bg-white"><div className="h-full bg-k" style={{ width: `${recorder.loud}%` }} /></div><p>Say what it means and what to do. At most {plainRules.voiceSeconds / 60} minutes.</p><Button icon={CircleStop} className="min-h-14" onClick={() => recorder.stop(true)}>Stop</Button></div>;
    return (
        <div className="grid gap-2.5"><Notice message={message} />
            {sound && src ? <div className="flex flex-wrap items-start gap-2.5"><DoctorVoice src={src} seconds={seconds} by={by} /><Button quiet icon={Trash2} onClick={onDrop}>Take it away</Button></div>
                : <Button quiet icon={Mic} className="max-sm:w-full" onClick={async () => setMessage(await recorder.start())}>Say it in my own voice</Button>}
            <p className="text-mute">If you want. In any language. For people who do not like to read.</p>{wrong(error)}</div>
    );
}

interface Props { id: string; version: number; plain: PlainSide; advice: string; me: string; /** Has to be told by a person first. */ person: boolean; values: Value[] }

/** What the patient gets: a head, simple words, the next step, and an own voice. With a look at it before it goes out. */
function LetterForm({ id, version, plain: p, advice, me, person, values }: Props) {
    const form = useForm({ seen: version, head: '' as HeadKey | '', next: '' as NextKey | '', next_on: '', lang: 'en' as TalkLang, advice, told: false as boolean, tell: true as boolean, voice: null as Blob | null, seconds: 0 });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const set = <K extends keyof typeof d>(k: K, v: (typeof d)[K]) => { form.setData(k as never, v as never); form.clearErrors(k as never); };
    const send = () => { form.transform((x) => ({ ...x, voice: x.voice ? new File([x.voice], 'voice', { type: x.voice.type }) : null, seconds: x.voice ? x.seconds : null, next_on: x.next && nexts[x.next].dated ? x.next_on : null }) as never); form.post(`/centre/tests/letters/${id}/show`, { preserveScroll: true, forceFormData: true }); };
    return (
        <form id="letter" noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); send(); }}>
            {!p.sees && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>This file is not connected to an account.</b> The patient sees nothing until the desk gives a code. Please call as well.</p>}
            <fieldset className="grid gap-2.5"><legend className="mb-1.5 font-semibold">How does it look?</legend>{(Object.keys(heads) as HeadKey[]).filter((k) => !(k === 'well' && p.odd)).map((k) => <Choice key={k} on={d.head === k} onPick={() => set('head', k)} title={heads[k].title} note={heads[k].note} icon={headIcons[k]} area={heads[k].area} />)}{p.odd && <p className="text-mute">A value is not as usual, so “{heads.well.title}” is not offered.</p>}{wrong(e.head)}</fieldset>
            <div><Field label="What does it mean, and what now?" unit="simple words" htmlFor="advice" error={e.advice}><textarea id="advice" rows={5} maxLength={600} value={d.advice} onChange={(x) => set('advice', x.target.value)} /></Field>
                {p.phrases.length > 0 && <div role="group" aria-label="Ready sentences" className="mt-2 flex flex-wrap gap-2">{p.phrases.map((x) => <Button key={x.id} quiet className={small} onClick={() => set('advice', [d.advice.trim(), x.words].filter(Boolean).join(' ').slice(0, 600))}>{x.title}</Button>)}</div>}</div>
            <Field label="Language of your words" htmlFor="lang"><select id="lang" value={d.lang} onChange={(x) => set('lang', x.target.value as TalkLang)}>{Object.entries(talkLangs).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
            <div><Voice sound={d.voice} seconds={d.seconds} by={me} error={e.voice ?? e.seconds} onDone={(s, n) => { form.setData((x) => ({ ...x, voice: s, seconds: n })); form.clearErrors(); }} onDrop={() => form.setData((x) => ({ ...x, voice: null, seconds: 0 }))} /></div>
            <Chips label="What comes next?" options={(Object.keys(nexts) as NextKey[]).map((k) => [k, nexts[k].title])} value={d.next} onPick={(k) => set('next', k)} error={e.next} />
            {d.next && nexts[d.next].dated && <Field label="About which day?" htmlFor="next-on" error={e.next_on}><input id="next-on" type="date" min={todayHere()} value={d.next_on} onChange={(x) => set('next_on', x.target.value)} /></Field>}
            {person && <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.told} onChange={(x) => set('told', x.target.checked)} className="!size-6 !min-h-0 shrink-0" />I have told the patient myself, and the patient wants it in the app</label>{wrong(e.told)}</div>}
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.tell} onChange={(x) => set('tell', x.target.checked)} className="!size-6 !min-h-0 shrink-0" /><span>Send a message<span className="block font-normal text-mute">It says only that something is new</span></span></label>
            {d.head && d.advice.trim().length > 2 && <details className="rounded-2xl border-[1.5px] border-line p-3.5"><summary className="min-h-11 cursor-pointer py-2 font-semibold">What the patient will see</summary><div className="mt-2"><LetterTop l={{ head: d.head, next: d.next || null, nextOn: d.next && nexts[d.next].dated && d.next_on ? d.next_on : null, advice: d.advice, by: me, lang: d.lang }} />{p.about && <p className="mt-4 text-mute">{p.about}</p>}<ul className="mt-2 grid gap-3">{values.map((v) => <li key={v.key}><b>{v.name}</b> {v.value} {v.unit}{p.valueWords[v.key] && <span className="block text-mute">{p.valueWords[v.key]}</span>}<NumberLine v={v} /></li>)}</ul></div></details>}
            <Button type="submit" icon={Smartphone} className="min-h-14" disabled={form.processing}>Show it to the patient</Button>
        </form>
    );
}

/** An answer in the app, or what was said in a call. */
export function AnswerForm({ id, onDone }: { id: string; onDone?: () => void }) {
    const form = useForm({ words: '' });
    const key = useRef('');
    const send = (way: 'app' | 'phone') => { key.current ||= newKey(); form.transform((d) => ({ ...d, way, key: key.current })); form.post(`/centre/tests/letters/${id}/answer`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { key.current = ''; form.reset(); onDone?.(); } } }); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send('app'); }}>
            <Field label="Your answer" unit="simple words" htmlFor={`answer-${id}`} error={form.errors.words}><textarea id={`answer-${id}`} rows={3} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} disabled={form.processing}>Send my answer</Button><Button quiet icon={Phone} disabled={form.processing} onClick={() => send('phone')}>We talked by phone</Button></div>
        </form>
    );
}

/** The card "The patient" on the page of a result. */
export function PatientSide({ shown, wait, ...x }: Props & { shown: 'yes' | 'old' | null; wait: boolean }) {
    const { plain: p, id } = x;
    const l = p.letter;
    const [again, setAgain] = useState(false);
    const [asks, setAsks] = useState(false);
    const form = shown !== 'yes' || again;
    return (
        <Card area="store" title="The patient">
            {p.lines.length > 0 && <div className="mb-4 grid gap-4"><PlainLines lines={p.lines} />{p.may && (l?.asked ? <AnswerForm id={id} /> : asks ? <AnswerForm id={id} onDone={() => setAsks(false)} /> : shown === 'yes' && <Button quiet className={small} onClick={() => setAsks(true)}>Write once more</Button>)}</div>}
            {shown === 'old' && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>The patient has seen a result that does not count any more.</b> The app says now that it is looked at again. Call, then show the new one.</p>}
            {shown === 'yes' && !again && <div className="grid gap-3">
                {l ? <><p><Pill area={heads[l.head].area} icon={headIcons[l.head]}>{heads[l.head].title}</Pill></p><p className="break-words whitespace-pre-line" lang={l.lang}>{x.advice}</p>{l.voice !== null && <DoctorVoice src={`/centre/tests/letters/${id}/voice`} seconds={l.voice} by="your words" />}<p>{nexts[l.next].title}{l.nextOn && `, ${day(l.nextOn)}`}</p>
                    <p className="font-semibold">{l.clear ? `The patient said on ${when(l.clear)} that it is clear.` : l.opened ? `Opened on ${when(l.opened)}.` : l.called ? `Not opened. Somebody called on ${when(l.called)}.` : p.sees ? 'Not opened yet.' : 'Not connected to an account, so the patient cannot open it.'}</p></>
                    : <p className="break-words"><b>The patient sees it</b> in the app, with your words: {x.advice}</p>}
                {p.may && <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => setAgain(true)}>Say it in other words</Button><Button quiet icon={EyeOff} className={small} onClick={() => router.post(`/centre/tests/letters/${id}/hide`, {}, { preserveScroll: true })}>Take it out of the app</Button></div>}
            </div>}
            {form && (!p.may ? <p>A doctor decides when the patient sees it.</p> : wait ? <p>It can be shown when the laboratory is sure.</p> : <LetterForm {...x} advice={shown === 'old' ? '' : x.advice} />)}
        </Card>
    );
}
