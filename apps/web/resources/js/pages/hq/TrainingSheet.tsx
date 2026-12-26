import { answerWords, long, topicResults, topics, trainingKinds, type Answer, type TopicResult, type Training } from '@bwm/domain/training';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, CalendarX2, Check, Clock, GraduationCap, MapPin, UserRound, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Chips, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

function Move({ t, onDone }: { t: Training; onDone: () => void }) {
    const form = useForm({ day: t.day, time: t.time });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/training/${t.id}/move`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="New day" htmlFor="m-day" error={form.errors.day}><input id="m-day" type="date" value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="New time" htmlFor="m-time" error={form.errors.time}><input id="m-time" type="time" step={900} value={form.data.time} onChange={(e) => { form.setData('time', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Move it</Button></div>
        </form>
    );
}

/** What to show and what to let them try. The trainer has it on the phone, beside the people. */
export default function TrainingSheet({ training: t, ...frame }: HqFrame & { training: Training }) {
    const [act, setAct] = useState<'move' | 'off' | null>(null);
    const mine = topics.filter((x) => t.topics.includes(x.key));
    const form = useForm<{ people: string; results: Record<string, TopicResult | ''>; note: string }>({ people: '', results: Object.fromEntries(t.topics.map((k) => [k, ''])), note: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const begun = t.begun;
    const chosen = Object.values(form.data.results).filter(Boolean).length;
    const said = Object.values(t.answers).reduce((a, b) => a + b, 0);
    return (
        <HqShell at="training" title={t.centre} frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <h2 className="text-3xl">{day(t.day)}, {t.time} to {t.until}</h2>
                <p className="mt-1 text-lg">{t.state === 'off' ? `Called off: ${t.note}` : t.state === 'done' ? 'This training is finished.' : begun ? 'Show it, let them try it, then tap how it went.' : 'Read what you will show. Let them try each thing with their own hands.'}</p>
                <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/training')}>All trainings</Button>{t.state === 'planned' && !act && <><Button quiet icon={CalendarClock} onClick={() => setAct('move')}>Move</Button><Button quiet icon={CalendarX2} onClick={() => setAct('off')}>Call off</Button></>}</div>
                {act === 'move' && <Move t={t} onDone={() => setAct(null)} />}
                {act === 'off' && <WordsForm path={`/hq/training/${t.id}/off`} label="Why? Only HQ reads this" button="Call it off" onDone={() => setAct(null)} />}
            </section>
            <Tiles tiles={[
                { area: 'setup', icon: MapPin, value: trainingKinds[t.kind], label: 'Where' }, { area: 'centres', icon: UserRound, value: t.trainer, label: 'Who trains' },
                { area: 'day', icon: Clock, value: long(t.minutes), label: 'Time' }, t.state === 'done' ? { area: 'money', icon: UsersRound, value: String(t.people), label: 'People came' } : { area: 'money', icon: GraduationCap, value: String(mine.length), label: mine.length === 1 ? 'Topic' : 'Topics' },
            ]} />
            <ol className="mt-4 grid items-start gap-4 lg:grid-cols-2">{mine.map((x, i) => (
                <li key={x.key} data-area={x.area} className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
                    <div className="flex flex-wrap items-start gap-3"><IconBox icon={GraduationCap} /><div className="min-w-40 flex-1"><h2 className="text-xl">{i + 1}. {x.title}</h2><p className="text-mute">{x.who}, {long(x.minutes)}</p></div>{t.state === 'done' && <Pill area={t.results[x.key] === 'alone' ? 'money' : 'day'}>{topicResults[t.results[x.key] ?? 'left']}</Pill>}</div>
                    <h3 className="mt-3 text-lg">Show</h3><ul className="grid list-disc gap-1 pl-5">{x.show.map((s) => <li key={s}>{s}</li>)}</ul>
                    <h3 className="mt-3 text-lg">Let them try</h3><ul className="grid list-disc gap-1 pl-5">{x.try.map((s) => <li key={s}>{s}</li>)}</ul>
                    {begun && <div className="mt-4"><Chips label="How did it go?" about={x.title} options={Object.entries(topicResults) as [TopicResult, string][]} value={form.data.results[x.key] ?? ''} onPick={(v) => { form.setData('results', { ...form.data.results, [x.key]: v }); form.clearErrors(); }} error={errors[`results.${x.key}`]} /></div>}
                </li>))}</ol>
            {begun && (
                <Card title="Finish the training" note={`${chosen} of ${mine.length} topics have an answer`} className="mt-4">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/training/${t.id}/finish`, { preserveScroll: true }); }}>
                        <Field label="How many people came?" htmlFor="f-people" error={errors.people}><input id="f-people" inputMode="numeric" maxLength={3} value={form.data.people} onChange={(e) => { form.setData('people', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field>
                        <Field label="What should HQ know?" unit="no names, nothing about patients" htmlFor="f-note" error={errors.note}><input id="f-note" maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                        <Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>Finish</Button>
                    </form>
                </Card>
            )}
            {t.state === 'done' && (
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card title="Can they work alone now?" note="The people of the team say it themselves. We see how many, not who">{said ? <BarList rows={(Object.entries(answerWords) as [Answer, string][]).map(([k, name]) => ({ name, value: t.answers[k] }))} /> : <p>Nobody has answered yet. They are asked on My day for 14 days.</p>}</Card>
                    <Card title="Note">{t.note ? <p className="break-words">{t.note}</p> : <p>No note.</p>}</Card>
                </div>
            )}
        </HqShell>
    );
}
