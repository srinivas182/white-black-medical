import { ActivityLines, type Line } from '@/kit/ActivityLines';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Card } from '@/kit/ui';

export default function Activity({ days, lines, ...frame }: CentreFrame & { days: { labels: string[]; values: number[] }; lines: Line[] }) {
    return (
        <CentreShell at="activity" title="Who did what" frame={frame}>
            <div className="grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
                <Card title="Log" note="A line can be added, never changed or deleted"><ActivityLines lines={lines} /></Card>
                <ChartCard title="Steps per day" note="Last 14 days" labels={days.labels} series={[{ name: 'Steps', values: days.values }]}><ColumnChart label="Steps per day, last 14 days" labels={days.labels} series={[{ name: 'Steps', values: days.values }]} /></ChartCard>
            </div>
        </CentreShell>
    );
}
