import { films, type FilmKey } from '@bwm/domain/films';
import { findHelp } from '@bwm/domain/help';
import { articles, minutesOf, myCourses, nextStep, parts, type Article, type MyCourse, type MyStep, type TeachPage } from '@bwm/domain/teach';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Check, CirclePlay, Clock, GraduationCap, HeartHandshake, Play, RefreshCw, Search, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { FilmPlayer } from '@/kit/film';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const at = '/centre/help/learn';

/** One step: read, or watch, then one question. A wrong answer is never kept. */
function Step({ s, onDone, onBack }: { s: MyStep; onDone: () => void; onBack: () => void }) {
    const form = useForm<{ step: string; answer: number | null }>({ step: s.id, answer: null });
    const [watch, setWatch] = useState(false);
    const [right, setRight] = useState(false);
    const head = useRef<HTMLHeadingElement>(null);
    const film = films.find((f) => f.key === (s.film as FilmKey | null));
    useEffect(() => { head.current?.focus(); }, [right]);
    if (right) return (
        <section className="hero rounded-3xl p-5 lg:p-7" data-testid="step">
            <h2 ref={head} tabIndex={-1} className="text-3xl outline-none">Yes, that is it</h2><p className="mt-1 max-w-[60ch] text-lg">{s.why}</p>
            <div className="mt-4 flex flex-wrap gap-2.5"><Button className="min-h-14 max-sm:w-full" onClick={onDone}>Go on</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={() => router.visit(s.where)}>Open the page</Button></div>
        </section>
    );
    return (
        <section className="rounded-3xl border-[1.5px] border-line bg-white p-5 lg:p-7" data-testid="step">
            <Button quiet icon={ArrowLeft} className={small} onClick={onBack}>All steps</Button>
            <p className="mt-3 text-mute">{s.course}, {minutesOf(s.minutes)}</p>
            <h2 ref={head} tabIndex={-1} className="text-3xl break-words outline-none">{s.title}</h2>
            {s.state?.old && <p className="mt-2 rounded-xl bg-[#fff1cf] p-2.5"><b>This changed</b> since you did it on {day(s.state.day)}.</p>}
            <div className="mt-3 grid max-w-[62ch] gap-2 text-lg">{s.words.map((w) => <p key={w}>{w}</p>)}</div>
            {film && (watch ? <div className="mt-4"><FilmPlayer film={film} /></div> : <Button quiet icon={CirclePlay} className="mt-4" onClick={() => setWatch(true)}>Watch it</Button>)}
            <form noValidate className="mt-5 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/step`, { preserveScroll: true, preserveState: true, onSuccess: (p) => { if (taken(p)) setRight(true); } }); }}>
                <fieldset><legend className="mb-2.5 font-head text-lg font-bold">{s.question}</legend>
                    <div className="grid gap-2.5">{s.answers.map((a, i) => { const on = form.data.answer === i; return (
                        <label key={a} className={`flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl border-2 bg-white p-3 ${on ? 'border-k' : 'border-line'}`}><input type="radio" name="answer" className="!size-6 shrink-0 accent-k" checked={on} onChange={() => { form.setData('answer', i); form.clearErrors(); }} /><span className="min-w-0 break-words">{a}</span></label>
                    ); })}</div>
                </fieldset>
                {form.errors.answer && <p role="alert" className="font-semibold text-bad">{form.errors.answer}</p>}
                <Button type="submit" icon={Check} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Check my answer</Button>
            </form>
        </section>
    );
}

function CourseCard({ c, onOpen }: { c: MyCourse; onOpen: (id: string) => void }) {
    return (
        <Card area={c.area} title={c.title} note={`${c.done} of ${c.mine.length} done`}>
            <div className="mb-3 flex gap-1.5" aria-hidden>{c.mine.map((s) => <span key={s.id} className={`h-2.5 flex-1 rounded-full ${s.open ? 'bg-line' : 'bg-k'}`} />)}</div>
            <ul className="grid gap-2">{c.mine.map((s) => (
                <li key={s.id}><button type="button" onClick={() => onOpen(s.id)} className="flex min-h-14 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light">
                    <span aria-hidden className={`grid size-9 shrink-0 place-items-center rounded-full ${s.open ? 'bg-k-tint text-k-deep' : 'bg-k text-white'}`}>{s.state?.old ? <RefreshCw size={18} /> : s.open ? <Play size={18} /> : <Check size={20} />}</span>
                    <span className="min-w-0 flex-1"><b className="block break-words">{s.title}</b><span className="text-mute">{s.state?.old ? 'Changed, look again' : s.open ? minutesOf(s.minutes) : `Done on ${day(s.state!.day)}`}</span></span>
                </button></li>
            ))}</ul>
        </Card>
    );
}

function Answer({ a, open, onOpen }: { a: Article; open: boolean; onOpen: () => void }) {
    const [said, setSaid] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    const say = (helped: boolean) => router.post(`${at}/vote`, { article: a.key, helped }, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: (p) => { if (taken(p)) setSaid(helped); } });
    return (
        <li className="rounded-2xl border-[1.5px] border-line" data-testid="answer">
            <button type="button" aria-expanded={open} onClick={onOpen} className="min-h-14 w-full px-4 py-2.5 text-left font-semibold break-words">{a.title}</button>
            {open && <div className="grid gap-3 px-4 pb-4">
                <ol className="grid list-decimal gap-1.5 pl-6">{a.steps.map((s) => <li key={s}>{parts(s).map((p, i) => (p.button ? <b key={i} className="rounded-lg bg-k-tint px-1.5 py-0.5 text-k-deep">{p.text}</b> : p.text))}</li>)}</ol>
                <div className="flex flex-wrap items-center gap-2.5"><Button quiet className={small} onClick={() => router.visit(a.where)}>Take me there</Button>
                    {said === null ? <span className="flex flex-wrap items-center gap-2"><span>Did this help?</span><Button quiet icon={ThumbsUp} className={small} disabled={busy} aria-label={`Yes, this helped: ${a.title}`} onClick={() => say(true)}>Yes</Button><Button quiet icon={ThumbsDown} className={small} disabled={busy} aria-label={`No, this did not help: ${a.title}`} onClick={() => say(false)}>No</Button></span> : <span className="text-mute">{said ? 'Good.' : 'Then ask a person, in Help.'}</span>}</div>
            </div>}
        </li>
    );
}

function Answers({ keys, first }: { keys: string[]; first: string }) {
    const [typed, setTyped] = useState('');
    const [open, setOpen] = useState(first);
    const [all, setAll] = useState(false);
    const [told, setTold] = useState('');
    const [wrong, setWrong] = useState('');
    const mine = articles.filter((a) => keys.includes(a.key));
    const found = findHelp(mine.map((a) => ({ question: a.title, answer: a.steps.join(' ').replaceAll('**', ''), words: a.words })), typed).map((h) => mine.find((a) => a.title === h.question)!);
    return (
        <Card title="Short answers" note="Three lines each, in the words of the buttons">
            <div className="relative mb-3"><label htmlFor="find-answer" className="sr-only">What do you look for?</label><Search size={20} aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="find-answer" type="search" maxLength={60} autoComplete="off" placeholder="For example: holiday" className="!pl-11" value={typed} onChange={(e) => { setTyped(e.target.value); setTold(''); setWrong(''); }} /></div>
            <ul className="grid gap-2">{(all || typed.trim() !== '' ? found : found.filter((a, i) => i < 5 || a.key === first)).map((a) => <Answer key={a.key} a={a} open={open === a.key} onOpen={() => setOpen(open === a.key ? '' : a.key)} />)}</ul>
            {!all && typed.trim() === '' && found.length > 5 && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show all {found.length}</Button>}
            {typed.trim() !== '' && <div className="mt-3 grid gap-2 rounded-2xl bg-k-tint p-3.5">
                {told === typed ? <p>Thank you. HQ sees it when several centres look for the same.</p> : <>
                    <p>{found.length ? 'Not what you looked for?' : 'We have no answer for this yet.'} Tell HQ which words are missing. Never write the name of a patient.</p>
                    {wrong && <p role="alert" className="font-semibold text-bad">{wrong}</p>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => router.post(`${at}/missed`, { words: typed }, { preserveScroll: true, preserveState: true, onSuccess: (p) => { if (taken(p)) setTold(typed); }, onError: (e) => setWrong(Object.values(e)[0] ?? '') })}>Tell HQ</Button><Button quiet className={small} onClick={() => router.visit('/centre/help')}>Ask a person</Button></div></>}
            </div>}
        </Card>
    );
}

function ChampionCard({ p }: { p: TeachPage }) {
    const [ask, setAsk] = useState(false);
    const form = useForm({ person: '' });
    const post = (path: string, data: Record<string, boolean> = {}) => router.post(`${at}/champion/${path}`, data, { preserveScroll: true });
    const c = p.champion;
    const leads = c?.me === true;
    if (!c && !p.asked && !p.manages) return null;
    return (
        <Card area="support" title="Champion" note="One person who helps the others with the program">
            {p.asked?.me && <div className="mb-3 rounded-2xl border-2 border-k p-4" data-testid="asked"><b className="font-head text-xl">Do you want to be the champion?</b><p className="mt-1">Colleagues can ask you how something works. You read first what is new, and you can ask HQ. It is not paid, and you can stop at any time. If you say yes, HQ sees your name and your centre. If you say no, HQ does not learn of it.</p>
                <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={HeartHandshake} className="max-sm:w-full" onClick={() => post('answer', { yes: true })}>Yes, I do it</Button><Button quiet className="max-sm:w-full" onClick={() => post('answer', { yes: false })}>No</Button></div></div>}
            {c ? <p className="text-lg"><b className="break-words">{leads ? 'You are the champion' : c.name}</b>{c.since && <span className="text-mute">, since {day(c.since)}</span>}. {leads ? 'Colleagues see your name here.' : 'Ask here first when something is not clear.'}</p> : p.manages && !p.asked && <p>Nobody yet. Choose somebody who likes to explain. That person decides.</p>}
            {p.asked && !p.asked.me && <p className="mt-2 rounded-xl bg-k-tint p-2.5"><b>{p.asked.name}</b> is asked, and has not answered yet.</p>}
            {leads && <div className="mt-3 grid gap-2.5">{p.news.length ? p.news.map((n) => <div key={n.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{n.title}</b><p className="break-words">{n.words}</p><p className="text-mute">{day(n.day)}</p></div>) : <p className="text-mute">Nothing new from HQ.</p>}</div>}
            {ask ? <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/champion`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) { setAsk(false); form.reset(); } } }); }}>
                <Field label={leads ? 'Who goes on after you?' : 'Who could it be?'} htmlFor="champion" error={form.errors.person}><select id="champion" value={form.data.person} onChange={(e) => { form.setData('person', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{p.colleagues.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(false)}>Back</Button><Button type="submit" disabled={form.processing}>Ask this person</Button></div>
            </form> : <div className="mt-3 flex flex-wrap gap-2.5">
                {leads && <Button quiet className={small} onClick={() => router.visit('/centre/help')}>Ask HQ</Button>}
                {p.colleagues.length > 0 && !p.asked?.me && <Button quiet className={small} onClick={() => setAsk(true)}>{leads ? 'Hand it over' : c ? 'Ask somebody else' : 'Ask somebody'}</Button>}
                {c && (leads || p.manages) && <Button quiet className={small} onClick={() => post('stop')}>{leads ? 'I stop' : 'End it'}</Button>}
            </div>}
        </Card>
    );
}

function Team({ p }: { p: TeachPage }) {
    const [only, setOnly] = useState(true);
    const used = myTitles.filter((c) => p.team.some((t) => c.key in t.courses));
    const open = p.team.filter((t) => Object.values(t.courses).includes(false));
    const rows = only && open.length > 0 ? open : p.team;
    return (
        <Card title="Your team" note="Done or not. Not when, and no wrong answers">
            <div className="mb-3 flex flex-wrap gap-2"><button type="button" aria-pressed={only} className={chip(only)} onClick={() => setOnly(true)}>Not finished ({open.length})</button><button type="button" aria-pressed={!only} className={chip(!only)} onClick={() => setOnly(false)}>Everybody ({p.team.length})</button></div>
            {open.length === 0 && only && <p className="mb-3">Everybody has done all of it.</p>}
            <ul className="grid gap-2.5">{rows.map((t, i) => <li key={`${t.name}${i}`} className="rounded-2xl border-[1.5px] border-line p-3.5" data-testid="person"><b className="block font-head text-lg break-words">{t.name}</b><span className="mt-1.5 flex flex-wrap gap-2">{used.filter((c) => c.key in t.courses).map((c) => <Pill key={c.key} area={t.courses[c.key] ? 'money' : 'day'} icon={t.courses[c.key] ? Check : Clock}>{c.title}: {t.courses[c.key] ? 'done' : 'open'}</Pill>)}</span></li>)}</ul>
        </Card>
    );
}
const myTitles = [{ key: 'order', title: 'Order and read' }, { key: 'take', title: 'Samples' }, { key: 'bench', title: 'Laboratory' }, { key: 'show', title: 'Tell patients' }];

/** Orders and results in small steps, answers in three lines, and who helps here. */
export default function Learn({ page: p, open, ...frame }: CentreFrame & { page: TeachPage; open: string }) {
    const mine = myCourses(p);
    const all = mine.flatMap((c) => c.mine);
    const next = nextStep(mine);
    const [at, setAt] = useState<string | null>(all.some((s) => s.id === open) ? open : null);
    // The step stays the same while its answer is on its way, also when the list behind it changes.
    const step = all.find((s) => s.id === at);
    const go = (id: string | null) => { setAt(id); window.scrollTo({ top: 0 }); };
    const left = all.filter((s) => s.open);
    const done = p.team.filter((t) => !Object.values(t.courses).includes(false)).length;
    return (
        <CentreShell at="help" title="Short lessons" frame={frame}>
            {p.practising && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>This is the practice centre.</b> Steps count only in your own centre.</p>}
            {step ? <Step key={step.id} s={step} onBack={() => go(null)} onDone={() => go(next?.id ?? null)} /> : <>
                <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                    <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{next ? next.title : all.length ? 'You have done everything' : 'No lesson for your work yet'}</h2><p className="mt-1 text-lg">{next ? `${next.course}. ${minutesOf(next.minutes)}, and one question.` : 'When something changes, only that step comes back.'}</p></div>
                    {next && <Button icon={GraduationCap} className="min-h-14 max-sm:w-full" onClick={() => go(next.id)}>{all.length === left.length ? 'Begin' : 'Go on'}</Button>}
                </section>
                <Tiles tiles={[
                    { area: 'money', icon: Check, value: `${all.length - left.length} of ${all.length}`, label: 'Your steps', note: 'Done' }, { area: 'day', icon: Clock, value: String(left.reduce((n, s) => n + s.minutes, 0)), label: 'Minutes left', note: 'In small steps' },
                    { area: 'centres', icon: BookOpen, value: String(p.articles.length), label: 'Short answers', note: 'With a search' }, p.manages ? { area: 'support', icon: GraduationCap, value: `${done} of ${p.team.length}`, label: 'Your team', note: 'Finished' } : { area: 'support', icon: HeartHandshake, value: p.champion ? 'Yes' : 'None yet', label: 'Champion', note: p.champion?.name },
                ]} />
                {p.asked?.me && <div className="mt-4"><ChampionCard p={p} /></div>}
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    {mine.map((c) => <CourseCard key={c.key} c={c} onOpen={go} />)}
                    {p.articles.length > 0 && <Answers keys={p.articles} first={open} />}
                    {!p.asked?.me && <ChampionCard p={p} />}
                    {p.manages && p.team.length > 0 && <Team p={p} />}
                </div>
                <p className="mt-4 text-mute">These lessons are about the program. They are no medical training, and no certificate.</p>
            </>}
        </CentreShell>
    );
}
