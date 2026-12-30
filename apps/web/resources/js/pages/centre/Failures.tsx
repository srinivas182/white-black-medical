import { newKey } from '@bwm/domain/bill';
import { failHead, failKinds, failRules, mins, type FailBoard, type FailKind, type FailPlan, type PracticeRow } from '@bwm/domain/failures';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CalendarClock, Check, ClipboardList, Network, PhoneCall, Play, Plus, Printer, ServerOff, Timer, Trash2, TriangleAlert, Zap, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CallForm, CallState } from '@/kit/failures';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const icons: Record<FailKind, LucideIcon> = { power: Zap, network: Network, server: ServerOff };
interface Row { id: string; key: string | null; words: string; who: string; minutes: string; /** The question that this step answers. It never goes into the plan. */ ask?: string }
const empty = (ask?: string): Row => ({ id: newKey(), key: null, words: '', who: '', minutes: '', ask });

/** The hospital writes the plan. We only ask. */
function PlanForm({ kind, old, onDone }: { kind: FailKind; old: FailPlan | null; onDone: () => void }) {
    const form = useForm({ kind, steps: old ? old.steps.map((s): Row => ({ id: s.key, key: s.key, words: s.words, who: s.who, minutes: s.minutes === null ? '' : String(s.minutes) })) : [empty()], days: old ? String(old.days) : '', words: '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const steps = form.data.steps;
    const put = (next: Row[]) => { form.setData('steps', next); form.clearErrors(); };
    const set = (i: number, more: Partial<Row>) => put(steps.map((s, n) => (n === i ? { ...s, ...more } : s)));
    const swap = (i: number, to: number) => put(steps.map((s, n) => (n === i ? steps[to]! : n === to ? steps[i]! : s)));
    const open = failKinds[kind].questions.filter((q) => !steps.some((s) => s.ask === q.words));
    return (
        <Card area="day" title={failKinds[kind].title} note="Write it with the people who work at night" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, steps: d.steps.map((s) => ({ key: s.key, words: s.words, who: s.who, minutes: s.minutes || null })) })); form.post('/centre/failures/plans', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {open.length > 0 && <div><p className="mb-1.5 font-semibold">Did you think of this? Tap a question, then write your answer as a step.</p><div className="flex flex-wrap gap-2">{open.map((q) => <Button key={q.key} quiet icon={Plus} className={`${small} max-w-full text-left`} onClick={() => put([...steps.filter((s) => s.words || s.who || s.ask), empty(q.words)])}>{q.words}</Button>)}</div></div>}
                <ol className="grid gap-3">{steps.map((s, i) => (
                    <li key={s.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5 items-end sm:grid-cols-[1fr_14rem_11rem]">
                        <Field label={`Step ${i + 1}: ${s.ask ?? 'what is done?'}`} htmlFor={`w-${i}`} error={errors[`steps.${i}.words`]}><input id={`w-${i}`} maxLength={200} autoComplete="off" value={s.words} onChange={(e) => set(i, { words: e.target.value })} /></Field>
                        <Field label="Who?" unit="a role" htmlFor={`o-${i}`} error={errors[`steps.${i}.who`]}><input id={`o-${i}`} maxLength={80} autoComplete="off" value={s.who} onChange={(e) => set(i, { who: e.target.value })} /></Field>
                        <Field label="Minutes" unit="can be empty" htmlFor={`m-${i}`} error={errors[`steps.${i}.minutes`]}><input id={`m-${i}`} inputMode="numeric" maxLength={3} value={s.minutes} onChange={(e) => set(i, { minutes: e.target.value.replace(/\D/g, '') })} /></Field>
                        <div className="flex flex-wrap gap-2 sm:col-span-3"><Button quiet icon={ArrowUp} className={small} disabled={i === 0} aria-label={`Up: step ${i + 1}`} onClick={() => swap(i, i - 1)}>Up</Button><Button quiet icon={ArrowDown} className={small} disabled={i === steps.length - 1} aria-label={`Down: step ${i + 1}`} onClick={() => swap(i, i + 1)}>Down</Button><Button quiet icon={Trash2} className={small} disabled={steps.length === 1} aria-label={`Take out: step ${i + 1}`} onClick={() => put(steps.filter((_, n) => n !== i))}>Take out</Button></div>
                    </li>
                ))}</ol>
                {wrong(errors.steps)}
                {steps.length < failRules.mostSteps && <Button quiet icon={Plus} className="justify-self-start max-sm:w-full" onClick={() => put([...steps, empty()])}>One more step</Button>}
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Practise it again after" unit="days. Your hospital decides it" htmlFor="p-days" error={errors.days}><input id="p-days" inputMode="numeric" maxLength={3} value={form.data.days} onChange={(e) => { form.setData('days', e.target.value.replace(/\D/g, '')); form.clearErrors('days'); }} /></Field><Field label="Who decided it?" htmlFor="p-words" error={errors.words}><input id="p-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field></div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Send it to a second person</Button></div>
            </form>
        </Card>
    );
}

function StartForm({ kind, b, onDone }: { kind: FailKind; b: FailBoard; onDone: () => void }) {
    const form = useForm<{ kind: FailKind; places: string; people: string[]; safe: boolean; key: string }>({ kind, places: '', people: [], safe: false, key: newKey() });
    const flip = (id: string) => { form.setData('people', form.data.people.includes(id) ? form.data.people.filter((x) => x !== id) : [...form.data.people, id]); form.clearErrors('people'); };
    return (
        <Card area="support" title={`Practise: ${failKinds[kind].title.toLowerCase()}`} note="Nothing is switched off by this page. You act as if it was gone" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/failures/practices'); }}>
                <Field label="Where?" unit="for example: Ward A and the emergency department" htmlFor="s-places" error={form.errors.places}><input id="s-places" maxLength={120} autoComplete="off" value={form.data.places} onChange={(e) => { form.setData('places', e.target.value); form.clearErrors('places'); }} /></Field>
                <fieldset><legend className="mb-1.5 font-semibold">Who takes part?</legend><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">{b.team.map((m) => <Tick key={m.id} on={form.data.people.includes(m.id)} onFlip={() => flip(m.id)}>{m.name}</Tick>)}</div>{wrong(form.errors.people)}</fieldset>
                <div><Tick on={form.data.safe} onFlip={() => { form.setData('safe', !form.data.safe); form.clearErrors('safe'); }}>Everybody there knows that this is a practice. No machine of a patient is switched off, and no medicine waits for it.</Tick>{wrong(form.errors.safe)}</div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Play} disabled={form.processing}>Start the clock</Button></div>
            </form>
        </Card>
    );
}

const StepLines = ({ p }: { p: FailPlan }) => <ol className="grid gap-2">{p.steps.map((s, i) => <li key={s.key} className="flex gap-2.5"><span className="grid size-7 shrink-0 place-items-center rounded-lg bg-k-tint font-head font-bold" aria-hidden>{i + 1}</span><span className="min-w-0 break-words">{s.words}<span className="block text-mute">{s.who}{s.minutes !== null && `, within ${mins(s.minutes)}`}</span></span></li>)}</ol>;

function Kind({ k, b, onPlan, onStart }: { k: FailBoard['kinds'][number]; b: FailBoard; onPlan: () => void; onStart: () => void }) {
    const [no, setNo] = useState(false);
    const [all, setAll] = useState(false);
    const about = failKinds[k.kind];
    return (
        <li className="grid content-start gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4">
            <div className="flex items-start gap-3"><IconBox icon={icons[k.kind]} area={k.kind === 'power' ? 'day' : k.kind === 'network' ? 'centres' : 'control'} /><div className="min-w-0"><h3 className="text-xl break-words">{about.title}</h3><p className="text-mute">{about.text}</p></div></div>
            {k.waits && <div data-area="day" className="grid gap-3 rounded-2xl border-2 border-k bg-k-tint p-3.5">
                <p><b>{k.plan ? 'A new plan waits' : 'The plan waits'}</b> <span>{k.waits.by}, {day(k.waits.at)}. {k.waits.words}. Practised every {k.waits.days} days.</span></p>
                <StepLines p={k.waits} />
                {k.waits.mine ? <><p className="font-semibold">Somebody else has to say yes to your own plan.</p>{b.can.lead && !no && <Button quiet className={`${small} justify-self-start`} onClick={() => setNo(true)}>Take it back</Button>}</> : b.can.lead && !no && <div className="flex flex-wrap gap-2.5"><Button icon={Check} className={small} aria-label={`Yes, it counts: ${about.title}`} onClick={() => router.post(`/centre/failures/plans/${k.waits!.id}/yes`, {}, { preserveScroll: true })}>Yes, it counts</Button><Button quiet className={small} aria-label={`No: ${about.title}`} onClick={() => setNo(true)}>No</Button></div>}
                {no && <WordsForm path={`/centre/failures/plans/${k.waits.id}/no`} name="words" label={k.waits.mine ? 'Why do you take it back?' : 'Why not?'} button="It does not count" onDone={() => setNo(false)} />}
            </div>}
            {k.plan ? <>
                <p className="flex flex-wrap items-center gap-1.5">{k.due ? <Pill area="store">Practise now</Pill> : <Pill area="money">Next: {day(k.next!)}</Pill>}<span className="text-mute">{k.last ? `Practised ${day(k.last)}` : 'Never practised'}</span></p>
                {all && <><StepLines p={k.plan} /><p className="text-mute">{k.plan.words}. Written by {k.plan.by}, agreed by {k.plan.agreed?.by}, {day(k.plan.agreed!.at)}</p></>}
                <div className="flex flex-wrap gap-2.5">
                    {b.can.lead && !b.running && <Button quiet={!k.due} icon={Play} className={small} aria-label={`Practise: ${about.title}`} onClick={onStart}>Practise</Button>}
                    <Button quiet icon={Printer} className={small} aria-label={`Print the plan: ${about.title}`} onClick={() => router.visit(`/centre/failures/plans/${k.plan!.id}/paper`)}>Print</Button>
                    <Button quiet className={small} aria-expanded={all} aria-label={`${all ? 'Hide' : 'Read'} the plan: ${about.title}`} onClick={() => setAll(!all)}>{all ? 'Hide' : 'Read'} the plan</Button>
                    {b.can.lead && !k.waits && <Button quiet className={small} aria-label={`Change the plan: ${about.title}`} onClick={onPlan}>Change the plan</Button>}
                </div>
            </> : !k.waits && (b.can.lead ? <Button className={`${small} justify-self-start max-sm:w-full`} aria-label={`Write the plan: ${about.title}`} onClick={onPlan}>Write the plan</Button> : <p>No plan yet. Your ward manager can write it.</p>)}
        </li>
    );
}

const columns = [
    { title: 'What', cell: (r: PracticeRow) => <span><b className="font-head text-lg break-words">{failKinds[r.kind].title}</b><span className="block text-mute">{r.places}, {day(r.day)}</span></span> },
    { title: 'Worked', cell: (r: PracticeRow) => (r.stopped ? <Pill area="control">Stopped</Pill> : <Pill area={r.worked === r.all ? 'money' : 'day'}>{r.worked} of {r.all}</Pill>) },
    { title: 'It took', cell: (r: PracticeRow) => mins(r.minutes) },
    { title: 'Still open', cell: (r: PracticeRow) => (r.open ? <b className="text-bad">{r.open}</b> : 'Nothing') },
    { title: 'Led by', cell: (r: PracticeRow) => r.lead },
    { title: '', right: true, cell: (r: PracticeRow) => <Button quiet={!r.open} className={small} aria-label={`Open: ${failKinds[r.kind].title}, ${day(r.day)}`} onClick={() => router.visit(`/centre/failures/practices/${r.id}`)}>Open</Button> },
];

/** Before the lights go out: plans, practice, and the way to the support. */
export default function Failures({ board: b, ...frame }: CentreFrame & { board: FailBoard }) {
    const [does, setDoes] = useState<{ what: 'plan' | 'start'; kind: FailKind } | null>(null);
    const [calls, setCalls] = useState(false);
    useLive('board', b, 15, b.call !== null && does === null);
    const head = failHead(b);
    const back = () => setDoes(null);
    const go = (what: 'plan' | 'start', kind: FailKind) => { setDoes({ what, kind }); window.scrollTo({ top: 0 }); };
    const next = b.kinds.flatMap((k) => (k.next ? [k.next] : [])).sort()[0];
    const last = b.calls.find((c) => c.takenAfter !== null);
    const series = [{ name: 'Worked', values: b.chart.worked }, { name: 'Did not work', values: b.chart.missed }];
    return (
        <CentreShell at="beds" title="Practise a failure" frame={frame}>
            <BedTabs at="failures" can={{ ask: false, setup: false }} paper={b.can.paper} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                <div className="mt-4 flex flex-wrap gap-2.5">{b.running && <Button icon={Timer} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/failures/practices/${b.running!.id}`)}>Open the practice</Button>}{!b.call && !calls && <Button quiet icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => setCalls(true)}>Something is gone now. Call the support</Button>}</div></section>
            {b.call && <section aria-label="Your call" className="mt-4"><CallState c={b.call} /></section>}
            {calls && !b.call && <Card area="store" title="Call the support now" note="Day and night. For computers, never for a patient in danger" className="mt-4"><p>First: go to paper. The patients come before the computer.</p><CallForm path="/centre/failures/calls" onDone={() => setCalls(false)} /></Card>}
            {does?.what === 'plan' && <PlanForm key={does.kind} kind={does.kind} old={b.kinds.find((k) => k.kind === does.kind)!.plan} onDone={back} />}
            {does?.what === 'start' && <StartForm key={does.kind} kind={does.kind} b={b} onDone={back} />}
            <Tiles tiles={[
                { area: 'centres', icon: ClipboardList, value: `${b.kinds.filter((k) => k.plan).length} of ${b.kinds.length}`, label: 'Plans that count' },
                { area: 'support', icon: CalendarClock, value: b.kinds.some((k) => k.due) ? 'Now' : next ? day(next).replace(/ \d{4}$/, '') : 'No plan', label: 'Next practice' },
                { area: 'store', icon: TriangleAlert, value: String(b.open), label: 'Not repaired yet', note: 'From all practices' },
                { area: 'money', icon: PhoneCall, value: last ? `${last.takenAfter} min` : 'Never', label: 'Until the support had it', note: last ? `${last.real ? 'Real call' : 'Practised'}, ${day(last.at.slice(0, 10))}` : 'Call it in your next practice' },
            ]} />
            <ul aria-label="Plans" className="mt-4 grid items-start gap-4 lg:grid-cols-3">{b.kinds.map((k) => <Kind key={k.kind} k={k} b={b} onPlan={() => go('plan', k.kind)} onStart={() => go('start', k.kind)} />)}</ul>
            <Card area="support" title="Practices" note="Open one to see what did not work" className="mt-4"><List rows={b.rows} id={(r) => r.id} caption="Practices of failures" empty="Nobody has practised yet." columns={columns} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="What worked" note="Steps of each practice, the newest on the right. No names" first="Practice" labels={b.chart.labels.map(day)} series={series}>{b.chart.labels.length ? <ColumnChart label="Steps that worked in each practice" labels={b.chart.labels.map((d) => day(d).replace(/ \d{4}$/, ''))} series={series} /> : <p>Nothing to show yet.</p>}</ChartCard>
                <div className="grid gap-4">
                    {b.wards && <Card area="day" title="Is the paper ready?" note={b.numbers ? `${b.numbers} phone ${b.numbers === 1 ? 'number' : 'numbers'} on the card` : 'No phone number is on the card yet'} action={b.can.paper ? <Button quiet className={small} onClick={() => router.visit('/centre/beds/paper')}>Without network</Button> : undefined}>{b.wards.length === 0 ? <p>You work on no ward now.</p> : <ul>{b.wards.map((w) => <li key={w.name} className="border-b border-line py-2 break-words last:border-0"><b className="font-head text-lg">{w.name}</b><p className="text-mute">{w.printed ? `List printed ${at(w.printed)}` : 'List never printed'}. {w.drill ? `Ward practised ${day(w.drill)}` : 'Ward never practised'}</p></li>)}</ul>}</Card>}
                    <Card area="store" title="Calls to the support" note="Real ones and practised ones">{b.calls.length === 0 ? <p>None yet. Try it in a practice, so that you know how fast somebody answers.</p> : <ul>{b.calls.map((c) => <li key={c.id} className="border-b border-line py-2 break-words last:border-0"><p className="flex flex-wrap items-center gap-1.5"><b>{at(c.at)}</b><Pill area={c.real ? 'store' : 'support'}>{c.real ? 'Real' : 'Practised'}</Pill></p><p>{c.words}</p><p className="text-mute">{c.taken ? `${c.taken} had it after ${mins(c.takenAfter ?? 0)}` : 'Nobody has it yet'}{c.back !== null && `, called back after ${mins(c.back)}`}{c.lesson && `. ${c.lesson}`}</p></li>)}</ul>}</Card>
                </div>
            </div>
            <p className="mt-4 text-mute">When this program is gone, this page is gone too. So each plan hangs on the wall, with the phone number of the support.</p>
        </CentreShell>
    );
}
