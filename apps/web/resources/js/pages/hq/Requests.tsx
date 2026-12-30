import { router } from '@inertiajs/react';
import { Check, Hourglass, Inbox, Link2, Rocket, SearchCheck, Timer, X, type LucideIcon } from 'lucide-react';
import type { Area } from '@bwm/design';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

export interface RequestLine { id: string; number: number; centre: string; town: string; package: string; stage: 'new' | 'checking' | 'approved' | 'refused'; checks: number; of: number; /** Began alone. */ alone: boolean; asked: string; waiting: number }
interface Props extends HqFrame {
    /** The page of doctors who begin alone is there. */ ownStarts: boolean;
    all: boolean; requests: RequestLine[]; weeks: { labels: string[]; values: number[] }; packages: { name: string; value: number }[];
    numbers: { new: number; checking: number; approved: number; refused: number; days: number | null };
}

const stages: Record<RequestLine['stage'], [Area, LucideIcon, string]> = { new: ['store', Inbox, 'New'], checking: ['day', SearchCheck, 'Being checked'], approved: ['money', Check, 'Open'], refused: ['control', X, 'Refused'] };
export function RequestPill({ stage }: { stage: RequestLine['stage'] }) {
    const [area, icon, word] = stages[stage];
    return <Pill area={area} icon={icon}>{word}</Pill>;
}

export default function Requests({ all, requests, weeks, packages, numbers: n, ownStarts, ...frame }: Props) {
    const open = n.new + n.checking;
    const oldest = all ? undefined : requests[0];
    return (
        <HqShell at="requests" title="Requests" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{open === 0 ? 'Every request is answered' : `${open} ${open === 1 ? 'centre waits' : 'centres wait'} for an answer`}</h2><p className="mt-1 text-lg">{open === 0 ? 'Share the page where centres can ask to join.' : all ? 'All requests are shown, the newest first.' : 'The one that waits longest is first.'}</p></div>
                {oldest ? <Button icon={SearchCheck} className="max-sm:w-full" onClick={() => router.visit(`/hq/requests/${oldest.id}`)}>Open the first one</Button> : <Button icon={Link2} className="max-sm:w-full" onClick={() => window.open('/join', '_blank', 'noopener')}>See the page</Button>}
            </section>
            <Tiles tiles={[
                { area: 'store', icon: Inbox, value: String(n.new), label: 'New', note: 'Nobody has looked yet' },
                { area: 'day', icon: Hourglass, value: String(n.checking), label: 'Being checked' },
                { area: 'money', icon: Check, value: String(n.approved), label: 'Opened', note: `Last 30 days, ${n.refused} refused` },
                { area: 'centres', icon: Timer, value: n.days === null ? 'None yet' : `${String(n.days).replace('.', ',')} days`, label: 'Time to answer', note: 'Average, last 30 days' },
            ]} />
            <Card title={all ? 'All requests' : 'Waiting for an answer'} className="mt-4" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit(all ? '/hq/requests' : '/hq/requests?all=1', { preserveScroll: true })}>{all ? 'Only waiting' : 'Show all'}</Button>}>
                <List rows={requests} id={(r) => r.id} caption="Requests to join" empty={all ? 'No requests yet.' : 'Nobody is waiting.'} columns={[
                    { title: 'Centre', cell: (r) => <span><b className="font-head text-lg">{r.centre}</b><span className="block text-mute">{r.town}{r.alone && ', began alone'}</span></span> },
                    { title: 'Package', cell: (r) => r.package },
                    { title: 'Asked', cell: (r) => r.asked },
                    { title: 'Checks', cell: (r) => `${r.checks} of ${r.of}` },
                    { title: 'State', cell: (r) => <RequestPill stage={r.stage} /> },
                    { title: '', right: true, cell: (r) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/requests/${r.id}`)} aria-label={`Open the request of ${r.centre}`}>Open</Button> },
                ]} />
            </Card>
            {ownStarts && <Card area="money" title="Doctors who begin alone" note="Who sets up now, who waits for our check, and who has free days" className="mt-4"><Button icon={Rocket} onClick={() => router.visit('/hq/own-starts')}>Open</Button></Card>}
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="Requests" note="Per week, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Requests', values: weeks.values }]}><ColumnChart label="Requests per week" labels={weeks.labels} series={[{ name: 'Requests', values: weeks.values }]} /></ChartCard>
                <Card title="What they are" note="All requests"><BarList rows={packages} /></Card>
            </div>
        </HqShell>
    );
}
