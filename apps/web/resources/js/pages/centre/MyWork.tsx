import type { MyWork as Mine } from '@bwm/domain/people-work';
import { router } from '@inertiajs/react';
import { BadgeCheck, CalendarDays, GraduationCap, Palmtree, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { GoodPill, kindWords, LeaveForm, LeftBars, span, states } from '@/kit/work';

export default function MyWork({ work: w, ...frame }: CentreFrame & { work: Mine }) {
    const [asking, setAsking] = useState(false);
    const next = [...w.leaves].reverse().find((l) => l.state === 'yes' && l.last >= w.today);
    const ends = [...w.papers, ...w.learned].filter((x) => x.state !== 'good').length;
    return (
        <CentreShell at="mine" title="My work" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{next ? (next.first <= w.today ? `You are away until ${day(next.last)}` : `Away from ${day(next.first)}`) : 'No days off planned'}</h2><p className="mt-1 text-lg">Your days off, papers and training. Colleagues do not see this page.</p></div>
                {!asking && <Button icon={Palmtree} className="min-h-14 max-sm:w-full" onClick={() => setAsking(true)}>Ask for days off</Button>}
                {frame.leaveAsks != null && <Button quiet icon={Users} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/work')}>The whole team</Button>}
            </section>
            {asking && <Card title="Ask for days off" className="mt-4 lg:max-w-3xl"><LeaveForm today={w.today} onDone={() => setAsking(false)} /></Card>}
            <Tiles tiles={[
                { area: 'money', icon: Palmtree, value: String(Math.max(w.left.yearly.of - w.left.yearly.used, 0)), label: 'Days of leave left' }, { area: 'day', icon: CalendarDays, value: String(w.leaves.filter((l) => l.state === 'asked').length), label: 'Wait for an answer' },
                { area: 'centres', icon: GraduationCap, value: String(w.todo.length), label: 'Trainings to do' }, { area: 'support', icon: BadgeCheck, value: String(ends), label: 'Ends soon', note: 'Papers and training' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title="My days off">
                    {w.leaves.length ? <ul className="grid gap-3">{w.leaves.map((l) => (
                        <li key={l.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg">{span(l.first, l.last)}</b><Pill area={states[l.state][0]}>{states[l.state][1]}</Pill></div>
                            <p className="text-mute">{kindWords(l)}</p>{l.answer && <p className="mt-1 break-words">Answer: {l.answer}</p>}
                            {['asked', 'yes'].includes(l.state) && l.last >= w.today && <Button quiet className={`${small} mt-2.5`} aria-label={`Take back ${span(l.first, l.last)}`} onClick={() => router.post(`/centre/work/leaves/${l.id}/back`, {}, { preserveScroll: true })}>{l.state === 'yes' && l.first < w.today ? 'I am back at work' : 'Take back'}</Button>}
                        </li>))}</ul> : <p>Nothing yet.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title="What is left"><LeftBars left={w.left} /></Card>
                    <Card title="Papers and training" note="The office writes these down. Show the paper there">
                        <ul className="grid gap-3">
                            {w.todo.map((t) => <li key={t} className="flex flex-wrap items-center justify-between gap-2"><b className="break-words">{t}</b><Pill area="centres">Still to do</Pill></li>)}
                            {w.papers.map((p) => <li key={p.id} className="flex flex-wrap items-center justify-between gap-2"><span className="break-words"><b>{p.title}</b><span className="block text-mute">Good until {day(p.ends)}</span></span><GoodPill state={p.state} words={p.state === 'ended' ? 'Ended' : p.state === 'soon' ? 'Ends soon' : 'Good'} /></li>)}
                            {w.learned.map((l) => <li key={l.id} className="flex flex-wrap items-center justify-between gap-2"><span className="break-words"><b>{l.training}</b><span className="block text-mute">Done on {day(l.day)}{l.ends && `, again by ${day(l.ends)}`}</span></span><GoodPill state={l.state} words={l.state === 'ended' ? 'Do it again' : l.state === 'soon' ? 'Again soon' : 'Good'} /></li>)}
                        </ul>
                        {!w.todo.length && !w.papers.length && !w.learned.length && <p>Nothing is written down yet.</p>}
                    </Card>
                </div>
            </div>
        </CentreShell>
    );
}
