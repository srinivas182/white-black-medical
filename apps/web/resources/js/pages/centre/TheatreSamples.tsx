import type { SamplesPage } from '@bwm/domain/theatre-count';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, TestTubes, Truck } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { SampleLine } from '@/kit/count';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

/** Every sample that no laboratory has yet, oldest first. */
export default function TheatreSamples({ page: p, ...frame }: CentreFrame & { page: SamplesPage }) {
    const late = p.open.filter((s) => s.late).length;
    const series = [{ name: 'The laboratory has it', values: p.chart.here }, { name: 'Not yet', values: p.chart.open }];
    return (
        <CentreShell at="theatre" title="Samples" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button></div>
            <section data-area={late ? 'store' : p.open.length ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{late ? (late === 1 ? 'One sample is missing for more than a day' : `${late} samples are missing for more than a day`) : p.open.length === 0 ? 'Every sample has arrived' : p.open.length === 1 ? 'One sample has not arrived yet' : `${p.open.length} samples have not arrived yet`}</h2><p className="mt-1 text-lg">{p.open.length ? 'Call the laboratory, or whoever took it. It stays here until somebody says that it arrived.' : 'Nobody waits for something that is lost.'}</p></section>
            <Tiles tiles={[{ area: 'day', icon: TestTubes, value: String(p.open.filter((s) => !s.gone).length), label: 'Still in the theatre' }, { area: 'support', icon: Truck, value: String(p.open.filter((s) => s.gone).length), label: 'On the way' }, { area: 'store', icon: CircleAlert, value: String(late), label: 'More than a day' }, { area: 'money', icon: Check, value: String(p.chart.here.reduce((n, x) => n + x, 0)), label: 'Arrived', note: '14 days' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><Card title="Not arrived" note="The oldest one stands first">{p.open.length ? <ul className="grid gap-3">{p.open.map((s) => <SampleLine key={s.id} s={s} may={p.may} change={false} named />)}</ul> : <p>None. Good.</p>}</Card>
                <div className="grid min-w-0 gap-4"><ChartCard title="Samples of each day" note="Last 14 days" labels={p.chart.labels} series={series}><ColumnChart label="Samples of each day" labels={p.chart.labels} series={series} /></ChartCard><Card title="Arrived" note="The last 20">{p.done.length ? <ul className="grid gap-3">{p.done.map((s) => <SampleLine key={s.id} s={s} may={false} change={false} named />)}</ul> : <p>None yet.</p>}</Card></div></div>
        </CentreShell>
    );
}
