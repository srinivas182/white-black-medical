import { shiftHead, shiftOrder, wantsDoctor, whenOf, whenWords, type ShiftBoard, type When } from '@bwm/domain/ward-nurse';
import { offeredTo, toHandOver } from '@bwm/domain/ward-ease';
import { router } from '@inertiajs/react';
import { Activity, AlarmClock, CircleCheck, Clock4, PhoneCall, Repeat2, UserRoundX, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { HandOverAll, Offered, ScorePill, TaskCard } from '@/kit/shift';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const area: Record<When, 'store' | 'day' | 'centres' | 'setup'> = { late: 'store', now: 'day', next: 'centres', none: 'setup' };

/** The list of the shift: late, now, later. */
export default function WardShift({ shift: b, ...frame }: CentreFrame & { shift: ShiftBoard }) {
    const ease = frame.new.includes('ward-ease');
    const [over, setOver] = useState(false);
    const { stale } = useLive('shift', b, 30, !over);
    const offered = offeredTo(b.people, b.me);
    const mine = b.people.filter((p) => p.nurse?.id === b.me || p.offered?.id === b.me);
    const [who, setWho] = useState<'mine' | 'all'>(mine.length ? 'mine' : 'all');
    const [ward, setWard] = useState('');
    const wards = [...new Set(b.people.map((p) => p.ward).filter(Boolean))].sort();
    const people = (who === 'mine' ? mine : b.people).filter((p) => ward === '' || p.ward === ward);
    const by = new Map(people.map((p) => [p.id, p]));
    const tasks = b.tasks.filter((t) => by.has(t.stay));
    const head = shiftHead({ people, tasks, me: b.me });
    const call = people.find((p) => wantsDoctor(p.score));
    const of = (w: When) => tasks.filter((t) => whenOf(t) === w);
    const alone = people.filter((p) => p.nurse === null);
    const series = [{ name: 'In time', values: b.chart.inTime }, { name: 'Late', values: b.chart.late }, { name: 'Without an hour', values: b.chart.none }];
    const rows = shiftOrder(people, b.me);
    return (
        <CentreShell at="beds" title="Tasks by the hour" frame={frame}>
            <BedTabs at="shift" medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} can={{ ask: false, setup: false }} shift day={!!frame.can.patientDay && frame.new.includes('hospital-day')} round={!!frame.can.round && frame.new.includes('ward-round')} paper={!!frame.can.wardPaper && frame.new.includes('ward-paper')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></div>
                {call && <Button icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/stays/${call.id}/chart?call=1`)}>Call a doctor</Button>}
            </section>
            {ease && offered.length > 0 && <Card area="support" title={offered.length === 1 ? 'One person is offered to you' : `${offered.length} people are offered to you`} note="Read the words, then take over one by one" className="mt-4"><Offered people={offered} /></Card>}
            {ease && over && <Card area="support" title="Hand over at the end of the shift" note="Everybody stays with you until your colleague takes them" className="mt-4"><HandOverAll people={b.people} me={b.me} team={b.team} onDone={() => setOver(false)} /></Card>}
            <Tiles tiles={[
                { area: 'store', icon: AlarmClock, value: String(of('late').length), label: 'Late' }, { area: 'day', icon: Clock4, value: String(of('now').length), label: 'Now', note: 'Within the next hour' },
                { area: 'centres', icon: UserRoundX, value: String(alone.length), label: 'Without a nurse', note: `of ${people.length} ${people.length === 1 ? 'person' : 'people'}` }, { area: 'money', icon: CircleCheck, value: String(b.done), label: 'Done', note: 'All of the ward, 12 hours' },
            ]} />
            <div className="mt-4 grid gap-3"><Chips label="Whose tasks?" options={[['mine', `My people (${mine.length})`], ['all', `Everybody (${b.people.length})`]] as ['mine' | 'all', string][]} value={who} onPick={setWho} />{wards.length > 1 && <Chips label="Which ward?" options={[['', 'Each ward'], ...wards.map((w) => [w, w] as [string, string])]} value={ward} onPick={setWard} />}</div>
            {ease && !over && b.team.length > 0 && toHandOver(b.people, b.me).length > 0 && <Button quiet icon={Repeat2} className="mt-3 max-sm:w-full" onClick={() => { setOver(true); window.scrollTo(0, 0); }}>Hand over my people</Button>}
            {who === 'mine' && mine.length === 0 && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>You look after nobody yet.</b> Open a person below, and take over.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">{(['late', 'now'] as When[]).map((w) => <Card key={w} area={area[w]} title={whenWords[w].title} note={whenWords[w].note}>
                    {of(w).length === 0 ? <p>{whenWords[w].empty}</p> : <ul className="grid gap-3">{of(w).map((t) => { const p = by.get(t.stay)!; return <TaskCard key={t.id} t={t} stay={t.stay} name={p.name} place={p.place} score={p.score} now={b.now} today={b.now.slice(0, 10)} />; })}</ul>}</Card>)}</div>
                <div className="grid gap-4">{(['next', 'none'] as When[]).map((w) => { const all = of(w); return <Card key={w} area={area[w]} title={whenWords[w].title} note={whenWords[w].note}>
                    {all.length === 0 ? <p>{whenWords[w].empty}</p> : <><ul className="grid gap-3">{all.slice(0, 5).map((t) => { const p = by.get(t.stay)!; return <TaskCard key={t.id} t={t} stay={t.stay} name={p.name} place={p.place} score={p.score} now={b.now} today={b.now.slice(0, 10)} />; })}</ul>
                        {all.length > 5 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{all.length - 5} more</summary><ul className="grid gap-3">{all.slice(5).map((t) => { const p = by.get(t.stay)!; return <TaskCard key={t.id} t={t} stay={t.stay} name={p.name} place={p.place} score={p.score} now={b.now} today={b.now.slice(0, 10)} />; })}</ul></details>}</>}</Card>; })}</div>
            </div>
            <Card area="centres" title="People" note="Whoever needs a doctor comes first, then whoever has no nurse" className="mt-4">
                <List rows={rows} id={(p) => p.id} caption="People of this shift" empty="Nobody here." columns={[
                    { title: 'Patient', cell: (p) => <span><b className="font-head text-lg break-words">{p.name}</b><span className="block text-mute">{p.place ?? 'No bed'}</span></span> },
                    { title: 'Nurse', cell: (p) => p.offered?.id === b.me ? <b>Offered to you by {p.offered.by}</b> : p.nurse === null ? <Pill area="store" icon={UserRoundX}>Nobody</Pill> : p.nurse.id === b.me ? 'You' : p.nurse.name },
                    { title: 'Score', cell: (p) => p.score ? <span className="grid justify-items-end gap-1 sm:justify-items-start"><ScorePill score={p.score} />{p.score.high && <span className="text-mute">{p.score.called ? 'A doctor was called' : p.score.words}</span>}</span> : <span className="text-mute">{b.rules ? 'None yet' : 'Not signed'}</span> },
                    { title: '', right: true, cell: (p) => <Button quiet className={small} aria-label={`Open the chart of ${p.name}`} onClick={() => router.visit(`/centre/stays/${p.id}/chart`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 flex items-center gap-2 text-mute"><UsersRound size={20} aria-hidden />{b.elsewhere === 1 ? 'One person lies' : `${b.elsewhere} people lie`} on other wards. You work here now.</p>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Done each hour" note="The last 12 hours, all of the ward" first="Hour" labels={b.chart.labels} series={series}><ColumnChart label="Tasks done each hour" labels={b.chart.labels} series={series} /></ChartCard>
                <Card area="setup" title="Warning score" note="Written by your hospital, signed by its clinical lead. We have no numbers"><p className="mb-3">{b.rules ? 'A signed score is in use. It helps to notice. It does not decide.' : 'Nothing is signed yet. So no page shows a score, and nothing gets a colour from a measurement.'}</p><Button quiet icon={Activity} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/scores')}>{b.rules ? 'Read the score' : 'Open the scores'}</Button></Card>
            </div>
        </CentreShell>
    );
}
