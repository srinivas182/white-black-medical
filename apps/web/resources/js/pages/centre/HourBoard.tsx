import { everyWords, hourHead, hourOrder, type HourBoard as Board } from '@bwm/domain/close-care';
import { router } from '@inertiajs/react';
import { BedDouble, Clock4, HandHeart, Pencil, TriangleAlert } from 'lucide-react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** Everybody who is written by the hour. */
export default function HourBoard({ board: b, ...frame }: CentreFrame & { board: Board }) {
    const { stale } = useLive('board', b, 60);
    const head = hourHead(b);
    const series = [{ name: 'Written', values: b.chart.done }, { name: 'No line', values: b.chart.none }];
    return (
        <CentreShell at="beds" title="By the hour" frame={frame}>
            <BedTabs at="hours" can={{ ask: false, setup: false }} shift={frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} />
            <section data-area={head.state === 'look' ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></section>
            <Tiles tiles={[{ area: 'centres', icon: BedDouble, value: String(b.rows.length), label: 'By the hour' }, { area: 'day', icon: Clock4, value: String(b.rows.filter((r) => r.due).length), label: 'Open now' }, { area: 'store', icon: TriangleAlert, value: String(b.rows.reduce((n, r) => n + r.missing, 0)), label: 'Without a line', note: 'In 12 hours' }, { area: 'control', icon: HandHeart, value: b.lastDays ? String(b.waits) : 'Off', label: 'Decisions to agree', note: 'By a second doctor' }]} />
            <Card title="People" note="Whoever has the most hours without a line stands first" className="mt-4"><List rows={hourOrder(b.rows)} id={(r) => r.id} caption="People by the hour" empty="Nobody. Open a person on the ward, and choose By the hour." columns={[
                { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.place ?? 'No bed'}</span></span> },
                { title: 'Sheet', cell: (r) => <span className="break-words">{r.sheet}<span className="block text-mute">{everyWords[String(r.every)]}</span></span> },
                { title: 'Last line', cell: (r) => r.last ? <b>{r.last.slice(11)}<span className="block font-normal text-mute">{day(r.last.slice(0, 10))}</span></b> : 'None yet' },
                { title: 'Now', cell: (r) => r.missing > 0 ? <Pill area="store">{r.missing} without a line</Pill> : r.due ? <Pill area="day">Open now</Pill> : <Pill area="money">Written</Pill> },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/hours`)}>Open</Button> }]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="Lines in 12 hours" note="All of these people together. It says nothing about one nurse" first="Hour" labels={b.chart.labels} series={series}><ColumnChart label="Lines for each hour" labels={b.chart.labels} series={series} /></ChartCard>
                <div className="grid gap-4"><Card area="setup" title="Sheets of your hospital"><p className="mb-3">{b.sheets === 0 ? 'None is signed yet.' : b.sheets === 1 ? 'One sheet can be used.' : `${b.sheets} sheets can be used.`}</p><Button quiet icon={Pencil} onClick={() => router.visit('/centre/beds/hours/sheets')}>Open the sheets</Button></Card><NotTheAlarm /></div></div>
        </CentreShell>
    );
}
