import { long, type TogetherPage } from '@bwm/domain/hospital-reports';
import { router } from '@inertiajs/react';
import { ArrowLeft, BedDouble, Building2, Clock, Moon, ShieldCheck } from 'lucide-react';
import { ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox } from '@/kit/ui';

/** Many hospitals together. There is no way from here into one of them. */
export default function HospitalTrends({ trends: t, ...frame }: HqFrame & { trends: TogetherPage }) {
    const l = t.months.at(-1);
    const line = (k: 'beds' | 'bed') => { const on = t.months.filter((m) => m[k] !== null); return { labels: on.map((m) => m.month.slice(0, 3)), series: [{ name: k === 'beds' ? 'Percent' : 'Minutes', values: on.map((m) => m[k]!) }] }; };
    const [beds, bed] = [line('beds'), line('bed')];
    const none = <span className="text-mute">Too few</span>;
    return (
        <HqShell at="trends" title="Hospitals together" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/trends')}>All trends</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{l ? `${l.month}: ${l.hospitals} hospitals together` : 'No month yet'}</h2><p className="mt-1 text-lg">{l ? 'Only sums. No hospital, no ward, no patient and no name can be found here.' : `The first month shows when ${t.least} hospitals took part for a whole month.`}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: String(t.taking), label: 'Hospitals take part', note: 'Their owner said yes' }, { area: 'money', icon: BedDouble, value: l?.beds == null ? 'None' : `${l.beds}%`, label: 'Beds in use' }, { area: 'day', icon: Clock, value: l?.bed == null ? 'None' : long(l.bed), label: 'Wait for a bed' }, { area: 'support', icon: Moon, value: l?.stay == null ? 'None' : `${l.stay}`, label: 'Nights of a stay' }]} />
            {l && <>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    {beds.labels.length > 1 && <ChartCard title="Beds in use" note="Percent of the beds that could be used" first="Month" labels={beds.labels} series={beds.series} format={(v) => `${v}%`}><LineChart label="Beds in use, per month" {...beds} format={(v) => `${v}%`} /></ChartCard>}
                    {bed.labels.length > 1 && <ChartCard title="Wait for a bed" note="Minutes. The middle of each hospital, then all together" first="Month" labels={bed.labels} series={bed.series}><LineChart label="Wait for a bed, per month" {...bed} /></ChartCard>}
                </div>
                <Card area="day" className="mt-4" title="Read this first" note="A change can come from other people in the beds, or from other hospitals that take part"><p>In {l.month}, {l.unplanned === null ? 'nobody knows how many' : `${l.unplanned}%`} came without a plan, and {l.older === null ? 'nobody knows how many' : `${l.older}%`} were over 65.</p><p className="mt-1.5">{l.few === null ? 'Infections: too few hospitals write them down.' : `Infections: ${l.few} of ${l.writes} hospitals wrote down fewer than ten in 12 months. Fewer can also mean that somebody does not write them down.`}</p></Card>
                <Card className="mt-4" title="Month by month"><List rows={[...t.months].reverse()} id={(m) => m.month} caption="Months" empty="Nothing yet." columns={[
                    { title: 'Month', cell: (m) => <b className="font-head text-lg">{m.month}</b> }, { title: 'Hospitals', right: true, cell: (m) => m.hospitals }, { title: 'Beds in use', right: true, cell: (m) => (m.beds === null ? none : `${m.beds}%`) }, { title: 'Wait for a bed', right: true, cell: (m) => (m.bed === null ? none : long(m.bed)) }, { title: 'Stay, nights', right: true, cell: (m) => m.stay ?? none }, { title: 'Without a plan', right: true, cell: (m) => (m.unplanned === null ? none : `${m.unplanned}%`) }, { title: 'Over 65', right: true, cell: (m) => (m.older === null ? none : `${m.older}%`) },
                ]} />{t.shut > 0 && <p className="mt-3">{t.shut === 1 ? '1 month is' : `${t.shut} months are`} closed: too few hospitals, or one was most of it.</p>}</Card>
            </>}
            <Card className="mt-4" title="How we keep hospitals and patients safe"><div className="flex gap-3"><IconBox icon={ShieldCheck} area="money" /><ul className="grid min-w-0 gap-1.5"><li>A hospital with fewer than {t.safe} patients in a month sends nothing.</li><li>One to nine people leave a hospital only as “some”.</li><li>A number needs {t.least} hospitals, and none of them may be more than {t.most}% of it.</li><li>All sums are rounded to {t.round}.</li><li>The numbers of a single hospital are deleted when the month is added up.</li></ul></div></Card>
        </HqShell>
    );
}
