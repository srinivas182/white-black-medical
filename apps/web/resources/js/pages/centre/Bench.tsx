import { longFor, machineWords, nextStep, pickWork, type BenchBoard, type WorkFilter } from '@bwm/domain/lab-results';
import { shownSample } from '@bwm/domain/lab';
import { router } from '@inertiajs/react';
import { BookOpenCheck, Cable, ClipboardCheck, Clock, FlaskConical, Gauge, PenLine, PhoneCall, TestTubes } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { Cap, NothingYet, when } from '@/kit/lab';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

export default function Bench({ board: b, ...frame }: CentreFrame & { board: BenchBoard }) {
    const n = b.numbers;
    const top = n.calls + n.doubts;
    const [only, setOnly] = useState<WorkFilter>(top ? 'top' : 'all');
    const rows = pickWork(b.rows, only);
    const shut = b.machines.filter((m) => m.state !== 'ready');
    const first = b.rows.find((r) => !r.held && (r.call === 'open' || (r.state === 'typed' ? b.may.release : r.state === 'todo' && b.may.type)));
    const series = [{ name: 'Came in', values: b.days.came }, { name: 'Went out', values: b.days.out }];
    return (
        <CentreShell at="bench" title="Laboratory" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.calls ? `${n.calls} ${n.calls === 1 ? 'result needs' : 'results need'} a call now` : shut.length ? `${shut.length} ${shut.length === 1 ? 'machine needs' : 'machines need'} a check` : n.todo + n.typed ? `${n.todo} to test, ${n.typed} to check` : 'Everything is out'}</h2>
                    <p className="mt-1 text-lg">{n.calls ? 'It stays here until somebody has said it back to you.' : shut.length ? 'Before that nobody can type a result for it.' : 'Urgent first, then who waits longest.'}</p></div>
                {n.calls === 0 && shut.length > 0 ? <Button icon={Gauge} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/bench/machines')}>Check the machine</Button> : first && <Button icon={n.calls ? PhoneCall : FlaskConical} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/bench/${first.id}`)}>{n.calls ? 'Call now' : 'Start with the first'}</Button>}
            </section>
            {b.may.release && frame.new.includes('signing') && <section className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><PenLine aria-hidden className="shrink-0" /><p className="min-w-60 flex-1 text-lg"><b>{n.typed ? `${n.typed} ${n.typed === 1 ? 'waits' : 'wait'} for a signature.` : 'Nothing waits for a signature.'}</b> Usual ones can be signed together.</p><Button quiet={n.typed === 0} icon={PenLine} className="max-sm:w-full" onClick={() => router.visit('/centre/bench/sign')}>Sign results</Button></section>}
            {b.talk && (b.talk.used || b.may.setUp) && <section className={`mt-4 flex flex-wrap items-center gap-3 rounded-3xl p-4 ${b.talk.silent.length ? 'bg-[#fff0f2]' : b.talk.waits ? 'bg-[#fff1cf]' : 'bg-[#e2f5ec]'}`}><Cable aria-hidden className="shrink-0" /><p className="min-w-52 flex-1 text-lg break-words"><b>{b.talk.waits ? `${b.talk.waits} ${b.talk.waits === 1 ? 'message' : 'messages'} of machines ${b.talk.waits === 1 ? 'waits' : 'wait'} for a look.` : b.talk.used ? 'Nothing of the machines waits.' : 'No machine sends by itself yet.'}</b>{b.talk.silent.map((s) => ` ${s.name} is silent${s.since ? ` since ${when(s.since)}` : ''}.`)}</p><Button quiet={!b.talk.waits} icon={Cable} className="max-sm:w-full" onClick={() => router.visit('/centre/bench/talk')}>Sent by machines</Button></section>}
            {b.methods !== null && <section className={`mt-4 flex flex-wrap items-center gap-3 rounded-3xl p-4 ${b.methods ? 'bg-[#fff1cf]' : 'bg-[#e8ecff]'}`}><BookOpenCheck aria-hidden className="shrink-0" /><p className="min-w-52 flex-1">{b.methods ? <><b>{b.methods} {b.methods === 1 ? 'method is' : 'methods are'} new for you.</b> Read before you do the test.</> : 'You have read every method.'}</p><Button quiet onClick={() => router.visit('/centre/lab-quality/methods')}>Methods</Button></section>}
            {b.missing > 0 && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><BookOpenCheck aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>{b.missing} {b.missing === 1 ? 'test has' : 'tests have'} no description of the result.</b> Your laboratory writes down values and ranges once. We never fill them in.</p>{b.may.setUp && <Button onClick={() => router.visit('/centre/tests/setup')}>Write them down</Button>}</div>}
            <Tiles tiles={[
                { area: 'day', icon: TestTubes, value: String(n.todo), label: 'To test', note: n.late ? `${n.late} late` : 'None is late' }, { area: 'centres', icon: ClipboardCheck, value: String(n.typed), label: 'To check', note: 'By a second person' },
                { area: 'support', icon: PhoneCall, value: String(top), label: 'Call or look again' }, { area: 'money', icon: Clock, value: n.minutes === null ? 'None yet' : longFor(n.minutes), label: 'From tube to result', note: n.told === null ? 'The middle one, 30 days' : `Calls: ${longFor(n.told)}` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.7fr_1fr]">
                <Card title="Work" note="The colour of the cap stands beside the name">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['top', `Call or look again, ${top}`], ['todo', `To test, ${n.todo}`], ['typed', `To check, ${n.typed}`], ['all', 'All']] as [WorkFilter, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{t}</button>)}</div>
                    <List rows={rows.slice(0, 100)} id={(r) => r.id} caption="Work in the laboratory" empty={b.rows.length ? 'Nothing here. Good.' : 'No tube is waiting. A tube comes here when somebody taps Received.'} columns={[
                        { title: 'Test', cell: (r) => <span className="flex min-w-0 items-center gap-3"><Cap tube={r.tube} /><span className="min-w-0"><b className="block font-head text-lg break-words">{r.test}</b><span className="break-words">{r.patient}</span><span className="block text-mute">{shownSample(r.code, r.sticker)}</span></span></span> },
                        { title: 'Now', cell: (r) => { const s = nextStep(r); return <span className="flex flex-wrap gap-1.5"><Pill area={s.area}>{s.words}</Pill>{r.urgent && <Pill area="support">Urgent</Pill>}</span>; } },
                        { title: 'Waits', cell: (r) => <span>{r.state === 'out' ? `Out ${r.out ? when(r.out) : ''}` : longFor(r.waits)}<span className="block text-mute">{r.due && r.state !== 'out' ? `Promised ${r.due.slice(11)}` : r.state === 'typed' ? `Typed by ${r.typedBy}` : ''}</span></span> },
                        { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open ${r.test} of ${r.patient}`} onClick={() => router.visit(`/centre/bench/${r.id}`)}>Open</Button> },
                    ]} />
                </Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="Machines" note="A result needs a machine with a good check">{b.machines.length ? <ul className="grid gap-2.5">{b.machines.map((m) => <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5 last:border-0 last:pb-0"><span className="min-w-0"><b className="font-head text-lg break-words">{m.name}</b><span className="block text-mute break-words">{m.state === 'ready' ? `Good until ${when(m.until!)}` : m.words || (m.last ? `Last check ${when(m.last)}` : 'No check yet')}{m.waits > 0 && `. ${m.waits} wait`}</span></span><Pill area={machineWords[m.state][0]}>{machineWords[m.state][1]}</Pill></li>)}</ul> : <NothingYet>No machine is written down. That is fine for tests by hand.</NothingYet>}<Button quiet icon={Gauge} className="mt-3" onClick={() => router.visit('/centre/bench/machines')}>Machines and checks</Button></Card>
                    <ChartCard title="Per day" note="Last 14 days" labels={b.days.labels} series={series}><LineChart label="Tests that came in and went out" labels={b.days.labels} series={series} /></ChartCard>
                </div>
            </div>
        </CentreShell>
    );
}
