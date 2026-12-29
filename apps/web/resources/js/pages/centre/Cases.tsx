import { caseHead, givenLook, needsAsking, type CaseBoard, type CaseRow } from '@bwm/domain/stay-cases';
import { router } from '@inertiajs/react';
import { CalendarX, Coins, HelpCircle, Hourglass } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Card, Button, Pill } from '@/kit/ui';

type Show = 'todo' | 'all' | 'asked' | 'costs';

/** Whose days run out, who waits for an answer, and who has not heard what it costs. */
export default function Cases({ board: b, ...frame }: CentreFrame & { board: CaseBoard }) {
    const todo = b.rows.filter(needsAsking);
    const [show, setShow] = useState<Show>(todo.length ? 'todo' : 'all');
    const head = caseHead(b.rows);
    const asked = b.rows.filter((r) => r.asked);
    const longest = asked.length ? Math.max(...asked.map((r) => r.asked!.days)) : null;
    const untold = b.rows.filter((r) => !r.told);
    const rows = show === 'todo' ? todo : show === 'asked' ? asked : show === 'costs' ? untold : b.rows;
    const series = [{ name: 'People whose days end', values: b.chart.ends }];
    return (
        <CentreShell at="beds" title="Days and costs" frame={frame}>
            <BedTabs at="cases" can={{ ask: false, setup: b.can.setup }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text} Nobody goes home because of an answer: that is for the doctors.</p></section>
            <Tiles tiles={[
                { area: 'store', icon: CalendarX, value: String(b.rows.filter((r) => r.given.state === 'over' || r.given.state === 'today').length), label: 'Days are over, or end today' },
                { area: 'day', icon: HelpCircle, value: String(b.rows.filter((r) => r.given.state === 'none' || r.given.state === 'no').length), label: 'No yes of the medical aid' },
                { area: 'centres', icon: Hourglass, value: String(asked.length), label: 'Wait for an answer', note: longest === null ? undefined : longest === 0 ? 'Asked today' : longest === 1 ? 'Longest since yesterday' : `Longest ${longest} days` },
                { area: 'money', icon: Coins, value: b.costs ? String(untold.length) : 'Off', label: 'Have not heard the costs' },
            ]} />
            <Card title="People who are here" className="mt-4">
                <div className="mb-3"><Chips label="Show" options={[['todo', 'To do'], ['all', 'All'], ['asked', 'Waits for an answer'], ...(b.costs ? [['costs', 'Costs not told']] : [])] as [Show, string][]} value={show} onPick={setShow} /></div>
                <List rows={rows} id={(r) => r.id} caption="People who are here" empty={show === 'todo' ? 'Nothing to do now. Well done.' : 'Nobody.'} columns={[
                    { title: 'Patient', cell: (r: CaseRow) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.place ?? 'No bed'}, day {r.day}</span></span> },
                    { title: 'Medical aid', cell: (r) => <span><Pill area={givenLook(r.given).area}>{givenLook(r.given).words}</Pill><span className="block break-words text-mute">{r.aid}{r.given.until && `${r.aid ? ', ' : ''}until ${day(r.given.until)}`}</span></span> },
                    { title: 'What goes on', cell: (r) => <span className="flex flex-wrap gap-1.5 max-sm:justify-end">{r.asked && <Pill area="centres">Asked {r.asked.days === 0 ? 'today' : r.asked.days === 1 ? 'yesterday' : `${r.asked.days} days ago`}</Pill>}{r.next && <Pill area={r.next.due ? 'store' : 'support'}>{r.next.due ? 'Next step is due' : 'After a no'}</Pill>}{r.ready && <Pill area="support">May go</Pill>}{!r.ready && r.likely && <Pill area="control">Home about {day(r.likely)}</Pill>}{b.costs && !r.told && <Pill area="day">Costs not told</Pill>}</span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the case of ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/case`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more on other wards. You work here now.</p>}
            </Card>
            <ChartCard title="When days end" note="Over, and the next 7 days" className="mt-4" labels={b.chart.labels} series={series}><ColumnChart label="People whose days end" labels={b.chart.labels} series={series} /></ChartCard>
        </CentreShell>
    );
}
