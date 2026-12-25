import { waited, type HelpLine } from '@bwm/domain/help';
import { router } from '@inertiajs/react';
import { Eye, Hourglass, Inbox, Siren, Timer } from 'lucide-react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HelpPill } from '@/kit/help';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

interface Props extends HqFrame {
    all: boolean; requests: (HelpLine & { name: string; from: string })[]; topics: { name: string; value: number }[]; days: { labels: string[]; values: number[] };
    numbers: { open: number; urgent: number; oldest: number | null; speed: number | null; looks: number };
}

export default function Help({ all, requests, topics, days, numbers: n, ...frame }: Props) {
    const first = all ? undefined : requests[0];
    return (
        <HqShell at="help" title="Help" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.open === 0 ? 'Everybody has an answer' : `${n.open} ${n.open === 1 ? 'person waits' : 'people wait'} for you`}</h2><p className="mt-1 text-lg">{n.oldest === null ? 'New questions show here by themselves when you open the page.' : `The longest wait is ${waited(n.oldest)}. Who cannot work comes first.`}</p></div>
                {first && <Button icon={Inbox} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/hq/help/${first.id}`)}>Open the first one</Button>}
            </section>
            <Tiles tiles={[
                { area: 'support', icon: Inbox, value: String(n.open), label: 'Waiting', note: 'For an answer of HQ' },
                { area: 'store', icon: Siren, value: String(n.urgent), label: 'Cannot work', note: 'They come first' },
                { area: 'money', icon: Timer, value: n.speed === null ? 'None yet' : waited(n.speed).replace('under', 'Under'), label: 'First answer after', note: 'The middle of 30 days' },
                { area: 'control', icon: Eye, value: String(n.looks), label: 'Open looks', note: 'Into a centre, with its yes' },
            ]} />
            <Card className="mt-4" title={all ? 'All questions' : 'Waiting for an answer'} action={<Button quiet className="!min-h-11" onClick={() => router.visit(all ? '/hq/help' : '/hq/help?all=1')}>{all ? 'Only waiting' : 'Show all'}</Button>}>
                <List rows={requests} id={(r) => r.id} caption="Questions" empty="Nobody waits." columns={[
                    { title: 'From', cell: (r) => <span><b>{r.from}</b><span className="block text-mute">{r.name}</span></span> },
                    { title: 'About', cell: (r) => <span>{r.topic}<span className="block text-mute">Number {r.number}, {r.at}</span></span> },
                    { title: 'State', cell: (r) => <HelpPill r={r} /> },
                    { title: 'Waits', cell: (r) => (r.waiting === null ? 'No' : <span className="inline-flex items-center gap-1.5 whitespace-nowrap"><Hourglass size={16} aria-hidden />{waited(r.waiting)}</span>), right: true },
                    { title: '', cell: (r) => <Button quiet className="!min-h-11" aria-label={`Open question ${r.number}`} onClick={() => router.visit(`/hq/help/${r.id}`)}>Open</Button>, right: true },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="New questions" note="The last 14 days" labels={days.labels} series={[{ name: 'Questions', values: days.values }]}><ColumnChart labels={days.labels} series={[{ name: 'Questions', values: days.values }]} label="New questions per day" /></ChartCard>
                <Card title="What people ask about" note="The last 30 days. A topic that grows needs a better screen.">{topics.length ? <BarList rows={topics} /> : <p>No questions yet.</p>}</Card>
            </div>
        </HqShell>
    );
}
