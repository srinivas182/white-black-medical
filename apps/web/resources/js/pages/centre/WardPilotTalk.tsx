import { newKey } from '@bwm/domain/bill';
import { pointKinds, talkClock, type PilotHead, type PointKind } from '@bwm/domain/ward-pilot';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CirclePlay, MessagesSquare, OctagonPause } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

interface Talk { pilot: PilotHead; since: string | null; newCharts: number; open: number; care: number; tasks: { id: string; title: string; who: string; due: string; late: boolean }[]; said: { key: string; words: string }[]; team: { id: string; name: string }[] }

/** A few minutes, standing. First what is open, then four questions, then a decision of a person. */
export default function WardPilotTalk({ talk: t, ...frame }: CentreFrame & { talk: Talk }) {
    const p = t.pilot;
    const began = useRef(0);
    const [seconds, setSeconds] = useState(0);
    const form = useForm<{ people: string[]; points: Record<PointKind, string>; go: '' | 'on' | 'pause'; words: string; key: string }>({ people: [], points: { near: '', slow: '', change: '', good: '' }, go: '', words: '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    useEffect(() => { began.current = performance.now(); const timer = setInterval(() => setSeconds((performance.now() - began.current) / 1000), 1000); return () => clearInterval(timer); }, []);
    const clock = talkClock(seconds);
    const kinds = (Object.keys(pointKinds) as PointKind[]);
    const filled = kinds.filter((k) => form.data.points[k].trim() !== '');
    const send = () => { form.transform((d) => ({ people: d.people, points: filled.map((k) => ({ kind: k, words: d.points[k] })), go: d.go, words: d.words, seconds: Math.round((performance.now() - began.current) / 1000), key: d.key }) as never); form.post(`/centre/pilot/${p.id}/talk`, { preserveScroll: true }); };
    return (
        <CentreShell at="beds" title="The talk of today" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/pilot/${p.id}`)}>Back to the pilot</Button></div>
            <section data-area={t.care ? 'store' : 'support'} className="hero flex flex-wrap items-center gap-x-6 gap-y-3 rounded-3xl p-5 lg:p-7"><div className="min-w-0 flex-1 basis-60"><p className="font-semibold">{p.ward}, day {p.day} of {p.days}</p><h2 className="text-3xl break-words">{t.care ? `${t.care} ${t.care === 1 ? 'difference' : 'differences'} could have harmed` : 'Stand together, a few minutes'}</h2><p className="mt-1 text-lg">{p.system} leads. No names of patients here.</p></div>
                <p className="shrink-0"><span className="block text-mute">{clock.over ? 'Longer than 5 minutes' : 'Since it began'}</span><b aria-hidden className="num block font-head text-5xl tabular-nums">{clock.text}</b></p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.4fr]">
                <div className="grid gap-4">
                    <Card area="day" title="What is open" note={t.since ? `Since the last talk, ${at(t.since)}` : 'This is the first talk'}>
                        <dl className="grid grid-cols-3 gap-2 text-center">{([['New charts', t.newCharts], ['No good reason', t.open], ['Could have harmed', t.care]] as [string, number][]).map(([k, n]) => <div key={k} className="rounded-2xl bg-k-tint p-2.5"><dd className="num text-3xl">{n}</dd><dt>{k}</dt></div>)}</dl>
                        {t.said.length > 0 && <div className="mt-3"><p className="font-semibold">Last time we said that we do this in another way:</p><ul className="mt-1 grid gap-1">{t.said.map((s) => <li key={s.key} className="break-words">{s.words}</li>)}</ul></div>}
                        <p className="mt-3 font-semibold">Tasks</p>{t.tasks.length === 0 ? <p>None is open.</p> : <ul className="grid gap-2">{t.tasks.map((x) => <li key={x.id} className="break-words">{x.title} <span className="text-mute">{x.who}, until {day(x.due)}</span> {x.late && <Pill area="support">Late</Pill>}</li>)}</ul>}
                    </Card>
                    <Card area="setup" title="Who is here?"><div className="grid gap-2">{t.team.map((m) => <Tick key={m.id} on={form.data.people.includes(m.id)} onFlip={() => { form.setData('people', form.data.people.includes(m.id) ? form.data.people.filter((x) => x !== m.id) : [...form.data.people, m.id]); form.clearErrors('people'); }}>{m.name}</Tick>)}</div>{wrong(errors.people)}</Card>
                </div>
                <Card area="support" title="Four questions" note="Empty means that nobody said something. Write what, never who">
                    <div className="grid gap-4">{kinds.map((k) => <Field key={k} label={pointKinds[k].title} htmlFor={`q-${k}`} error={errors[`points.${filled.indexOf(k)}.words`]}><textarea id={`q-${k}`} rows={2} maxLength={300} value={form.data.points[k]} onChange={(e) => { form.setData('points', { ...form.data.points, [k]: e.target.value }); form.clearErrors(); }} /></Field>)}
                        <fieldset><legend className="mb-1.5 font-semibold">Does the pilot go on today?</legend><div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.go === 'on'} onPick={() => { form.setData('go', 'on'); form.clearErrors('go'); }} icon={CirclePlay} area="money" title="It goes on" note="In both systems" /><Choice on={form.data.go === 'pause'} onPick={() => { form.setData('go', 'pause'); form.clearErrors('go'); }} icon={OctagonPause} area="store" title="We pause" note={`Only in ${p.system}, until the next talk`} /></div>{wrong(errors.go)}</fieldset>
                        {form.data.go === 'pause' && <Field label="Why do we pause?" htmlFor="q-words" error={errors.words}><input id="q-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
                        <Button icon={MessagesSquare} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing} onClick={send}>The talk is over</Button></div>
                </Card>
            </div>
        </CentreShell>
    );
}
