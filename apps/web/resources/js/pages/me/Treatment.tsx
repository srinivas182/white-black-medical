import { isOpen, mySays, type MyVisit } from '@bwm/domain/collect';
import { say as sayIt, t as tr } from '@bwm/domain/words';
import { newKey } from '@bwm/domain/bill';
import { patientSays } from '@bwm/domain/lab';
import { rangeWords } from '@bwm/domain/lab-results';
import { exerciseWords, isFor, orderWords, planArea, planWords, tickOf, type Exercise, type ExerciseState, type MyDentalPlan, type MyTherapy, type MyTreatment } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { Check, Dumbbell, FlaskConical, Glasses, HeartCrack, Phone, Smile } from 'lucide-react';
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
        <Card area="centres" title={`${p.title}, ${p.who}`} note={p.centre} action={<Pill area={planArea[p.state]}>{p.state === 'offered' ? tr`Your answer?` : p.state === 'yes' ? tr`You said yes` : p.state === 'no' ? tr`You said no` : sayIt(planWords[p.state])}</Pill>}>
            <ul className="grid gap-2">{p.items.map((i) => <li key={i.id} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{tr`Visit ${i.step}: ${i.what}`}</b>{i.words && <span className="block">{i.words}</span>}{i.done && <span className="block text-mute">{tr`Done on ${day(i.done)}`}</span>}</span><span className="tabular-nums">{money(i.price)}</span></li>)}</ul>
            <p className="mt-2 flex justify-between gap-3 border-t-2 border-ink pt-2 text-lg"><b>{tr`Together`}</b><b className="num">{money(p.total)}</b></p>
            {p.state === 'offered' && p.until && <p className="text-mute">{tr`This price holds until ${day(p.until)}.`}</p>}
            <dl className="mt-3 grid gap-2"><div><dt className="font-semibold">{tr`What else is possible`}</dt><dd className="break-words whitespace-pre-line">{p.other}</dd></div><div><dt className="font-semibold">{tr`What can go wrong`}</dt><dd className="break-words whitespace-pre-line">{p.risks}</dd></div></dl>
            {p.phone && <p className="mt-3">{tr`A question? Call first:`}{' '}<a href={`tel:${p.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{p.phone}</a></p>}
            {p.mayAnswer && (sure === null ? <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} onClick={() => setSure(true)}>{tr`Yes, I want this`}</Button><Button quiet onClick={() => setSure(false)}>{tr`No, thank you`}</Button></div> : <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>{sure ? <>{tr`You say yes to all of it, and to the price of`}{' '}<b>{money(p.total)}</b>{tr`. You can still stop at any time.`}</> : tr`You say no. Nothing is done. You can always ask for another plan.`}</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(null)}>{tr`Back`}</Button><Button icon={Check} onClick={answer}>{sure ? tr`Yes, I am sure` : tr`Send my no`}</Button></div></div>)}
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
            {was && <p className="mt-1 text-mute">{sayIt(exerciseWords[was.state])}{was.pain !== null && tr`, pain ${was.pain}`}{was.note && `. ${was.note}`}</p>}
            {!t.stopped && (open ? <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><PainRow label={tr`How much did it hurt?`} value={pain} onPick={setPain} /><Field label={tr`A note`} unit={tr`if you want`} htmlFor={`note-${e.id}`}><input id={`note-${e.id}`} maxLength={300} autoComplete="off" value={note} onChange={(x) => setNote(x.target.value)} /></Field><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} onClick={() => say('done')}>{tr`I did it`}</Button><Button quiet onClick={() => say('part')}>{tr`A part of it`}</Button><Button quiet onClick={() => say('not')}>{tr`Not today`}</Button></div></div> : <Button quiet={!!was} icon={was ? undefined : Check} className={`mt-2 ${small}`} aria-label={`${was ? tr`Change` : tr`Write down`}: ${e.title}`} onClick={() => setOpen(true)}>{was ? tr`Change` : tr`Write down`}</Button>)}
        </li>
    );
}

/** Somebody comes to the home. Name and time, so nobody opens the door to a stranger. */
function Comes({ v }: { v: MyVisit }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '' });
    return (
        <Card area="setup" title={v.state === 'plan' ? tr`Somebody comes to ${v.who}` : sayIt(mySays[v.state])} note={v.centre}>
            <p className="font-head text-2xl font-bold">{day(v.day)}</p><p className="text-lg">{tr`Between ${v.from} and ${v.until}`}</p><p className="mt-2 break-words">{tr`${v.comes} comes to: ${v.address}`}</p>
            {isOpen(v) && <p className="mt-2 rounded-2xl bg-k-tint p-3.5">{tr`Ask for the card before you open. The person asks for name and birth date.`}</p>}
            {v.wish ? <p className="mt-2 break-words">{tr`You asked for another time: ${v.wish}. Your centre answers.`}</p> : v.state === 'plan' && (open ? <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/me/treatment/${v.link}/visits/${v.id}`, { preserveScroll: 'errors' }); }}><Field label={tr`When does it suit you?`} htmlFor={`wish-${v.id}`} error={form.errors.words}><input id={`wish-${v.id}`} maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>{tr`Back`}</Button><Button type="submit" disabled={form.processing}>{tr`Ask for it`}</Button></div></form> : <Button quiet className="mt-3" onClick={() => setOpen(true)}>{tr`Another time, please`}</Button>)}
        </Card>
    );
}

export default function Treatment({ mine: m }: { mine: MyTreatment }) {
    const asks = m.plans.filter((p) => p.mayAnswer).length;
    const todo = m.therapy.filter((t) => !t.stopped).flatMap((t) => t.exercises.filter((e) => isFor(e, m.today) && !tickOf(t, e.id, m.today))).length;
    const hurts = m.therapy.some((t) => t.stopped);
    const tests = m.tests ?? [];
    // With plain words they have a page of their own.
    const results = (m.results ?? []).filter((r) => !r.plain);
    const plain = (m.results ?? []).length > results.length;
    const visits = m.visits ?? [];
    const coming = visits.some((v) => isOpen(v) && v.day === m.today);
    const nothing = !visits.length && !results.length && !plain && !tests.length && !m.plans.length && !m.glasses.length && !m.therapy.length;
    return (
        <MyShell at="passport" title={tr`My treatment`} under={tr`Plans, tests, glasses and exercises`}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{hurts ? tr`Rest now, and call` : asks ? tr`${asks} ${asks === 1 ? tr`plan waits` : tr`plans wait`} for your answer` : todo ? tr`${todo} ${todo === 1 ? tr`exercise` : tr`exercises`} for today` : coming ? tr`Somebody comes to you today` : nothing ? tr`Nothing here yet` : tr`All done for today`}</h2><p className="mt-1 text-lg">{hurts ? tr`Your exercises are closed until your therapist has looked.` : asks ? tr`Take your time. Read it, ask, then answer.` : coming ? tr`Look below for the time and the name.` : nothing ? tr`When your centre makes a plan, glasses or exercises for you, they stand here.` : tr`Go at your own speed.`}</p></section>
            {plain && <div className="mt-4"><Button icon={FlaskConical} className="max-sm:w-full" onClick={() => router.visit('/me/results')}>{tr`My results`}</Button></div>}
            {!nothing && <Tiles tiles={[{ area: 'centres', icon: Smile, value: String(m.plans.length), label: tr`Plans with a price` }, { area: 'day', icon: Check, value: String(asks), label: tr`Wait for you` }, { area: 'setup', icon: Glasses, value: String(m.glasses.length), label: tr`Glasses` }, { area: 'money', icon: Dumbbell, value: String(todo), label: tr`Exercises left today` }]} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {visits.map((v) => <Comes key={v.id} v={v} />)}
                {m.plans.map((p) => <PlanCard key={p.id} p={p} />)}
                {m.therapy.map((t) => <Card key={t.id} area="money" title={`${t.title}, ${t.who}`} note={tr`${t.centre}. ${t.done} of ${t.planned} sessions`}>
                    <p className="mb-3 text-lg break-words">{tr`Goal:`}{' '}<b>{t.goal}</b></p>
                    {t.stopped ? <div role="alert" className="mb-3 rounded-2xl bg-[#fde7ea] p-4"><p className="flex items-center gap-2 font-head text-xl font-bold"><HeartCrack size={24} aria-hidden />{tr`Stop the exercises now`}</p><p>{tr`It hurt more than your therapist wants. Call the centre before you go on. If it is very bad, or you feel ill, call for help at once.`}</p><div className="mt-2 flex flex-wrap gap-x-5">{t.phone && <a href={`tel:${t.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4"><Phone size={18} aria-hidden />{t.centre} {t.phone}</a>}{m.emergency.map((e) => <a key={e.number} href={`tel:${e.number}`} className="inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4">{e.title} {e.number}</a>)}</div></div> : <p className="mb-3">{tr`Stop and call when the pain is ${t.stopAt} or more.`}</p>}
                    <ol className="grid gap-2.5">{t.exercises.filter((e) => isFor(e, m.today)).map((e) => <ExerciseLine key={e.id} t={t} e={e} today={m.today} />)}</ol>{t.exercises.every((e) => !isFor(e, m.today)) && <p>{tr`Nothing for today. Rest is a part of it.`}</p>}
                </Card>)}
                {results.map((r) => <Card key={r.id} area="money" title={`${r.test}, ${r.who}`} note={`${r.centre}, ${day(r.day)}`}>{r.again ? <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{tr`This result is looked at again.`}</b>{' '}{tr`Your centre calls you if something changes.`}</p> : <><p className="rounded-2xl bg-k-tint p-3.5 text-lg break-words">{r.advice}<span className="block text-base text-mute">{r.by}</span></p><dl className="mt-3 grid gap-2">{r.values.map((v) => <div key={v.name} className="border-b border-line pb-2 last:border-0"><dt className="text-mute">{v.name}</dt><dd className="font-semibold break-words">{v.value} {v.unit}{rangeWords(v) && <span className="block font-normal text-mute">{tr`Usual here: ${rangeWords(v)}`}</span>}</dd></div>)}</dl></>}</Card>)}
                {tests.map((t) => <Card key={t.id} area="setup" title={tr`Tests of ${t.who}`} note={`${t.centre}, ${day(t.ordered)}`}>{t.prepare.length > 0 && t.tests.some((x) => x.state === 'wait' || x.state === 'label') && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>{tr`Before the sample:`}</b> {t.prepare.join('. ')}</p>}<ul className="grid gap-2">{t.tests.map((x, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0"><b>{x.names.join(', ')}</b><span className="block">{sayIt(patientSays[x.state])}</span></li>)}</ul><p className="mt-3 text-mute">{tr`A result shows here after your doctor has looked at it.`}</p></Card>)}
                {m.glasses.map((g) => <div key={g.id} data-area="setup" className="grid gap-2">{g.order && <Card area="setup" title={tr`Glasses of ${g.who}`}><p className="text-lg">{g.order.state === 'ready' ? tr`They are ready. Come and collect them.` : g.order.state === 'collected' ? tr`You have them.` : g.order.state === 'here' ? tr`They are here. We measure them first.` : tr`${sayIt(orderWords[g.order.state])}. They should come on ${day(g.order.due)}.`}</p></Card>}<p className="rounded-2xl bg-k-tint p-3.5">{g.signed === 'paper' ? tr`This is a copy to read. For a shop, ask your centre for the paper with the signature.` : tr`You can print this page.`}</p><GlassesArticle p={g.paper} number={null} signed={g.signed} /></div>)}
            </div>
        </MyShell>
    );
}
