import { afterHead, afterLook, afterPayers, daysAgo, shown, type AfterBoard, type AfterRow, type Filter } from '@bwm/domain/after-care';
import { router } from '@inertiajs/react';
import { CalendarClock, CircleHelp, HandCoins, HeartPulse, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const columns = (word: string) => [
    { title: 'Patient', cell: (r: AfterRow) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Number {r.number}, left {daysAgo(r.days)}</span></span> },
    { title: 'Now', cell: (r: AfterRow) => <span className="grid justify-items-start gap-1"><Pill area={afterLook[r.state].area}>{afterLook[r.state].words}</Pill>{r.watch && <span className={r.watch.now ? 'font-semibold text-bad' : 'text-mute'}>{r.watch.now ? `Look again, since ${day(r.watch.on)}` : `Look again on ${day(r.watch.on)}`}</span>}</span> },
    { title: 'Who pays', cell: (r: AfterRow) => (r.payer ? afterPayers[r.payer].title : <span className="text-mute">Not chosen</span>) },
    { title: '', right: true, cell: (r: AfterRow) => <Button quiet className={small} aria-label={`${word} number ${r.number}, ${r.name}`} onClick={() => router.visit(`/centre/after-care/${r.id}`)}>{word}</Button> },
];

/** Everybody whose emergency is over and whose money is not. Nothing about an illness stands here. */
export default function AfterCare({ board: b, ...frame }: CentreFrame & { board: AfterBoard }) {
    const [only, setOnly] = useState<Filter>(b.can.bill ? 'mine' : 'team');
    const head = afterHead(b);
    const count = (f: Filter) => shown(b.open, f).length;
    const filters: [Filter, string][] = [...(b.can.bill ? [['mine', 'For the desk'] as [Filter, string]] : []), ['team', 'For the care team'], ['waits', 'Has to wait'], ['all', 'All']];
    const series = [{ name: 'Settled', values: b.weeks.settled }, { name: 'Not charged', values: b.weeks.off }, { name: 'Open', values: b.weeks.open }];
    const payers = b.payers.filter((p) => p.value > 0);
    return (
        <CentreShell at="afterCare" title="After care" frame={frame}>
            <p className="mb-4 flex items-start gap-3 rounded-2xl bg-[#e8ecff] p-3.5"><HeartPulse size={24} aria-hidden className="mt-0.5 shrink-0" /><span><b>Care first.</b> {b.here === 0 ? 'Nobody is' : b.here === 1 ? 'One person is' : `${b.here} people are`} in the emergency department now. The program stops every question about money for those who have a file.{b.unnamed > 0 && <b> {b.unnamed === 1 ? 'One of them has' : `${b.unnamed} of them have`} no file yet. The program cannot know who that is: ask nobody for money whose family or name you are not sure of.</b>}</span></p>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: ReceiptText, value: String(count('mine')), label: 'For the desk' }, { area: 'day', icon: HeartPulse, value: String(count('team')), label: 'For the care team' }, { area: 'support', icon: CircleHelp, value: String(b.open.filter((r) => !r.known).length), label: 'Without a name or file' }, { area: 'control', icon: CalendarClock, value: b.days === null ? 'None' : b.days === 0 ? 'Same day' : `${b.days} ${b.days === 1 ? 'day' : 'days'}`, label: 'From leaving to the bill', note: 'The middle of 30 days' }]} />
            <Card area="centres" title="Not finished" note="Days that have come first, then who has waited longest" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{filters.map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{t} ({count(k)})</button>)}</div>
                <List rows={shown(b.open, only)} id={(r) => r.id} caption="Not finished" empty="Nobody here. Good." columns={columns('Open')} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="By the week of leaving" note="8 weeks. Settled is a bill, or paid from outside" first="Week" labels={b.weeks.labels} series={series}><ColumnChart label="By the week of leaving" labels={b.weeks.labels} series={series} /></ChartCard>
                <Card area="money" title="Who pays" note="Patients of the last 30 days">{payers.length ? <BarList rows={payers} /> : <p>Nobody has chosen yet.</p>}</Card>
            </div>
            <Card area="money" title="Finished" note="30 days" className="mt-4"><List rows={b.done} id={(r) => r.id} caption="Finished" empty="Nobody yet." columns={columns('Look at')} /></Card>
            <p className="mt-4 flex items-start gap-2 text-mute"><HandCoins size={20} aria-hidden className="mt-0.5 shrink-0" />The program knows no last day of a fund or a medical aid. You type the day on which somebody looks again.</p>
        </CentreShell>
    );
}
