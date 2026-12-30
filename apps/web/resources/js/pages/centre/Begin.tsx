import { beginSteps, firstSteps, freeSay, minutesSay, nextStep, type BeginKey, type BeginPage, type FirstKey } from '@bwm/domain/own-start';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, CalendarDays, Check, Clock, GraduationCap, HeartPulse, Hourglass, PenLine, PhoneCall, ReceiptText, ShieldCheck, Wallet, type LucideIcon } from 'lucide-react';
import { useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Flower } from '@/kit/Flower';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

const icons: Record<BeginKey | FirstKey, LucideIcon> = { prices: Wallet, address: ReceiptText, hours: Clock, practice: GraduationCap, numbers: BadgeCheck, register: HeartPulse, book: CalendarDays, note: PenLine, bill: ReceiptText };

function Numbers({ p }: { p: BeginPage }) {
    const r = p.request!;
    const form = useForm({ council: r.council, practice: r.practice, mine: false as boolean });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/begin/numbers', { preserveScroll: 'errors' }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Your number at the council" htmlFor="b-council" error={e.council}><input id="b-council" maxLength={30} autoComplete="off" value={form.data.council} onChange={(x) => { form.setData('council', x.target.value); form.clearErrors('council'); }} /></Field>
                <Field label="Practice number" htmlFor="b-practice" error={e.practice}><input id="b-practice" maxLength={12} inputMode="numeric" autoComplete="off" value={form.data.practice} onChange={(x) => { form.setData('practice', x.target.value); form.clearErrors('practice'); }} /></Field>
            </div>
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.mine} onChange={(x) => { form.setData('mine', x.target.checked); form.clearErrors('mine'); }} className="!size-6 !min-h-0 shrink-0" />These are my own numbers</label>{wrong(e.mine)}</div>
            <Button type="submit" icon={ShieldCheck} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>{r.stage === 'refused' ? 'Send them again' : r.sent ? 'Change the numbers' : 'Send my numbers'}</Button>
        </form>
    );
}

function Trying({ p }: { p: BeginPage }) {
    const numbers = useRef<HTMLDivElement>(null);
    const [changing, setChanging] = useState(false);
    const next = nextStep(p);
    const r = p.request!;
    const no = r.stage === 'refused';
    const go = (key: BeginKey) => { const path = beginSteps[key].path; if (path === 'practice') router.post('/practice/enter'); else if (path === 'numbers') { numbers.current?.scrollIntoView({ block: 'center' }); numbers.current?.querySelector('input')?.focus({ preventScroll: true }); } else router.visit(path); };
    const title = no ? 'We could not say yes yet' : next === null ? 'You are ready. Now we check' : r.sent && next !== 'numbers' ? 'We check your numbers. Go on here' : beginSteps[next].title;
    return (
        <>
            <section className="hero grid items-center gap-5 rounded-3xl p-5 lg:grid-cols-[1fr_16rem] lg:p-7">
                <div><h2 className="text-3xl break-words">{title}</h2><p className="mt-1 max-w-[60ch] text-lg break-words">{no ? r.reason : next === null ? 'A person of our team looks up your numbers and calls you. Practise until then.' : beginSteps[next].why}</p>
                    {!no && <Button icon={icons[next ?? 'practice']} className="mt-4 min-h-14 max-sm:w-full" onClick={() => go(next ?? 'practice')}>{beginSteps[next ?? 'practice'].button}</Button>}</div>
                <Flower className="mx-auto w-48 lg:w-full" petals={p.steps.map((s) => ({ icon: icons[s.key], label: beginSteps[s.key].title, area: beginSteps[s.key].area, done: s.done }))} now={p.steps.findIndex((s) => s.key === next)} value={`${p.done} of ${p.of}`} caption="steps are done" />
            </section>
            <Tiles tiles={[{ area: 'money', icon: Check, value: `${p.done} of ${p.of}`, label: 'Steps done' }, { area: 'day', icon: GraduationCap, value: `${p.exercises.done} of ${p.exercises.of}`, label: 'Exercises', note: 'with made-up patients' }, { area: 'centres', icon: ShieldCheck, value: no ? 'Not yet' : r.sent ? 'We look' : 'Not sent', label: 'Your numbers' }, { area: 'store', icon: Wallet, value: `${p.freeDays} days`, label: 'Free, after we open it', note: `then ${money(p.price.total)} a month` }]} />
            <Card title="Your steps" note="In any order. We see what is done, you never tick a box" className="mt-4"><ol className="grid gap-3 lg:grid-cols-2">{p.steps.map((s, i) => { const a = beginSteps[s.key]; return (
                <li key={s.key} data-area={a.area} aria-current={s.key === next ? 'step' : undefined} className={`flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] p-3.5 ${s.key === next ? 'border-k bg-k-tint' : 'border-line'}`}><IconBox icon={s.done ? Check : icons[s.key]} area={a.area} /><div className="min-w-40 flex-1"><b className="font-head text-lg break-words">{i + 1}. {a.title}</b><p className="text-mute">{a.why}</p></div>{s.done ? <Pill area="money">Done</Pill> : <Button quiet={s.key !== next} className={small} aria-label={`${a.button}: ${a.title}`} onClick={() => go(s.key)}>{a.button}</Button>}</li>); })}</ol></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div ref={numbers}><Card area="money" title={r.sent && !no ? 'We check your numbers' : 'Your two numbers'} note="We look them up in the public registers. A person does it, no machine">
                    {r.sent && !no && !changing ? <><p className="break-words">Council: <b>{r.council}</b><br />Practice: <b>{r.practice}</b></p><p className="mt-2 flex items-start gap-3 rounded-2xl bg-k-tint p-3.5"><PhoneCall aria-hidden className="mt-0.5 shrink-0" />We also call you, on a number that we find ourselves. So nobody can open a practice in your name.</p><Button quiet className={`${small} mt-3`} onClick={() => setChanging(true)}>Something is wrong with them</Button></> : <Numbers p={p} />}
                </Card></div>
                <Card area="control" title="What is closed until then" note="For your patients, and for you"><ul className="grid list-disc gap-1.5 pl-5"><li>Real patients. Never type one here before we open it.</li><li>Messages, prescriptions, claims and online visits.</li><li>Colleagues. You invite them when it is open.</li></ul>
                    <p className="mt-3">What you set up now stays. The practice with made-up patients stays apart.</p>{p.keptUntil && <p className="mt-3 text-mute">Without your numbers we throw all this away after {day(p.keptUntil)}.</p>}</Card>
            </div>
        </>
    );
}

function Free({ p }: { p: BeginPage }) {
    const f = p.free!;
    const [no, setNo] = useState(false);
    const form = useForm({ price: p.price.total, read: false as boolean });
    const e = form.errors as Record<string, string | undefined>;
    const asks = f.mayAnswer && !f.begun && f.answer !== 'yes';
    return (
        <Card area="store" title={f.answer === 'yes' ? 'You stay with us' : f.answer === 'no' ? 'You pay nothing' : 'What comes after the free days?'} note={f.answer === 'yes' ? `${f.by} said yes` : f.answer === 'no' ? 'We call you about your files. You can still change your mind' : 'Without your yes there is no invoice'}>
            {f.answer === 'yes' ? <p>{money(f.agreed ?? 0)} a month, as it stood there. The first invoice is for the month from {day(f.paysFrom)}.</p> : <>
                <ul className="grid gap-1.5">{p.price.lines.map((l) => <li key={l.title} className="flex justify-between gap-3 border-b border-line pb-1.5"><span className="min-w-0 break-words">{l.title}{l.units > 1 && `, ${l.units} times`}</span><b className="num">{money(l.amount)}</b></li>)}</ul>
                <p className="mt-2 flex justify-between gap-3 text-lg"><b>Each month from {day(f.paysFrom)}</b><b className="num">{money(p.price.total)}</b></p>
                {asks && !no && <form noValidate className="mt-3 grid gap-3" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, price: p.price.total })); form.post('/centre/begin/yes', { preserveScroll: true }); }}>
                    <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.read} onChange={(x) => { form.setData('read', x.target.checked); form.clearErrors('read'); }} className="!size-6 !min-h-0 shrink-0" />I have read the price</label>{wrong(e.read ?? e.price)}</div>
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} disabled={form.processing}>Yes, we stay</Button>{f.answer === null && <Button quiet onClick={() => setNo(true)}>No, thank you</Button>}</div></form>}</>}
            {f.answer === 'yes' && f.mayAnswer && !f.begun && !no && <Button quiet className={`${small} mt-3`} onClick={() => setNo(true)}>We do not want it any more</Button>}
            {no && f.answer !== 'no' && <WordsForm path="/centre/begin/no" name="words" label="What was missing? You need not say it" button="We stop" onDone={() => setNo(false)} />}
            <p className="mt-3 text-mute">Files of patients are never closed because of money.</p>
        </Card>
    );
}

function Opened({ p }: { p: BeginPage }) {
    const f = p.free!;
    const at = p.firstDay.find((s) => !s.done);
    const n = p.firstDay.filter((s) => s.done).length;
    return (
        <>
            <section className="hero grid items-center gap-5 rounded-3xl p-5 lg:grid-cols-[1fr_16rem] lg:p-7">
                <div><h2 className="text-3xl">{at ? firstSteps[at.key].title : 'Your first patient is through'}</h2><p className="mt-1 text-lg">{at ? 'Your first day with real patients. One step after the other.' : 'From now on My day shows what is next.'}</p><Button icon={at ? icons[at.key] : HeartPulse} className="mt-4 min-h-14 max-sm:w-full" onClick={() => router.visit(at ? firstSteps[at.key].path : '/centre')}>{at ? firstSteps[at.key].button : 'Open My day'}</Button></div>
                <Flower className="mx-auto w-48 lg:w-full" petals={p.firstDay.map((s) => ({ icon: icons[s.key], label: firstSteps[s.key].title, area: firstSteps[s.key].area, done: s.done }))} now={p.firstDay.findIndex((s) => s === at)} value={`${n} of ${p.firstDay.length}`} caption="done" />
            </section>
            <Tiles tiles={[{ area: 'money', icon: Hourglass, value: f.answer === 'yes' ? 'You stay' : freeSay(f.left).split(' ').slice(0, 1).join('') === 'Today' ? 'Today' : `${f.left} days`, label: f.answer === 'yes' ? 'After the free days' : 'Free days left', note: `free until ${day(f.until)}` }, { area: 'centres', icon: Check, value: `${n} of ${p.firstDay.length}`, label: 'First patient' }, { area: 'day', icon: Clock, value: minutesSay(p.firstDay.find((s) => s.key === 'bill')?.minutes ?? null), label: 'From open to first bill' }, { area: 'store', icon: Wallet, value: money(p.price.total), label: 'A month, later', note: `from ${day(f.paysFrom)}, only with your yes` }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Your first patient" note="From the door to the bill"><ol className="grid gap-3">{p.firstDay.map((s, i) => <li key={s.key} data-area={firstSteps[s.key].area} className={`flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] p-3.5 ${s === at ? 'border-k bg-k-tint' : 'border-line'}`}><IconBox icon={s.done ? Check : icons[s.key]} area={firstSteps[s.key].area} /><b className="min-w-40 flex-1 font-head text-lg break-words">{i + 1}. {firstSteps[s.key].title}</b>{s.done ? <Pill area="money">Done after {minutesSay(s.minutes)}</Pill> : <Button quiet={s !== at} className={small} aria-label={`${firstSteps[s.key].button}: ${firstSteps[s.key].title}`} onClick={() => router.visit(firstSteps[s.key].path)}>{firstSteps[s.key].button}</Button>}</li>)}</ol>
                    <Button quiet className="mt-3" onClick={() => router.visit('/centre/start')}>All steps of the setup guide</Button></Card>
                <Free p={p} />
            </div>
        </>
    );
}

export default function Begin({ page: p, ...frame }: CentreFrame & { page: BeginPage }) {
    return <CentreShell at="begin" title={p.trying ? 'Begin alone' : 'Your first days'} frame={frame}>{p.trying ? <Trying p={p} /> : <Opened p={p} />}</CentreShell>;
}
