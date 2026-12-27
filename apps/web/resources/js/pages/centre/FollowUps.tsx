import { agoWords, examWords, type FreshReport } from '@bwm/domain/imaging';
import { piles, whenWords, type FollowPage, type OpenTest, type UrgentRow } from '@bwm/domain/follow';
import { sampleArea, sampleSays } from '@bwm/domain/lab';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CalendarDays, CircleAlert, Clock, FlaskConical, Siren } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { FollowItem, HandLines } from '@/kit/follow';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const Urgent = ({ r }: { r: UrgentRow }) => (
    <li className={`rounded-2xl border-2 p-3.5 ${r.mine ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{r.patient}</b><p className="break-words">{r.test}, out for {r.minutes} min</p></div><Pill area="support" icon={CircleAlert}>{r.mine ? 'Yours now' : `With ${r.holder || 'nobody'}`}</Pill></div>
        <Button className={`mt-2.5 ${small}`} quiet={!r.mine} aria-label={`Read ${r.test} of ${r.patient} now`} onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Read it now</Button>{r.hands.length > 0 && <details className="mt-1"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Who had it</summary><HandLines hands={r.hands} /></details>}</li>
);
const Open = ({ t }: { t: OpenTest }) => { const s = { state: t.state, late: false }; return (
    <li className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0"><b className="font-head text-lg break-words">{t.patient}</b> <Pill area={sampleArea(s)}>{sampleSays(s)}</Pill><p className="text-mute break-words">{t.tests.join(', ')}, ordered {day(t.ordered)}, {t.days} {t.days === 1 ? 'day' : 'days'} ago</p></div><Button quiet className={small} aria-label={`Open ${t.tests.join(', ')} of ${t.patient}`} onClick={() => router.visit(`/centre/tests/samples/${t.id}`)}>Open</Button></li>
); };

const Report = ({ r }: { r: FreshReport }) => (
    <li className={`rounded-2xl p-3.5 ${r.call ? 'border-2 border-bad bg-[#fff5f6]' : 'border-[1.5px] border-line'}`}><b className="font-head text-lg break-words">{r.patient}</b><p className="break-words">{examWords(r)}. Signed by {r.by}, {agoWords(r.since)}</p><p className="mt-1.5 font-semibold break-words">{r.conclusion}</p>
        {r.call && <p className="mt-1.5">{r.mine ? <b>It stands with you now.</b> : r.holder ? <>With <b>{r.holder}</b></> : 'With nobody yet'}</p>}
        <Button className={`mt-2.5 ${small}`} quiet={!r.call} aria-label={`Read the report about ${r.patient}, ${examWords(r)}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)}>{r.call ? 'Read it now' : 'Read it'}</Button></li>
);

/** Who is asked about a result that cannot wait, in this order, after the person who ordered it. */
function Duty({ people, minutes }: { people: NonNullable<FollowPage['duty']>; minutes: number }) {
    const [on, setOn] = useState(people.filter((p) => p.on).map((p) => p.id));
    const by = new Map(people.map((p) => [p.id, p]));
    const move = (i: number, to: number) => setOn((x) => { const y = [...x]; [y[i], y[to]] = [y[to]!, y[i]!]; return y; });
    const same = on.join() === people.filter((p) => p.on).map((p) => p.id).join();
    return (
        <Card area="support" title="When a result cannot wait" note={`First the person who ordered it. After ${minutes} minutes without a yes, the next one`}>
            {on.length === 0 && <p className="mb-3">Nobody is chosen, so the doctors are asked by name, from A to Z.</p>}
            <ol className="grid gap-2">{on.map((id, i) => <li key={id} className="flex items-center justify-between gap-2 rounded-2xl border-[1.5px] border-line p-2.5 pl-3.5"><span className="min-w-0 break-words"><b>{i + 1}. {by.get(id)?.name}</b>{by.get(id)?.away && <span className="block text-mute">Away today, is left out</span>}</span><span className="flex shrink-0 gap-1.5"><Button quiet icon={ArrowUp} className={small} disabled={i === 0} aria-label={`${by.get(id)?.name} earlier`} onClick={() => move(i, i - 1)}>{''}</Button><Button quiet icon={ArrowDown} className={small} disabled={i === on.length - 1} aria-label={`${by.get(id)?.name} later`} onClick={() => move(i, i + 1)}>{''}</Button><Button quiet className={small} aria-label={`Leave out ${by.get(id)?.name}`} onClick={() => setOn(on.filter((x) => x !== id))}>Out</Button></span></li>)}</ol>
            {people.some((p) => !on.includes(p.id)) && <div role="group" aria-label="Add a doctor" className="mt-3 flex flex-wrap gap-2">{people.filter((p) => !on.includes(p.id)).map((p) => <Button key={p.id} quiet className={small} onClick={() => setOn([...on, p.id])}>+ {p.name}</Button>)}</div>}
            {!same && <Button className="mt-3" onClick={() => router.put('/centre/follow-ups/duty', { people: on }, { preserveScroll: true })}>Save this order</Button>}
        </Card>
    );
}

/** Everything that this person has to do for patients. */
export default function FollowUps({ page: p, ...frame }: CentreFrame & { page: FollowPage }) {
    const n = p.numbers;
    const reports = p.reports ?? [];
    const now = p.urgent.filter((u) => u.mine).length + reports.filter((r) => r.call && r.mine).length;
    const series = [{ name: 'In time', values: p.weeks.inTime }, { name: 'Late', values: p.weeks.late }];
    return (
        <CentreShell at="follow" title="Follow-up" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{now ? `${now} ${now === 1 ? 'result needs' : 'results need'} you now` : n.late + n.today ? `${n.late + n.today} to do today` : reports.length ? `${reports.length} ${reports.length === 1 ? 'report' : 'reports'} to read` : 'Nothing waits today'}</h2><p className="mt-1 text-lg">{n.late > 0 ? `${n.late} ${n.late === 1 ? 'thing is' : 'things are'} late. ` : ''}New ones come from your notes, your orders and the results that you show to patients.</p></section>
            <Tiles tiles={[{ area: 'support', icon: Clock, value: String(n.late), label: 'Late' }, { area: 'day', icon: Siren, value: String(n.today), label: 'Today' }, { area: 'centres', icon: CalendarDays, value: String(n.later), label: 'Later' }, { area: 'setup', icon: FlaskConical, value: String(n.tests), label: 'No result yet' }]} />
            {p.urgent.length > 0 && <Card area="support" title="Cannot wait" note="A result always stands with one person, by name" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{p.urgent.map((r) => <Urgent key={r.id} r={r} />)}</ul></Card>}
            {reports.length > 0 && <Card area={reports.some((r) => r.call) ? 'store' : 'control'} title="Reports about pictures" note="Signed by the radiologist, and not read yet" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{reports.map((r) => <Report key={r.id} r={r} />)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">{piles(p.rows, p.today).map((x) => <Card key={x.when} area={x.when === 'late' ? 'support' : x.when === 'today' ? 'day' : 'centres'} title={whenWords[x.when]}><ul className="grid gap-2.5">{x.rows.map((r) => <FollowItem key={r.id} r={r} people={p.people} today={p.today} />)}</ul></Card>)}
                    {p.rows.length === 0 && <Card title="Your list is empty"><p>In a note, tap “Do not forget”. A test that you want to repeat comes here by itself.</p></Card>}
                    {p.given.length > 0 && <Card title="Given to others" note="You wrote it down, a colleague does it"><ul className="grid gap-2.5">{p.given.map((r) => <FollowItem key={r.id} r={r} people={p.people} today={p.today} />)}</ul></Card>}</div>
                <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="Tests without a result" note="What you ordered in the last 90 days">{p.tests.length ? <ul className="grid gap-2.5">{p.tests.map((t) => <Open key={t.id} t={t} />)}</ul> : <p>Every test that you ordered has a result, or is on its way since today.</p>}</Card>
                    <ChartCard title="What you did" note="Last 8 weeks" first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="What you did" labels={p.weeks.labels} series={series} /></ChartCard>
                    {p.duty && <Duty key={p.duty.map((d) => `${d.id}${d.on}`).join()} people={p.duty} minutes={p.minutes} />}
                </div>
            </div>
        </CentreShell>
    );
}
