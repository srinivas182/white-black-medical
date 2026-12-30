import { newKey } from '@bwm/domain/bill';
import { pointsShown, reviewDays, reviewHead, reviewKinds, reviewRules, seriousOpen, type PointFilter, type ReviewKind, type ReviewPage, type ReviewPoint } from '@bwm/domain/safety-review';
import { router, useForm } from '@inertiajs/react';
import { CircleAlert, Copy, DoorOpen, Hourglass, ListChecks, Plus, ScanEye, Wrench } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import { Few, Judge, Point, PointForm, Tick } from '@/kit/review';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Invited = { link: string; code: string; name: string } | null;

function Invite({ onDone }: { onDone: () => void }) {
    const form = useForm({ kind: 'care' as ReviewKind, name: '', company: '', work: '', scope: '', days: reviewDays[1]!, outside: false as boolean });
    const e = form.errors;
    const text = (k: 'name' | 'company' | 'work' | 'scope', label: string, most: number, unit?: string) => <Field label={label} unit={unit} htmlFor={`i-${k}`} error={e[k]}>{k === 'scope' ? <textarea id={`i-${k}`} rows={3} maxLength={most} value={form.data[k]} onChange={(x) => { form.setData(k, x.target.value); form.clearErrors(k); }} /> : <input id={`i-${k}`} maxLength={most} autoComplete="off" value={form.data[k]} onChange={(x) => { form.setData(k, x.target.value); form.clearErrors(k); }} />}</Field>;
    return (
        <Card area="control" title="Ask somebody from outside" note="One person, with a link and a code. No account" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/hq/safety-review', { onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Chips label="What does this person look at?" options={(Object.keys(reviewKinds) as ReviewKind[]).map((k) => [k, reviewKinds[k].title])} value={form.data.kind} onPick={(k) => form.setData('kind', k)} error={e.kind} /><p className="text-mute">{reviewKinds[form.data.kind].note}</p>
            <div className="grid gap-4 sm:grid-cols-2">{text('name', 'First and last name', 80)}{text('company', 'Works at', 100)}</div>{text('work', 'Why can this person judge it?', 200, 'for example: 10 years of clinical safety')}{text('scope', 'What to look at, and where is the test system?', 1000, 'only made-up patients')}
            <Chips label="For how long?" options={reviewDays.map((d) => [String(d), `${d} days`])} value={String(form.data.days)} onPick={(d) => form.setData('days', Number(d))} error={e.days} />
            <Tick on={form.data.outside} onChange={(v) => { form.setData('outside', v); form.clearErrors('outside'); }} error={e.outside}>This person does not work for us, and has not built it</Tick>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={DoorOpen} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Open the page</Button></div></form></Card>
    );
}

function Fresh({ f }: { f: NonNullable<Invited> }) {
    const [copied, setCopied] = useState(false);
    return (
        <section role="region" aria-label="Link and code" className="mt-4 rounded-3xl border-2 border-k bg-white p-4"><p className="text-lg"><b>For {f.name}. We show this once.</b></p>
            <ol className="mt-3 grid gap-3"><li><b>1. Send the link by email.</b><span className="mt-1 block rounded-2xl bg-k-tint p-3 break-all" data-testid="reviewer-link">{f.link}</span><Button quiet icon={Copy} className={`mt-2 ${small}`} onClick={() => void navigator.clipboard?.writeText(f.link).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy the link'}</Button></li><li><b>2. Tell the code by phone.</b> Never in the same email.<span className="mt-1 block font-head text-3xl font-bold tracking-wider" data-testid="reviewer-code">{f.code}</span></li></ol></section>
    );
}

/** Repaired, or we live with it for a time. Something serious can only be repaired. */
function Step({ p, step, onDone }: { p: ReviewPoint; step: 'fixed' | 'keep'; onDone: () => void }) {
    const form = useForm({ words: '', proof: '', until: '', key: newKey() });
    const e = form.errors;
    const fixed = step === 'fixed';
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, until: d.until || null, proof: d.proof || null } as never)); form.post(`/hq/safety-review/points/${p.id}/${step}`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label={fixed ? 'What was changed?' : 'Why can we live with it?'} htmlFor="s-words" error={e.words}><textarea id="s-words" rows={3} maxLength={2000} value={form.data.words} onChange={(x) => { form.setData('words', x.target.value); form.clearErrors('words'); }} /></Field>
            {fixed ? <Field label="What shows it?" unit="for example the name of a test" htmlFor="s-proof" error={e.proof}><input id="s-proof" maxLength={500} autoComplete="off" value={form.data.proof} onChange={(x) => { form.setData('proof', x.target.value); form.clearErrors('proof'); }} /></Field> : <Field label="Until when?" unit={`at most ${reviewRules.keepMost} days`} htmlFor="s-until" error={e.until}><input id="s-until" type="date" value={form.data.until} onChange={(x) => { form.setData('until', x.target.value); form.clearErrors('until'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div></form>
    );
}

function Row({ p }: { p: ReviewPoint }) {
    const [does, setDoes] = useState<'fixed' | 'keep' | 'judge' | null>(null);
    const done = () => setDoes(null);
    return (
        <Point p={p}>
            {does === 'judge' ? <Judge path={`/hq/safety-review/points/${p.id}/judge`} onDone={done} /> : does ? <Step p={p} step={does} onDone={done} /> : <>
                {(p.state === 'open' || p.state === 'kept') && <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Wrench} className={small} aria-label={`Point ${p.number} is repaired`} onClick={() => setDoes('fixed')}>It is repaired</Button>{p.state === 'open' && p.weight !== 'serious' && <Button quiet className={small} aria-label={`Live with point ${p.number} for a time`} onClick={() => setDoes('keep')}>Live with it for a time</Button>}</div>}
                {p.mayJudge && <Button className="mt-3" aria-label={`Say if point ${p.number} is good`} onClick={() => setDoes('judge')}>I have looked at it</Button>}
                {p.state === 'fixed' && !p.mayJudge && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5">{p.outside ? 'Only somebody from outside can say that it is good now.' : 'Somebody else of HQ has to look at it.'}</p>}</>}
        </Point>
    );
}

/** Of HQ: who looks from outside, what was found, and what is still open. */
export default function SafetyReview({ page: p, invited, ...frame }: HqFrame & { page: ReviewPage; invited: Invited }) {
    const [does, setDoes] = useState<'invite' | 'point' | null>(null);
    const [only, setOnly] = useState<PointFilter>('open');
    const head = reviewHead(p);
    const n = (f: PointFilter) => pointsShown(p.points, f).length;
    const filters: [PointFilter, string][] = [['open', 'To repair'], ['fixed', 'Wait for a look'], ['kept', 'We live with it'], ['closed', 'Closed'], ['all', 'All']];
    const series = [{ name: 'Found', values: p.weeks.found }, { name: 'Closed', values: p.weeks.closed }];
    const live = p.reviews.filter((r) => r.live);
    return (
        <HqShell at="review" title="Safety review" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'support', icon: CircleAlert, value: String(seriousOpen(p.points)), label: 'Serious, not closed' }, { area: 'day', icon: Hourglass, value: String(n('fixed')), label: 'Wait for a look' }, { area: 'control', icon: ScanEye, value: String(live.length), label: 'People from outside now', note: p.reviewed ? 'One has finished' : 'Nobody has finished' }, { area: 'centres', icon: ListChecks, value: String(p.dangers.open), label: 'Dangers not finished', note: `Of ${p.dangers.all} in our list` }]} />
            {invited && <Fresh f={invited} />}
            {does === null && <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={DoorOpen} className="min-h-14 max-sm:w-full" onClick={() => setDoes('invite')}>Ask somebody from outside</Button><Button quiet icon={Plus} className="max-sm:w-full" onClick={() => setDoes('point')}>We found something ourselves</Button></div>}
            {does === 'invite' && <Invite onDone={() => setDoes(null)} />}
            {does === 'point' && <PointForm path="/hq/safety-review/points" onDone={() => setDoes(null)} />}
            <section aria-label="Points" className="mt-6"><h2 className="mb-3 text-2xl">What was found</h2>
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{filters.map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w} ({n(k)})</button>)}</div>
                {n(only) === 0 ? <Card title="Nothing here"><p>{p.points.length === 0 ? 'Nobody has written anything down yet. That does not mean that everything is safe.' : 'Choose another button.'}</p></Card> : <Few key={only} all={pointsShown(p.points, only)} most={6} what="points">{(x) => <Row key={`${x.id}${x.lines.length}`} p={x} />}</Few>}</section>
            <div className="mt-6 grid items-start gap-4 lg:grid-cols-2">
                <Card area="control" title="Who has looked" note="Only this person can say that the review is finished">{p.reviews.length === 0 ? <p>Nobody yet.</p> : <Few all={p.reviews} most={3} what="people">{(r) => <li key={r.id} aria-label={r.name} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{r.name}</b><Pill area={r.finished ? 'money' : r.live ? 'day' : 'control'}>{r.finished ? 'Finished' : r.live ? 'Looks now' : 'Closed'}</Pill></div>
                    <p className="break-words">{r.company}. {r.work}</p><p className="text-mute">{reviewKinds[r.kind].title}. {r.found} {r.found === 1 ? 'point' : 'points'}. {r.free ? `Has said on ${when(r.free)}: I am from outside.` : 'Has not opened it yet.'} Until {day(r.until)}</p>{r.verdict && <p className="mt-2 rounded-2xl bg-k-tint p-3.5 break-words whitespace-pre-line">{r.verdict}</p>}
                    {r.live && <Button quiet className={`mt-3 ${small}`} aria-label={`Close the page of ${r.name}`} onClick={() => router.post(`/hq/safety-review/${r.id}/stop`, {}, { preserveScroll: true })}>Close the page now</Button>}</li>}</Few>}</Card>
                <ChartCard title="Do we keep up?" note="Points found and closed, by week" first="Week" labels={p.weeks.labels} series={series}><ColumnChart side label="Points found and closed, by week" labels={p.weeks.labels} series={series} /></ChartCard></div>
            <p className="mt-4 text-mute">The page Launch reads this: no centre opens on the live system before somebody from outside has finished, and while a serious point is not closed.</p>
        </HqShell>
    );
}
