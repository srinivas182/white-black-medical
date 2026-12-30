import { plain } from '@bwm/domain/place';
import { shortName } from '@bwm/domain/reports';
import { router } from '@inertiajs/react';
import { BedDouble, Building2, CalendarX, Clock, EyeOff, ShieldCheck, Stethoscope } from 'lucide-react';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Card, IconBox } from '@/kit/ui';

interface Month { name: string; centres: number; visits: number; missed: number | null; wait: number | null }
interface Part { name: string; visits: number | null; missed: number | null; wait: number | null }
interface Props extends HqFrame { trends: { taking: number; all: number; least: number; safe: number; round: number; most: number; last: { month: string; centres: number; people: number; visits: number; missed: number | null; wait: number | null } | null; months: Month[]; ages: Part[]; weekdays: Part[] } }
const big = (n: number) => plain(n);

/** One card with the groups of a cut. Closed groups are named, never drawn as nothing. */
function Groups({ title, note, first, rows }: { title: string; note: string; first: string; rows: Part[] }) {
    const open = rows.filter((r) => r.visits !== null);
    const shut = rows.filter((r) => r.visits === null);
    if (open.length === 0) return <Card title={title} note={note}><p>Not enough centres in any group yet.</p></Card>;
    return <div><ChartCard title={title} note={note} first={first} labels={open.map((r) => r.name)} series={[{ name: 'Visits', values: open.map((r) => r.visits ?? 0) }]} format={big}><ColumnChart label={title} labels={open.map((r) => r.name)} series={[{ name: 'Visits', values: open.map((r) => r.visits ?? 0) }]} format={big} /></ChartCard>{shut.length > 0 && <p className="mt-2 flex items-start gap-2 rounded-2xl bg-k-tint p-3"><EyeOff size={20} aria-hidden className="mt-0.5 shrink-0" />Too few centres to show: {shut.map((r) => r.name).join(', ')}.</p>}</div>;
}

export default function Trends({ trends: t, ...frame }: Props) {
    const l = t.last;
    const labels = t.months.map((m) => m.name.slice(0, 3));
    return (
        <HqShell at="trends" title="Trends" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{l ? `${l.month}: ${l.centres} centres together` : 'No month yet'}</h2><p className="mt-1 text-lg">{l ? 'Only sums over many centres. No centre, no patient and no name can be found here.' : `The first month shows when ${t.least} centres took part for a whole month.`}</p></div>
            </section>
            <button type="button" onClick={() => router.visit('/hq/trends/hospitals')} className="mt-4 flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><IconBox icon={BedDouble} area="centres" /><span><b className="block font-head text-lg">Hospitals together</b><span className="block text-mute">Beds, waits and infections</span></span></button>
            <Tiles tiles={[
                { area: 'centres', icon: Building2, value: `${t.taking} of ${t.all}`, label: 'Centres take part', note: 'Their owner said yes' },
                { area: 'support', icon: Stethoscope, value: l ? big(l.visits) : 'None', label: 'Visits', note: l ? `${big(l.people)} patients` : undefined },
                { area: 'store', icon: CalendarX, value: l?.missed == null ? 'None' : `${l.missed}%`, label: 'Did not come' },
                { area: 'day', icon: Clock, value: l?.wait == null ? 'None' : `${l.wait} min`, label: 'Waiting time' },
            ]} />
            {l && <>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <ChartCard title="Did not come" note="Of all visits, in percent" first="Month" labels={labels} series={[{ name: 'Did not come', values: t.months.map((m) => m.missed ?? 0) }]} format={(v) => `${v}%`}><LineChart label="Share that did not come per month" labels={labels} series={[{ name: 'Did not come', values: t.months.map((m) => m.missed ?? 0) }]} format={(v) => `${v}%`} /></ChartCard>
                    <ChartCard title="Waiting time" note="Minutes, on average" first="Month" labels={labels} series={[{ name: 'Minutes', values: t.months.map((m) => m.wait ?? 0) }]}><LineChart label="Waiting time per month" labels={labels} series={[{ name: 'Minutes', values: t.months.map((m) => m.wait ?? 0) }]} /></ChartCard>
                    <Groups title="Visits by age" note={l.month} first="Age" rows={t.ages.map((r) => ({ ...r, name: shortName(r.name, 'age') }))} />
                    <Groups title="Visits by day" note={l.month} first="Day" rows={t.weekdays.map((r) => ({ ...r, name: r.name.slice(0, 3) }))} />
                </div>
                <Card className="mt-4" title="Month by month" note="More visits can also mean that more centres take part"><List rows={[...t.months].reverse()} id={(m) => m.name} caption="Months" empty="Nothing yet." columns={[
                    { title: 'Month', cell: (m) => <b className="font-head text-lg">{m.name}</b> }, { title: 'Centres', right: true, cell: (m) => m.centres }, { title: 'Visits', right: true, cell: (m) => big(m.visits) }, { title: 'Did not come', right: true, cell: (m) => (m.missed === null ? 'None' : `${m.missed}%`) }, { title: 'Waiting time', right: true, cell: (m) => (m.wait === null ? 'None' : `${m.wait} min`) },
                ]} /></Card>
            </>}
            <Card className="mt-4" title="How we keep centres and patients safe"><div className="flex gap-3"><IconBox icon={ShieldCheck} area="money" /><ul className="grid min-w-0 gap-1.5"><li>A group under {t.safe} patients never leaves its centre.</li><li>A number needs {t.least} centres, and none of them may be more than {t.most}% of it.</li><li>All numbers are rounded to {t.round}.</li><li>The numbers of a single centre are deleted when the month is added up.</li></ul></div></Card>
        </HqShell>
    );
}
