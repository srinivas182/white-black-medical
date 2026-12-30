import type { ShortDecision } from '@bwm/domain/close-care';
import { dues, pickable, type Due, type StayRound, type WardTaskRow } from '@bwm/domain/ward-round';
import { dayWords } from '@bwm/domain/wards';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, ClipboardList, NotebookPen, PhoneCall, Plus, X, Pill as PillIcon } from 'lucide-react';
import { useState } from 'react';
import { at, CallCard, CallForm, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { CloseButtons, DecisionNote } from '@/kit/closecare';
import { newKey } from '@bwm/domain/bill';
import { day } from '@/kit/money';
import { QuestionCard } from '@/kit/needs';
import { NextRound } from '@/kit/nextperson';
import type { CentreFrame } from '@/kit/page';
import { FromPaper } from '@/kit/paperline';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const dueList = Object.entries(dues) as [Due, string][];

/** A set fills in. The doctor ticks each line, adds own tasks, and orders with the own name. */
function Order({ s, onDone }: { s: StayRound; onDone: () => void }) {
    const form = useForm<{ key: string; set: string; tests: string[]; picked: string[]; own: { words: string; due: Due }[]; reason: string; by: string; who: string; urgent: boolean; sure: boolean }>({ key: newKey(), set: '', tests: [], picked: [], own: [], reason: '', by: '', who: '', urgent: false, sure: false });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = s.sets.find((x) => x.id === d.set);
    const tests = set?.lines.filter((l) => l.kind === 'test' && l.test !== null && d.tests.includes(l.test)) ?? [];
    const flip = (all: string[], one: string) => (all.includes(one) ? all.filter((x) => x !== one) : [...all, one]);
    const taskError = Object.entries(errors).find(([k]) => k.startsWith('tasks') || k.startsWith('tests') || k === 'lines')?.[1];
    return (
        <Card area="centres" title="Order" note="Nothing is ticked before. Read each line" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ key: x.key, set: x.set || null, tests: x.tests, tasks: [...(set?.lines.filter((l) => l.kind === 'task' && x.picked.includes(l.key)).map((l) => ({ words: l.words, due: l.due })) ?? []), ...x.own], reason: x.reason, by: x.by || null, who: x.who, urgent: x.urgent, sure: x.sure }) as never); form.post(`/centre/stays/${s.id}/orders`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {s.sets.length === 0 ? <p>There is no signed set yet. Write tasks here, and order tests on the page with the notes.</p> : <Chips label="From which set?" options={[['', 'No set'], ...s.sets.map((x) => [x.id, x.name] as [string, string])]} value={d.set} onPick={(v) => { form.setData((x) => ({ ...x, set: v, tests: [], picked: [], sure: false })); form.clearErrors(); }} />}
                {set && <fieldset><legend className="mb-1.5 font-semibold">{set.name} <span className="font-normal text-mute">(signed by {set.signed?.by}, {day(set.signed!.at)})</span></legend><div className="grid gap-2">
                    {set.lines.map((l) => l.kind === 'think' ? <p key={l.key} className="rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Think of:</b> {l.words}</p>
                        : <Tick key={l.key} off={l.gone || (l.kind === 'test' && !s.tests)} on={l.kind === 'test' ? d.tests.includes(l.test!) : d.picked.includes(l.key)} onFlip={() => { form.setData((x) => (l.kind === 'test' ? { ...x, tests: flip(x.tests, l.test!), sure: false } : { ...x, picked: flip(x.picked, l.key) })); form.clearErrors(); }}><span className="font-semibold">{l.words}</span><span className="block text-mute">{l.gone ? 'Not on the list of tests any more' : l.kind === 'test' ? (s.tests ? `Test${l.outside ? ', another laboratory' : ''}` : 'Tests are not ordered in the program here') : `For the ward, ${dues[l.due as Due].toLowerCase()}`}</span></Tick>)}</div>
                    {pickable(set).length > 1 && <p className="mt-2 text-mute">There is no button for all lines. Each one is a decision.</p>}</fieldset>}
                {tests.length > 0 && <div className="grid gap-4 rounded-2xl bg-k-tint p-4">
                    <Field label="Why these tests?" unit="the laboratory reads it" htmlFor="order-reason" error={errors.reason}><input id="order-reason" maxLength={300} autoComplete="off" value={d.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                    {tests.some((l) => l.outside) && <><Chips label="Name and sample go to another company. Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent'], ['carer', 'A carer']] as [string, string][]} value={d.by} onPick={(v) => { form.setData('by', v); form.clearErrors('by'); }} error={errors.by} />{d.by !== '' && d.by !== 'patient' && <Field label="Name of this person" htmlFor="order-who" error={errors.who}><input id="order-who" maxLength={80} autoComplete="off" value={d.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>}</>}
                    <Tick on={d.urgent} onFlip={() => form.setData('urgent', !d.urgent)}>The tests cannot wait</Tick>
                    {errors.sure && <><p role="alert" className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Look again.</b> {errors.sure}</p><Tick on={d.sure} onFlip={() => form.setData('sure', !d.sure)}>Order it once more</Tick></>}
                </div>}
                {d.own.map((o, i) => <div key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><Field label={`Own task ${i + 1}`} unit="no medicines, they need a prescription" htmlFor={`own-${i}`} error={errors[`tasks.${(set?.lines.filter((l) => l.kind === 'task' && d.picked.includes(l.key)).length ?? 0) + i}.words`]}><input id={`own-${i}`} maxLength={200} autoComplete="off" value={o.words} onChange={(e) => { form.setData('own', d.own.map((x, j) => (j === i ? { ...x, words: e.target.value } : x))); form.clearErrors(); }} /></Field><Chips label="When?" about={`Own task ${i + 1}`} options={dueList} value={o.due} onPick={(v) => form.setData('own', d.own.map((x, j) => (j === i ? { ...x, due: v } : x)))} /><Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away own task ${i + 1}`} onClick={() => form.setData('own', d.own.filter((_, j) => j !== i))}>Take away</Button></div>)}
                {d.own.length < 10 && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('own', [...d.own, { words: '', due: 'today' }])}>Write a task</Button>}
                {wrong(taskError)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Order with my name</Button></div>
            </form>
        </Card>
    );
}

function Task({ s, t }: { s: StayRound; t: WardTaskRow }) {
    const [off, setOff] = useState(false);
    const path = `/centre/stays/${s.id}/tasks/${t.id}`;
    return (
        <li data-area={t.end ? 'money' : 'centres'} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5">
            <p className={`text-lg break-words ${t.end && !t.end.done ? 'line-through' : ''}`}><b className="font-head">{t.words}</b></p>
            <p className="flex flex-wrap items-center gap-1.5">{t.end ? <Pill area={t.end.done ? 'money' : 'control'} icon={t.end.done ? Check : X}>{t.end.done ? 'Done' : 'Not needed'}</Pill> : <Pill area={t.due === 'now' ? 'store' : 'day'}>{t.hour ? `${at(t.hour)}` : dues[t.due]}</Pill>}<span className="text-mute">{t.by}, {at(t.at)}{t.set && `, ${t.set}`}</span></p>
            {t.end && <p className="break-words text-mute">{t.end.by}, {at(t.end.at)}{t.end.words && `. ${t.end.words}`}</p>}
            {!t.end && s.open && (off ? <WordsForm path={`${path}/off`} name="words" label="Why is it not needed?" button="Take it back" onDone={() => setOff(false)} /> : <div className="flex flex-wrap gap-2.5">{t.kind === 'measure' ? <Button quiet className={small} aria-label="Open the chart to measure" onClick={() => router.visit(`/centre/stays/${s.id}/chart`)}>Open the chart</Button> : <Button quiet icon={Check} className={small} aria-label={`Done: ${t.words}`} onClick={() => router.post(`${path}/done`, {}, { preserveScroll: true })}>Done</Button>}{s.can.round && <Button quiet className={small} aria-label={`Not needed: ${t.words}`} onClick={() => setOff(true)}>Not needed</Button>}</div>)}
        </li>
    );
}

/** One patient on the round. The note, spoken or typed, stands on the page with the story. */
export default function RoundStay({ round: s, decision, ...frame }: CentreFrame & { decision?: ShortDecision | null; round: StayRound }) {
    const [does, setDoes] = useState<'' | 'order' | 'call'>('');
    const back = () => setDoes('');
    const ease = frame.new.includes('ward-ease');
    const open = s.tasks.filter((t) => !t.end);
    const done = s.tasks.filter((t) => t.end);
    // The browser opens the microphone only on a page that was loaded for it.
    const story = (listen: boolean) => (listen ? window.location.assign(`/centre/patients/${s.patient.id}/story?listen=1`) : router.visit(`/centre/patients/${s.patient.id}/story`));
    return (
        <CentreShell at="beds" title="Round" frame={frame}>
            {ease && s.can.round && s.seen && s.next && does === '' && <NextRound n={s.next} main />}
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/round')}>All patients</Button><CloseButtons id={s.id} here={s.open} fresh={frame.new} />{frame.can.stayMedicines && frame.new.includes('stay-medicines') && <Button quiet icon={PillIcon} onClick={() => router.visit(`/centre/stays/${s.id}/medicines`)}>Medicines</Button>}<Button quiet onClick={() => router.visit(`/centre/stays/${s.id}`)}>Bed and stay</Button>{s.open && frame.can.wardShift && frame.new.includes('ward-nurse') && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/chart`)}>Chart and tasks</Button>}</div>
            {s.open && <DecisionNote d={decision ?? null} id={s.id} />}
            <section className="hero rounded-3xl p-5 lg:p-7">
                <p className="flex flex-wrap gap-1.5">{!s.open ? <Pill area="control">Has gone</Pill> : s.seen ? <Pill area="money">Seen today, {s.seen.at}, {s.seen.by}</Pill> : <Pill area="day">Not seen today</Pill>}{s.ready && <Pill area="support">May go</Pill>}{s.fresh > 0 && <Pill area="setup">{s.fresh === 1 ? '1 new result' : `${s.fresh} new results`}</Pill>}</p>
                <h2 className="mt-2 text-3xl break-words">{s.patient.name}</h2><p className="mt-1">{s.patient.age} years old, born {day(s.patient.birthDate)}, file {s.patient.number}</p>
                <p className="mt-1 font-head text-xl font-bold">{[s.place, s.days !== null && dayWords(s.days)].filter(Boolean).join(', ')}</p>
                {s.why && <p className="mt-1 break-words">{s.why}</p>}
                <div className="mt-4 flex flex-wrap gap-2.5">
                    {s.can.write && <Button quiet={ease && !!s.seen && !!s.next} icon={NotebookPen} className="min-h-14 max-sm:w-full" onClick={() => story(true)}>Speak or write the note</Button>}
                    {s.can.story && <Button quiet className="min-h-14 max-sm:w-full" onClick={() => story(false)}>Story and results</Button>}
                    {s.can.round && s.open && does !== 'order' && <Button quiet icon={ClipboardList} className="min-h-14 max-sm:w-full" onClick={() => setDoes('order')}>Order</Button>}
                    {s.open && does !== 'call' && <Button quiet icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => setDoes('call')}>Call a doctor</Button>}
                </div>
            </section>
            {does === 'order' && <Order s={s} onDone={back} />}
            {does === 'call' && <CallForm stay={s.id} doctors={s.doctors.filter((x) => x.id !== s.me)} onDone={back} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="For the ward" note="Planned by a doctor or a nurse">{open.length === 0 ? <p>Nothing is open.</p> : <ul className="grid gap-2.5">{open.map((t) => <Task key={t.id} s={s} t={t} />)}</ul>}{done.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Finished ({done.length})</summary><ul className="grid gap-2.5">{done.map((t) => <Task key={t.id} s={s} t={t} />)}</ul></details>}</Card>
                {!!s.questions?.length && <Card area="control" title="Questions of the patient" note="Written on the phone, before the round"><ul className="grid gap-3">{s.questions.map((q) => <QuestionCard key={q.id} q={q} stay={s.id} doctor={s.can.round && s.open} to="round" />)}</ul></Card>}
                <Card area="store" title="Calls" note="From the first word to the bed">{s.calls.length === 0 ? <p>Nobody has called for this patient.</p> : <ul className="grid gap-3">{s.calls.map((c) => <CallCard key={c.id} c={c} doctors={s.doctors} doctor={s.can.round} alone />)}</ul>}</Card>
            </div>
            <FromPaper lines={s.paper} />
            {s.can.round && s.next && !(ease && s.seen) && <Button quiet={!s.seen} icon={ArrowRight} className="mt-4 min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/stays/${s.next!.id}/round`)}>Next: {s.next.name}{s.next.place && `, ${s.next.place}`}</Button>}
        </CentreShell>
    );
}
