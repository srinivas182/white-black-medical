import { newKey } from '@bwm/domain/bill';
import { shortTime } from '@bwm/domain/bed-board';
import { groupArea, jobGoes, jobGroups, jobsHead, jobTime, type JobBoard, type JobRow } from '@bwm/domain/hospital-jobs';
import { router, useForm } from '@inertiajs/react';
import { Check, Hand, Hourglass, IdCard, ListChecks, Plus, Star, Timer, TriangleAlert, Undo2, UserRound } from 'lucide-react';
import { useRef, useState } from 'react';
import { FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { AskJob, JobTabs } from '@/kit/jobs';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Few, Tick } from '@/kit/review';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** The next bed is only one step away. So: ask, look at the band, then go. */
function Look({ r }: { r: JobRow }) {
    const form = useForm({ checked: false as boolean, key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/jobs/${r.id}/begin`, { preserveScroll: true }); }}>
            <p className="text-2xl font-bold break-words">{r.who!.name}</p><p className="text-lg">Born {day(r.who!.born)}</p>
            <Tick on={form.data.checked} onChange={(v) => { form.setData('checked', v); form.clearErrors(); }} error={form.errors.checked}>I asked for the name and the birth date, and the band says the same</Tick>
            <Button type="submit" icon={IdCard} className="min-h-14" disabled={form.processing}>We go now</Button>
            <p>Does it not fit? Do not go. Call the ward.</p></form>
    );
}

function One({ r, can }: { r: JobRow; can: JobBoard['can'] }) {
    const [does, setDoes] = useState<'' | 'back' | 'off'>('');
    const key = useRef(newKey());
    const name = `${r.kind}, ${jobGoes(r)}`;
    const go = (step: string) => router.post(`/centre/jobs/${r.id}/${step}`, { key: key.current }, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) key.current = newKey(); } });
    const look = r.mine && r.person && r.state === 'taken';
    return (
        <li aria-label={name} data-area={r.first ? 'support' : r.mine ? 'money' : groupArea[r.group]} className={`rounded-3xl border-2 p-4 ${r.mine ? 'border-k bg-k-tint' : 'border-line bg-white'}`}>
            {(r.first || r.late || r.gone) && <div className="mb-2 flex flex-wrap gap-1.5">{r.first && <Pill area="support" icon={Star}>Cannot wait</Pill>}{r.late && <Pill area="store" icon={TriangleAlert}>Waits too long</Pill>}{r.gone && <Pill area="store" icon={TriangleAlert}>Not here any more</Pill>}</div>}
            <h3 className="text-2xl break-words">{r.kind}</h3>
            <p className="mt-1 text-lg break-words"><b>{r.place || 'No bed now'}</b>{r.goal && <> to <b>{r.goal}</b></>}</p>
            {r.needs && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3 text-lg font-semibold break-words">{r.needs}</p>}
            {r.mine && r.how && <p className="mt-2 break-words">{r.how}</p>}
            <p className="mt-2">{jobTime(r)}<span className="text-mute">. Asked by {r.asker}, {r.asked.slice(11)}</span></p>
            {r.back && r.state === 'open' && <p className="mt-1 break-words"><b>Came back from {r.back.by}:</b> {r.back.words}</p>}
            {r.mine && r.state === 'going' && r.who && <p className="mt-2 flex items-center gap-2 font-semibold break-words"><UserRound size={20} aria-hidden />{r.who.name}, born {day(r.who.born)}</p>}
            {does ? <WordsForm path={`/centre/jobs/${r.id}/${does}`} name="words" label={does === 'back' ? 'Why can you not do it?' : 'Why is it not needed?'} button={does === 'back' ? 'Give it back' : 'Take it off the list'} more={{ key: key.current }} onDone={() => setDoes('')} /> : <>
                {look && r.who && <Look r={r} />}
                <div className="mt-3 grid gap-2.5">
                    {can.do && r.state === 'open' && !r.gone && <Button icon={Hand} className="min-h-16 w-full text-xl" aria-label={`I do it: ${name}`} onClick={() => go('take')}>I do it</Button>}
                    {r.mine && !look && <Button icon={Check} className="min-h-16 w-full text-xl" aria-label={`Done: ${name}`} onClick={() => go('done')}>Done</Button>}
                    <div className="flex flex-wrap gap-2.5">{r.mine && <Button quiet icon={Undo2} className={small} aria-label={`I cannot do it: ${name}`} onClick={() => setDoes('back')}>I cannot do it</Button>}{can.ask && !r.mine && <Button quiet className={small} aria-label={`Not needed any more: ${name}`} onClick={() => setDoes('off')}>Not needed any more</Button>}</div></div></>}
        </li>
    );
}

/** One simple list. Where to go, and what the job needs. Never why somebody is ill. */
export default function Jobs({ board: b, ...frame }: CentreFrame & { board: JobBoard }) {
    const { stale } = useLive('board', b, 15);
    const [asks, setAsks] = useState(false);
    const head = jobsHead(b.rows, b.can.do);
    const open = b.rows.filter((r) => r.state === 'open' && !r.later);
    const series = [{ name: 'Done', values: b.chart.done }];
    return (
        <CentreShell at="jobs" title="Jobs" frame={frame}>
            <JobTabs at="jobs" can={{ clean: b.can.clean, cleanWaits: b.clean, trays: b.can.trays, leaving: frame.leaving != null, setup: b.can.setup }} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></div>{b.can.ask && b.kinds.length > 0 && !asks && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAsks(true)}>Ask for something</Button>}</section>
            {asks && <AskJob kinds={b.kinds} people={b.people} onDone={() => setAsks(false)} />}
            {b.kinds.length === 0 && <Card className="mt-4" title="No kinds of jobs yet"><p>Your hospital writes which jobs there are. None come from us.</p>{b.can.setup && <Button className="mt-3" onClick={() => router.visit('/centre/jobs/setup')}>Write the jobs</Button>}</Card>}
            {b.rows.length > 0 && <div className="mt-4"><h2 className="mb-3 text-2xl">The list</h2><Few all={b.rows} most={12} what="jobs" grid>{(r) => <One key={`${r.id}${r.state}`} r={r} can={b.can} />}</Few></div>}
            <Tiles tiles={[{ area: 'day', icon: Hourglass, value: String(open.length), label: 'Wait now' }, { area: 'support', icon: Timer, value: open.length ? shortTime(Math.max(...open.map((r) => r.minutes))) : 'None', label: 'Waits longest' }, { area: 'money', icon: Check, value: String(b.done.today), label: 'Done today' }, { area: 'centres', icon: ListChecks, value: b.done.middle === null ? 'None' : shortTime(b.done.middle), label: 'From asked to done', note: 'The middle of today' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="Jobs in 14 days" note="All together. Nobody is compared" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="Jobs done each day" labels={b.chart.labels} series={series} /></ChartCard>
                <Card area="control" title="What was asked for most" note="Done in 14 days">{b.byKind.length ? <BarList rows={b.byKind} /> : <p>Nothing yet.</p>}</Card></div>
            <Card className="mt-4"><p>Have you seen something dangerous, or has somebody been hurt? Tell it at once, then write it down. You do not get into trouble for it.</p><Button quiet icon={TriangleAlert} className="mt-3" onClick={() => router.visit('/centre/safety')}>Report it</Button><p className="mt-3 text-mute">{jobGroups.carry}: how it is done safely stands in the rules of your hospital, not here.</p></Card>
        </CentreShell>
    );
}
