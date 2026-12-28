import { long, moodWords, planned, topics, trainingKinds, weekTroubles, type Training, type TrainingKind, type TrainingPage, type WeekRow } from '@bwm/domain/training';
import { router, useForm } from '@inertiajs/react';
import { CalendarPlus, Check, CircleAlert, Clock, GraduationCap, HandHelping, MapPin, Phone, Sprout, UserCheck, Video } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

export const kindIcons = { site: MapPin, video: Video, phone: Phone } as const;

function Plan({ p, first, again, onDone }: { p: TrainingPage; first: string; again: string[]; onDone: () => void }) {
    const start = topics.filter((t) => again.includes(t.title)).map((t) => t.key);
    const form = useForm({ centre: first, trainer: p.trainers.length === 1 ? p.trainers[0]!.id : '', kind: (start.length ? 'video' : 'site') as TrainingKind, day: '', time: '09:00', minutes: String(planned(start)), topics: start, key: crypto.randomUUID() });
    const turn = (key: string) => { const next = form.data.topics.includes(key) ? form.data.topics.filter((k) => k !== key) : [...form.data.topics, key]; form.setData((d) => ({ ...d, topics: next, minutes: String(planned(next)) })); form.clearErrors(); };
    return (
        <Card title="Plan a training" note="The centre gets a message, and sees it on My day" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/training', { preserveScroll: true, onSuccess: (page) => { if (taken(page)) onDone(); } }); }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Centre" htmlFor="t-centre" error={form.errors.centre}><select id="t-centre" value={form.data.centre} onChange={(e) => { form.setData('centre', e.target.value); form.clearErrors('centre'); }}><option value="">Choose</option>{p.centres.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
                    <Field label="Who trains" htmlFor="t-who" error={form.errors.trainer}><select id="t-who" value={form.data.trainer} onChange={(e) => { form.setData('trainer', e.target.value); form.clearErrors('trainer'); }}><option value="">Choose</option>{p.trainers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
                </div>
                <Chips label="How" options={Object.entries(trainingKinds) as [TrainingKind, string][]} value={form.data.kind} onPick={(k) => form.setData('kind', k)} />
                <fieldset><legend className="mb-1.5 font-semibold">What you show</legend><div className="flex flex-wrap gap-2">{topics.map((t) => <button key={t.key} type="button" aria-pressed={form.data.topics.includes(t.key)} className={chip(form.data.topics.includes(t.key))} onClick={() => turn(t.key)}>{t.title}</button>)}</div>{wrong(form.errors.topics)}</fieldset>
                <div className="grid gap-4 sm:grid-cols-3">
                    <Field label="Day" htmlFor="t-day" error={form.errors.day}><input id="t-day" type="date" min={p.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field>
                    <Field label="From" htmlFor="t-time" error={form.errors.time}><input id="t-time" type="time" step={900} value={form.data.time} onChange={(e) => { form.setData('time', e.target.value); form.clearErrors('time'); }} /></Field>
                    <Field label="Minutes" unit={long(Number(form.data.minutes) || 0)} htmlFor="t-min" error={form.errors.minutes}><input id="t-min" inputMode="numeric" maxLength={3} value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value.replace(/\D/g, '')); form.clearErrors('minutes'); }} /></Field>
                </div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={CalendarPlus} className="flex-1 sm:flex-none" disabled={form.processing}>Plan it</Button></div>
            </form>
        </Card>
    );
}

function Next({ t }: { t: Training }) {
    const Icon = kindIcons[t.kind];
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${t.late ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{t.centre}</b>{t.late ? <Pill area="day" icon={Clock}>How was it?</Pill> : <Pill area="setup" icon={Icon}>{trainingKinds[t.kind]}</Pill>}</div>
            <p><b>{day(t.day)}, {t.time} to {t.until}</b>, {t.trainer}</p>
            <p className="text-mute">{topics.filter((x) => t.topics.includes(x.key)).map((x) => x.title).join('. ')}</p>
            <Button quiet={!t.late} className={`${small} mt-2.5`} aria-label={`${t.late ? 'Write down' : 'Open'}: training at ${t.centre}`} onClick={() => router.visit(`/hq/training/${t.id}`)}>{t.late ? 'Write it down' : 'Open the sheet'}</Button>
        </li>
    );
}

function Row({ r, onPlan }: { r: WeekRow; onPlan: () => void }) {
    const bad = r.troubles.length > 0;
    const asked = r.moods.good + r.moods.ok + r.moods.bad;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${bad ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.name}</b>{bad ? <Pill area="day" icon={CircleAlert}>Needs you</Pill> : <Pill area="money" icon={Check}>Goes well</Pill>}</div>
            <p className="text-mute">Opened {day(r.opened)}. {r.next ? `Next training ${day(r.next)}` : r.last ? `Last training ${day(r.last)}` : 'No training planned'}</p>
            <dl className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-3">
                <div className="flex justify-between gap-2 sm:block"><dt className="text-mute">Setup</dt><dd className="font-head text-lg font-bold">{r.done} of {r.of}</dd></div>
                <div className="flex justify-between gap-2 sm:block"><dt className="text-mute">Practised</dt><dd className="font-head text-lg font-bold">{r.practised} of {r.team}</dd></div>
                <div className="flex justify-between gap-2 sm:block"><dt className="text-mute">Days, last week</dt><dd className="font-semibold">{asked === 0 ? 'No answer yet' : (['good', 'ok', 'bad'] as const).filter((m) => r.moods[m] > 0).map((m) => `${r.moods[m]} ${moodWords[m].toLowerCase()}`).join(', ')}</dd></div>
            </dl>
            {bad && <ul className="mt-2 grid gap-1.5">{r.troubles.map((t) => <li key={t}><b>{weekTroubles[t].title}{t === 'again' && `: ${r.again.join(', ')}`}.</b> {weekTroubles[t].todo}</li>)}</ul>}
            {r.next === null && <Button quiet className={`${small} mt-2.5`} icon={CalendarPlus} aria-label={`Plan a training for ${r.name}`} onClick={onPlan}>Plan a training</Button>}
        </li>
    );
}

export default function TrainingBoard({ page: p, ...frame }: HqFrame & { page: TrainingPage }) {
    const [plan, setPlan] = useState<{ id: string; again: string[] } | null>(null);
    const [only, setOnly] = useState<'bad' | 'all'>(p.rows.some((r) => r.troubles.length) ? 'bad' : 'all');
    const [all, setAll] = useState(false);
    const rows = p.rows.filter((r) => only === 'all' || r.troubles.length > 0);
    const shown = all ? rows : rows.slice(0, 8);
    const next = p.plans.find((t) => t.late) ?? p.plans[0];
    const series = [{ name: 'Good', values: p.days.good }, { name: 'So-so', values: p.days.ok }, { name: 'Bad', values: p.days.bad }];
    const open = (id = '', again: string[] = []) => { setPlan({ id, again }); window.scrollTo({ top: 0 }); };
    return (
        <HqShell at="training" title="Training" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{next ? (next.late ? `How was ${next.centre}?` : `${next.centre}, ${day(next.day)} at ${next.time}`) : 'No training is planned'}</h2><p className="mt-1 text-lg">{next ? (next.late ? 'Write down what they can do alone, and what you have to show again.' : `${next.trainer} goes there. The sheet says what to show and what to let them try.`) : 'A person beside you in the first week helps more than any book.'}</p></div>
                {!plan && <Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => open()}>Plan a training</Button>}
            </section>
            <div className="mt-4"><Button quiet icon={GraduationCap} onClick={() => router.visit('/hq/training/results')}>Lessons about results</Button></div>
            {plan && <Plan key={plan.id} p={p} first={plan.id} again={plan.again} onDone={() => setPlan(null)} />}
            <Tiles tiles={[
                { area: 'centres', icon: Sprout, value: String(p.numbers.centres), label: 'New centres', note: 'Last 60 days' }, { area: 'day', icon: GraduationCap, value: String(p.numbers.week), label: 'Trainings', note: 'Until a week from now' },
                { area: 'money', icon: UserCheck, value: p.numbers.alone === null ? 'None yet' : `${p.numbers.alone}%`, label: 'Can work alone', note: p.numbers.answers === 0 ? 'Asked after a training' : `They say so. ${p.numbers.answers} ${p.numbers.answers === 1 ? 'answer' : 'answers'}` }, { area: 'support', icon: HandHelping, value: String(p.numbers.untrained), label: 'Without a training' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="New centres" note="Who needs you stands first">
                    <div role="group" aria-label="Which centres" className="mb-3 flex flex-wrap gap-2">{([['bad', 'Need you'], ['all', 'All of them']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k-tint' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{shown.map((r) => <Row key={r.id} r={r} onPlan={() => open(r.id, r.again)} />)}</ul> : <p>{only === 'bad' ? 'Everybody goes on well.' : 'No new centre yet.'}</p>}
                    {shown.length < rows.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {rows.length - shown.length} more</Button>}
                    {all && p.more > 0 && <p className="mt-3 text-mute">And {p.more} more.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Planned" note="What is over and not written down stands first">{p.plans.length ? <ul className="grid gap-3">{p.plans.slice(0, 8).map((t) => <Next key={t.id} t={t} />)}</ul> : <p>Nothing yet.</p>}{p.plans.length > 8 && <p className="mt-3 text-mute">And {p.plans.length - 8} later.</p>}</Card>
                    <ChartCard title="How the days went" note="Answers of the teams, last 14 days" first="Day" labels={p.days.labels} series={series}><LineChart label="Good, so-so and bad days" labels={p.days.labels} series={series} /></ChartCard>
                    <Card title="What has to be shown again" note="A topic that comes often needs a better screen">{p.again.length ? <BarList rows={p.again} /> : <p>Nothing. Topics that were not enough stand here.</p>}</Card>
                </div>
            </div>
        </HqShell>
    );
}
