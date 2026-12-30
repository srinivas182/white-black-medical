import type { Area } from '@bwm/design';
import { reportPath, type ReadyReport, type ReportAnswer, type SavedReport } from '@bwm/domain/reports';
import { router } from '@inertiajs/react';
import { BedDouble, Bell, Blocks, CalendarX, ChartColumn, Clock, FileChartColumn, HeartPulse, Stethoscope, Users, UsersRound } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { ReportChart, say } from '@/kit/reports';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

interface Pair { now: number | null; before: number | null }
interface Props extends CentreFrame {
    ready: ReadyReport[]; saved: SavedReport[]; month: string; numbers: Record<'people' | 'visits' | 'missed' | 'wait', Pair>; weekdays: ReportAnswer; safe: number;
    counted: { yes: boolean; since: string | null; may: boolean; others: { month: string; missed: number | null; wait: number | null } | null };
}
const every = { never: null, week: 'Every Monday', month: 'Each month' };

export default function Reports({ ready, saved, month, numbers: n, weekdays, safe, counted, ...frame }: Props) {
    const open = (r: ReadyReport) => router.visit(reportPath({ measure: r.measure, split: r.split, period: r.period, filters: {} }));
    const before = (p: Pair, unit: 'count' | 'percent' | 'minutes') => `Month before: ${say(p.before, unit).toLowerCase()}`;
    const others = counted.others;
    return (
        <CentreShell at="reports" title="Reports" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">How is your centre doing?</h2><p className="mt-1 text-lg">Tap a question, or build your own. No names, and no group under {safe} patients.</p></div>
                <Button icon={Blocks} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/reports/show?build=1')}>Build your own</Button>
            </section>
            {frame.new.includes('hospital-reports') && <button type="button" onClick={() => router.visit('/centre/hospital-report')} className="mt-4 flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><IconBox icon={BedDouble} area="centres" /><span><b className="block font-head text-lg">Beds, waits and infections</b><span className="block text-mute">Ward by ward, without names</span></span></button>}
            <Tiles tiles={[
                { area: 'support', icon: Users, value: say(n.people.now, 'count'), label: 'Patients seen', note: before(n.people, 'count') },
                { area: 'centres', icon: Stethoscope, value: say(n.visits.now, 'count'), label: 'Visits', note: before(n.visits, 'count') },
                { area: 'store', icon: CalendarX, value: say(n.missed.now, 'percent'), label: 'Did not come', note: before(n.missed, 'percent') },
                { area: 'day', icon: Clock, value: say(n.wait.now, 'minutes'), label: 'Waiting time', note: before(n.wait, 'minutes') },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                <Card title="Ready reports" note={`${ready.length} questions that every centre asks`}>
                    <ul className="grid gap-2.5 sm:grid-cols-2">{ready.map((r) => <li key={r.key}><button type="button" data-area={r.area as Area} onClick={() => open(r)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><IconBox icon={ChartColumn} /><span className="min-w-0"><b className="block font-head text-lg">{r.title}</b><span className="block text-mute">{r.about}</span></span></button></li>)}</ul>
                </Card>
                <div className="grid gap-4">
                    <Card title="Saved reports" note="Yours, and those that are shared with your role">
                        {saved.length === 0 ? <p className="rounded-2xl bg-k-tint p-4">None yet. Open a report and tap Save.</p> : <ul className="grid gap-2.5">{saved.map((r) => <li key={r.id}><button type="button" aria-label={`Open ${r.name}`} onClick={() => router.visit(`/centre/reports/show?id=${r.id}`)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><IconBox icon={FileChartColumn} /><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.about}</span><span className="mt-1.5 flex flex-wrap gap-1.5"><Pill area="support" icon={UsersRound}>{r.by === 'You' ? 'Yours' : `From ${r.by}`}</Pill>{every[r.every] && <Pill area="day" icon={Bell}>{every[r.every]}</Pill>}</span></span></button></li>)}</ul>}
                    </Card>
                    <ReportChart a={weekdays} title={`Visits in ${month}`} />
                </div>
            </div>
            <Card className="mt-4" title="Learn from other centres" note={counted.yes ? `You take part since ${day(counted.since!)}` : 'Your centre does not take part'}>
                <div className="flex flex-wrap items-center gap-4">
                    <span className="max-sm:hidden"><IconBox icon={HeartPulse} area="money" /></span>
                    <div className="min-w-60 flex-1">
                        {others && <p className="mb-2 text-lg"><b>All centres together, {others.month}:</b> {others.missed === null ? '' : `${others.missed}% did not come. `}{others.wait === null ? '' : `The wait was ${others.wait} minutes.`}</p>}
                        <p>{counted.yes ? 'Each month HQ gets numbers of your centre: visits, who did not come, waiting time, by age and day of the week. No name and no file. They are added to those of other centres, and then deleted.' : 'If the owner says yes, HQ adds a few numbers of your centre to those of other centres: visits, who did not come and waiting time, by age and day of the week. No name and no file. In return you see how all centres do.'}</p>
                    </div>
                    {counted.may ? <Button quiet={counted.yes} className="max-sm:w-full" onClick={() => router.post('/centre/reports/count', { yes: !counted.yes }, { preserveScroll: true })}>{counted.yes ? 'Stop taking part' : 'Take part'}</Button> : <p className="text-mute">Only the owner can change this.</p>}
                </div>
            </Card>
        </CentreShell>
    );
}
