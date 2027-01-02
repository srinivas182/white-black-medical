import { placeKinds, type PlaceKind } from '@bwm/domain/ask';
import { answers as written, findHelp, soundsIll, type HelpAnswer } from '@bwm/domain/help';
import { money } from '@bwm/domain/place';
import { siteTotal, type SitePackage } from '@bwm/domain/website';
import { ArrowLeft, CalendarCheck, Calculator, MessageCircleQuestionMark, Phone, Rocket, Search, Sparkles, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EmergencyNumbers, token } from '@/kit/AskMe';
import { Button, Field } from '@/kit/ui';

interface FreeDay { day: string; times: string[] }
interface Given { /** HQ has connected a helper. */ helper?: boolean; answers: HelpAnswer[]; packages: SitePackage[]; times: FreeDay[] }
type View = 'home' | 'price' | 'book' | 'done';
const post = (path: string, body: unknown) => fetch(path, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() }, body: JSON.stringify(body) });
const dayName = (iso: string) => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
const pill = (on: boolean) => `min-h-11 rounded-2xl border-[1.5px] px-3 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line bg-white'}`;

/** On every page of the website: an answer at once, the price for this very place, and a talk with a person. Nothing is sent to an outside service. */
export function SiteAsk() {
    const [shown, setShown] = useState(false);
    return (
        <div data-area="centres" className="font-sans text-ink">
            <button type="button" aria-haspopup="dialog" onClick={() => setShown(true)} className="fixed right-4 bottom-4 z-20 flex min-h-14 items-center gap-2 rounded-full bg-ink px-5 font-head text-lg font-bold text-white shadow-xl lg:right-6 lg:bottom-6"><MessageCircleQuestionMark size={26} aria-hidden />Ask me</button>
            {shown && <Box onClose={() => setShown(false)} />}
        </div>
    );
}

function Box({ onClose }: { onClose: () => void }) {
    const box = useRef<HTMLDialogElement>(null);
    const [view, setView] = useState<View>('home');
    const [given, setGiven] = useState<Given>({ answers: [], packages: [], times: [] });
    const [typed, setTyped] = useState('');
    const [open, setOpen] = useState('');
    const [kind, setKind] = useState<PlaceKind | ''>('');
    const [units, setUnits] = useState('1');
    const [when, setWhen] = useState('');
    useEffect(() => { box.current?.showModal(); fetch('/ask/site', { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : Promise.reject(new Error('no')))).then((g) => setGiven(g as Given), () => undefined); }, []);
    const known = [...given.answers, ...written.site];
    const found = typed.trim() ? findHelp(known, typed) : known.slice(0, 5);
    const nothing = typed.trim().length > 3 && found.length === 0 && !soundsIll(typed);
    const said = useRef('');
    const [helped, setHelped] = useState<{ words: string; answer: string | null | 'wait' } | null>(null);
    const now = helped?.words === typed ? helped.answer : undefined;
    const askHelper = async () => { const words = typed; setHelped({ words, answer: 'wait' }); try { const r = await post('/ask/help', { words }); setHelped({ words, answer: r.ok ? ((await r.json()) as { answer: string | null }).answer : null }); } catch { setHelped({ words, answer: null }); } };
    const mayAsk = given.helper === true && typed.trim().length > 7 && !soundsIll(typed);
    // What nobody can answer yet goes to HQ as a word list, once the person stops typing.
    useEffect(() => { if (!nothing || given.helper || said.current === typed) return; const wait = setTimeout(() => { said.current = typed; void post('/ask/miss', { side: 'site', words: typed }).catch(() => undefined); }, 1500); return () => clearTimeout(wait); }, [nothing, typed, given.helper]);
    const titles: Record<View, string> = { home: 'How can I help?', price: 'Your price', book: 'Talk to a person', done: 'Thank you' };
    return (
        <dialog ref={box} onClose={onClose} aria-label="Ask me" className="mx-auto mt-auto max-h-[90dvh] w-full max-w-lg rounded-t-3xl p-5 text-ink backdrop:bg-[#16203a80] lg:mr-6 lg:mb-6 lg:w-[28rem] lg:rounded-3xl">
            <div className="mb-4 flex items-center gap-2">{view !== 'home' && <button type="button" aria-label="Back" onClick={() => setView('home')} className="grid size-11 shrink-0 place-items-center rounded-full bg-k-tint"><ArrowLeft size={22} /></button>}<h2 className="flex-1 text-2xl">{titles[view]}</h2><button type="button" aria-label="Close" onClick={() => box.current?.close()} className="grid size-11 shrink-0 place-items-center rounded-full bg-k-tint"><X size={22} /></button></div>
            {view === 'home' && <div className="grid gap-3">
                <div className="relative"><label htmlFor="ask-typed" className="sr-only">Type your question</label><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="ask-typed" type="search" maxLength={120} autoComplete="off" placeholder="Type your question" className="!pl-11" value={typed} onChange={(e) => { setTyped(e.target.value); setOpen(''); }} /></div>
                <div aria-live="polite" className="grid gap-2 empty:hidden">{soundsIll(typed) && <EmergencyNumbers />}{now === 'wait' ? <p>One moment, I am reading our pages.</p> : now ? <div className="rounded-2xl bg-k-tint p-4"><p>{now}</p><p className="mt-2 text-mute">Written by a computer out of our website. A person can tell you more.</p></div> : nothing && (now === null || !mayAsk) && <p>I have no answer for this yet. A person has: leave your number, and we call you.</p>}</div>
                {mayAsk && now === undefined && <Button quiet={!nothing} icon={Sparkles} onClick={() => void askHelper()}>{nothing ? 'Ask the helper' : 'None of these? Ask the helper'}</Button>}
                {nothing && now ? <Button icon={CalendarCheck} onClick={() => setView('book')}>Book a talk</Button> : nothing ? <Button quiet={mayAsk && now === undefined} icon={Phone} onClick={() => setView('book')}>Let a person call me</Button> : <>
                    <ul className="grid gap-2">{found.slice(0, 6).map((h) => <li key={h.question} className="rounded-2xl border-[1.5px] border-line"><button type="button" aria-expanded={open === h.question} onClick={() => setOpen(open === h.question ? '' : h.question)} className="min-h-12 w-full px-4 py-2 text-left font-semibold">{h.question}</button>
                        {open === h.question && <div className="grid gap-2 px-4 pb-3.5"><p>{h.answer}</p>{h.web && h.web !== window.location.pathname && <a href={h.web} className="justify-self-start font-semibold underline underline-offset-4">Read more</a>}</div>}</li>)}</ul>
                    <div className="grid gap-2 sm:grid-cols-2"><Button icon={Calculator} quiet onClick={() => setView('price')}>What do I pay?</Button><Button icon={CalendarCheck} onClick={() => setView('book')}>Book a talk</Button></div></>}
            </div>}
            {view === 'price' && <Price {...{ kind, setKind, units, setUnits }} packages={given.packages} onBook={() => setView('book')} />}
            {view === 'book' && <Book times={given.times} setTimes={(times) => setGiven({ ...given, times })} start={{ kind, units, words: nothing ? typed : '' }} onDone={(at) => { setWhen(at); setView('done'); }} />}
            {view === 'done' && <div role="status" className="grid gap-3"><p className="text-lg">{when ? <>We call you on <b>{dayName(when.slice(0, 10))} at {when.slice(11)}</b>.</> : 'We call you as soon as we can, on a working day.'}</p><p>Do you want to look around before? Start with made-up patients. Nothing real can go wrong.</p><a href="/join" className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-lg font-bold text-white"><Rocket size={22} aria-hidden />Try it now</a></div>}
        </dialog>
    );
}

function Price({ kind, setKind, units, setUnits, packages, onBook }: { kind: PlaceKind | ''; setKind: (k: PlaceKind) => void; units: string; setUnits: (n: string) => void; packages: SitePackage[]; onBook: () => void }) {
    const k = placeKinds.find((x) => x.key === kind);
    const p = packages.find((x) => x.key === kind);
    const n = Math.max(1, Math.min(5000, Number(units) || 1));
    return (
        <div className="grid gap-4">
            <fieldset><legend className="mb-2 font-semibold">What are you?</legend><div className="grid gap-2">{placeKinds.map((x) => <button key={x.key} type="button" aria-pressed={kind === x.key} onClick={() => setKind(x.key)} className={`${pill(kind === x.key)} text-left`}>{x.title}</button>)}</div></fieldset>
            {k && k.ask !== '' && <Field label={k.ask} htmlFor="ask-units"><input id="ask-units" inputMode="numeric" maxLength={4} value={units} onChange={(e) => setUnits(e.target.value.replace(/\D/g, ''))} /></Field>}
            {k && <div aria-live="polite" className="rounded-2xl bg-k-tint p-4">{p ? <><p className="font-head text-3xl font-bold" data-testid="ask-total">{money(siteTotal(p, n))} a month</p><p className="mt-1">{p.title}: {n} times {money(p.cents)} per {p.per}. Other staff are free, and there is no fee on what you earn.</p></> : <p>The price for you depends on what you need. Let us talk for a few minutes.</p>}<a href={k.page} className="mt-2 inline-block font-semibold underline underline-offset-4">See what you get</a></div>}
            {k && <div className="grid gap-2 sm:grid-cols-2"><a href="/join" className="inline-flex min-h-12 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-line px-4 font-head text-lg font-bold"><Rocket size={20} aria-hidden />Try it</a><Button icon={CalendarCheck} onClick={onBook}>Book a talk</Button></div>}
        </div>
    );
}

function Book({ times, setTimes, start, onDone }: { times: FreeDay[]; setTimes: (t: FreeDay[]) => void; start: { kind: PlaceKind | ''; units: string; words: string }; onDone: (at: string) => void }) {
    const [d, setD] = useState({ name: '', phone: '', place: '', kind: start.kind as string, words: start.words });
    const [day, setDay] = useState('');
    const [time, setTime] = useState('');
    const [errors, setErrors] = useState<Record<string, string[] | undefined>>({});
    const [busy, setBusy] = useState(false);
    const [broken, setBroken] = useState(false);
    const at = times.find((t) => t.day === day);
    const box = (k: 'name' | 'phone' | 'place') => ({ id: `ask-${k}`, value: d[k], onChange: (e: { target: { value: string } }) => { setD({ ...d, [k]: e.target.value }); setErrors({ ...errors, [k]: undefined }); } });
    const send = async () => {
        setBusy(true);
        setBroken(false);
        try {
            const r = await post('/ask/call', { ...d, units: start.kind && start.kind !== 'shop' ? Number(start.units) || null : null, at: day && time ? `${day} ${time}` : null });
            if (r.ok) { onDone(((await r.json()) as { at: string | null }).at ?? ''); return; }
            if (r.status !== 422) throw new Error(String(r.status));
            const x = (await r.json()) as { errors: Record<string, string[]>; times?: FreeDay[] };
            setErrors(x.errors);
            if (x.times) { setTimes(x.times); setTime(''); }
        } catch { setBroken(true); } finally { setBusy(false); }
    };
    return (
        <form noValidate className="grid gap-3.5" onSubmit={(e) => { e.preventDefault(); void send(); }}>
            <fieldset><legend className="mb-2 font-semibold">When may we call? 30 minutes, and it costs nothing</legend>
                <div className="flex flex-wrap gap-2"><button type="button" aria-pressed={day === ''} onClick={() => { setDay(''); setTime(''); }} className={pill(day === '')}>As soon as you can</button>{times.slice(0, 5).map((t) => <button key={t.day} type="button" aria-pressed={day === t.day} onClick={() => { setDay(t.day); setTime(t.times[0]!); }} className={pill(day === t.day)}>{dayName(t.day)}</button>)}</div>
                {at && <div role="group" aria-label="Free times" className="mt-2.5 grid grid-cols-4 gap-2">{at.times.map((t) => <button key={t} type="button" aria-pressed={time === t} onClick={() => setTime(t)} className={`num ${pill(time === t)}`}>{t}</button>)}</div>}
                {errors.at && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.at[0]}</p>}</fieldset>
            <Field label="Your name" htmlFor="ask-name" error={errors.name?.[0]}><input {...box('name')} autoComplete="name" maxLength={120} /></Field>
            <Field label="Phone number" htmlFor="ask-phone" error={errors.phone?.[0]}><input {...box('phone')} type="tel" autoComplete="tel" maxLength={30} /></Field>
            <Field label="What are you?" htmlFor="ask-kind" error={errors.kind?.[0]}><select id="ask-kind" value={d.kind} onChange={(e) => { setD({ ...d, kind: e.target.value }); setErrors({ ...errors, kind: undefined }); }}><option value="">Choose</option>{placeKinds.map((k) => <option key={k.key} value={k.key}>{k.title}</option>)}<option value="other">Something else</option></select></Field>
            <Field label="Name of your place" unit="if you like" htmlFor="ask-place"><input {...box('place')} autoComplete="organization" maxLength={120} /></Field>
            <Field label="What do you want to know?" unit="if you like" htmlFor="ask-words"><textarea id="ask-words" rows={2} maxLength={400} value={d.words} onChange={(e) => setD({ ...d, words: e.target.value })} /></Field>
            {broken && <p role="alert" className="font-semibold text-bad">It did not go through. Your words are still here. Try again in a minute.</p>}
            <Button type="submit" icon={CalendarCheck} disabled={busy}>{time ? 'Book this time' : 'Call me'}</Button>
            <p className="text-mute">We use your number only to call you about this. Nothing about patients here, please. <a href="/privacy" className="underline">Privacy</a></p>
        </form>
    );
}
