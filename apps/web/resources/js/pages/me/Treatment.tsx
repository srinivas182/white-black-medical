import { newKey } from '@bwm/domain/bill';
import { patientSays } from '@bwm/domain/lab';
import { rangeWords } from '@bwm/domain/lab-results';
import { exerciseWords, isFor, orderWords, planArea, planWords, tickOf, type Exercise, type ExerciseState, type MyDentalPlan, type MyTherapy, type MyTreatment } from '@bwm/domain/specialists';
import { router } from '@inertiajs/react';
import { Check, Dumbbell, Glasses, HeartCrack, Phone, Smile } from 'lucide-react';
import { useState } from 'react';
import { GlassesArticle } from '@/kit/eyes';
import { day, money } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { PainRow, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function PlanCard({ p }: { p: MyDentalPlan }) {
    const [sure, setSure] = useState<boolean | null>(null);
    const answer = () => router.post(`/me/treatment/${p.link}/plans/${p.id}`, { yes: sure!, total: p.total }, { onFinish: () => setSure(null) });
    return (
        <Card area="centres" title={`${p.title}, ${p.who}`} note={p.centre} action={<Pill area={planArea[p.state]}>{p.state === 'offered' ? 'Your answer?' : p.state === 'yes' ? 'You said yes' : p.state === 'no' ? 'You said no' : planWords[p.state]}</Pill>}>
            <ul className="grid gap-2">{p.items.map((i) => <li key={i.id} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>Visit {i.step}: {i.what}</b>{i.words && <span className="block">{i.words}</span>}{i.done && <span className="block text-mute">Done on {day(i.done)}</span>}</span><span className="tabular-nums">{money(i.price)}</span></li>)}</ul>
            <p className="mt-2 flex justify-between gap-3 border-t-2 border-ink pt-2 text-lg"><b>Together</b><b className="num">{money(p.total)}</b></p>
            {p.state === 'offered' && p.until && <p className="text-mute">This price holds until {day(p.until)}.</p>}
            <dl className="mt-3 grid gap-2"><div><dt className="font-semibold">What else is possible</dt><dd className="break-words whitespace-pre-line">{p.other}</dd></div><div><dt className="font-semibold">What can go wrong</dt><dd className="break-words whitespace-pre-line">{p.risks}</dd></div></dl>
            {p.phone && <p className="mt-3">A question? Call first: <a href={`tel:${p.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{p.phone}</a></p>}
            {p.mayAnswer && (sure === null ? <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} onClick={() => setSure(true)}>Yes, I want this</Button><Button quiet onClick={() => setSure(false)}>No, thank you</Button></div> : <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>{sure ? <>You say yes to all of it, and to the price of <b>{money(p.total)}</b>. You can still stop at any time.</> : 'You say no. Nothing is done. You can always ask for another plan.'}</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(null)}>Back</Button><Button icon={Check} onClick={answer}>{sure ? 'Yes, I am sure' : 'Send my no'}</Button></div></div>)}
        </Card>
    );
}

function ExerciseLine({ t, e, today }: { t: MyTherapy; e: Exercise; today: string }) {
    const [open, setOpen] = useState(false);
    const [pain, setPain] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const was = tickOf(t, e.id, today);
    const say = (state: ExerciseState) => router.post(`/me/treatment/${t.link}/therapy/${t.id}`, { exercise: e.id, day: today, state, pain, note, key: newKey() }, { preserveScroll: true, onSuccess: () => setOpen(false) });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <b className="font-head text-lg break-words">{e.title}</b><p className="break-words whitespace-pre-line">{e.how}</p><p className="font-semibold">{e.amount}</p>
            {was && <p className="mt-1 text-mute">{exerciseWords[was.state]}{was.pain !== null && `, pain ${was.pain}`}{was.note && `. ${was.note}`}</p>}
            {!t.stopped && (open ? <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><PainRow label="How much did it hurt?" value={pain} onPick={setPain} /><Field label="A note" unit="if you want" htmlFor={`note-${e.id}`}><input id={`note-${e.id}`} maxLength={300} autoComplete="off" value={note} onChange={(x) => setNote(x.target.value)} /></Field><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} onClick={() => say('done')}>I did it</Button><Button quiet onClick={() => say('part')}>A part of it</Button><Button quiet onClick={() => say('not')}>Not today</Button></div></div> : <Button quiet={!!was} icon={was ? undefined : Check} className={`mt-2 ${small}`} aria-label={`${was ? 'Change' : 'Write down'}: ${e.title}`} onClick={() => setOpen(true)}>{was ? 'Change' : 'Write down'}</Button>)}
        </li>
    );
}

export default function Treatment({ mine: m }: { mine: MyTreatment }) {
    const asks = m.plans.filter((p) => p.mayAnswer).length;
    const todo = m.therapy.filter((t) => !t.stopped).flatMap((t) => t.exercises.filter((e) => isFor(e, m.today) && !tickOf(t, e.id, m.today))).length;
    const hurts = m.therapy.some((t) => t.stopped);
    const tests = m.tests ?? [];
    const results = m.results ?? [];
    const nothing = !results.length && !tests.length && !m.plans.length && !m.glasses.length && !m.therapy.length;
    return (
        <MyShell at="passport" title="My treatment" under="Plans, tests, glasses and exercises">
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{hurts ? 'Rest now, and call' : asks ? `${asks} ${asks === 1 ? 'plan waits' : 'plans wait'} for your answer` : todo ? `${todo} ${todo === 1 ? 'exercise' : 'exercises'} for today` : nothing ? 'Nothing here yet' : 'All done for today'}</h2><p className="mt-1 text-lg">{hurts ? 'Your exercises are closed until your therapist has looked.' : asks ? 'Take your time. Read it, ask, then answer.' : nothing ? 'When your centre makes a plan, glasses or exercises for you, they stand here.' : 'Go at your own speed.'}</p></section>
            {!nothing && <Tiles tiles={[{ area: 'centres', icon: Smile, value: String(m.plans.length), label: 'Plans with a price' }, { area: 'day', icon: Check, value: String(asks), label: 'Wait for you' }, { area: 'setup', icon: Glasses, value: String(m.glasses.length), label: 'Glasses' }, { area: 'money', icon: Dumbbell, value: String(todo), label: 'Exercises left today' }]} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {m.plans.map((p) => <PlanCard key={p.id} p={p} />)}
                {m.therapy.map((t) => <Card key={t.id} area="money" title={`${t.title}, ${t.who}`} note={`${t.centre}. ${t.done} of ${t.planned} sessions`}>
                    <p className="mb-3 text-lg break-words">Goal: <b>{t.goal}</b></p>
                    {t.stopped ? <div role="alert" className="mb-3 rounded-2xl bg-[#fde7ea] p-4"><p className="flex items-center gap-2 font-head text-xl font-bold"><HeartCrack size={24} aria-hidden />Stop the exercises now</p><p>It hurt more than your therapist wants. Call the centre before you go on. If it is very bad, or you feel ill, call for help at once.</p><div className="mt-2 flex flex-wrap gap-x-5">{t.phone && <a href={`tel:${t.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4"><Phone size={18} aria-hidden />{t.centre} {t.phone}</a>}{m.emergency.map((e) => <a key={e.number} href={`tel:${e.number}`} className="inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4">{e.title} {e.number}</a>)}</div></div> : <p className="mb-3">Stop and call when the pain is {t.stopAt} or more.</p>}
                    <ol className="grid gap-2.5">{t.exercises.filter((e) => isFor(e, m.today)).map((e) => <ExerciseLine key={e.id} t={t} e={e} today={m.today} />)}</ol>{t.exercises.every((e) => !isFor(e, m.today)) && <p>Nothing for today. Rest is a part of it.</p>}
                </Card>)}
                {results.map((r) => <Card key={r.id} area="money" title={`${r.test}, ${r.who}`} note={`${r.centre}, ${day(r.day)}`}>{r.again ? <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>This result is looked at again.</b> Your centre calls you if something changes.</p> : <><p className="rounded-2xl bg-k-tint p-3.5 text-lg break-words">{r.advice}<span className="block text-base text-mute">{r.by}</span></p><dl className="mt-3 grid gap-2">{r.values.map((v) => <div key={v.name} className="border-b border-line pb-2 last:border-0"><dt className="text-mute">{v.name}</dt><dd className="font-semibold break-words">{v.value} {v.unit}{rangeWords(v) && <span className="block font-normal text-mute">Usual here: {rangeWords(v)}</span>}</dd></div>)}</dl></>}</Card>)}
                {tests.map((t) => <Card key={t.id} area="setup" title={`Tests of ${t.who}`} note={`${t.centre}, ${day(t.ordered)}`}>{t.prepare.length > 0 && t.tests.some((x) => x.state === 'wait' || x.state === 'label') && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>Before the sample:</b> {t.prepare.join('. ')}</p>}<ul className="grid gap-2">{t.tests.map((x, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0"><b>{x.names.join(', ')}</b><span className="block">{patientSays[x.state]}</span></li>)}</ul><p className="mt-3 text-mute">A result shows here after your doctor has looked at it.</p></Card>)}
                {m.glasses.map((g) => <div key={g.id} data-area="setup" className="grid gap-2">{g.order && <Card area="setup" title={`Glasses of ${g.who}`}><p className="text-lg">{g.order.state === 'ready' ? 'They are ready. Come and collect them.' : g.order.state === 'collected' ? 'You have them.' : g.order.state === 'here' ? 'They are here. We measure them first.' : `${orderWords[g.order.state]}. They should come on ${day(g.order.due)}.`}</p></Card>}<p className="rounded-2xl bg-k-tint p-3.5">{g.signed === 'paper' ? 'This is a copy to read. For a shop, ask your centre for the paper with the signature.' : 'You can print this page.'}</p><GlassesArticle p={g.paper} number={null} signed={g.signed} /></div>)}
            </div>
        </MyShell>
    );
}
