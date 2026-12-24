import { CalendarDays, Clock, Smile, Sun, Users, Wallet, HeartPulse, Star } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { List } from '@/kit/List';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Card } from '@/kit/ui';
import { centre, rand, week } from '@/visit/sample';

type Key = 'day' | 'money' | 'people';
const sum = (n: number[]) => n.reduce((a, b) => a + b, 0);
const money = (n: number) => rand(n * 100);
const short = (n: number) => (n === 0 ? 'R0' : `R${n / 1000}K`);
const paid = [
    { name: 'Card', values: week.card },
    { name: 'Medical aid', values: week.aid },
    { name: 'Bank transfer', values: week.transfer },
    { name: 'Cash', values: week.cash },
];
const total = sum(paid.map((p) => sum(p.values)));
const visits = sum(week.visits);
const wait = Math.round(week.wait.reduce((n, w, i) => n + w * week.visits[i]!, 0) / visits);
const help = [
    { question: 'What does the dashed line mean?', answer: 'It is your own target: nobody waits longer than 20 minutes.' },
    { question: 'Where is my money?', answer: 'In your own bank account. The platform only sends you its monthly bill.' },
];

export default function Owner() {
    const [at, go] = useState<Key>('day');
    const menu: MenuItem<Key>[] = [
        { key: 'day', label: 'My day', icon: Sun, area: 'money' },
        { key: 'money', label: 'Money', icon: Wallet, area: 'centres' },
        { key: 'people', label: 'People', icon: Users, area: 'support' },
    ];
    const waitChart = <ChartCard title="Average wait" note="Minutes. Under your 20-minute target since Friday" labels={week.days} format={(n) => `${n} min`} series={[{ name: 'Wait', values: week.wait }]}><LineChart label="Average wait per day" labels={week.days} format={(n) => `${n} min`} axis={String} series={[{ name: 'Wait', values: week.wait }]} target={{ value: 20, name: 'Target' }} /></ChartCard>;
    const moneyChart = <ChartCard title="Money received" note={`${money(total)} last week, into your own account`} labels={week.days} format={money} series={paid}><ColumnChart label="Money received per day" labels={week.days} format={short} series={paid} /></ChartCard>;

    return (
        <Shell demo menu={menu} at={at} go={go} person="Dr Naledi Mokoena" help={help} under="Last week" place={centre} title={{ day: 'How the centre is doing', money: 'Money', people: 'People' }[at]}>
            {at === 'day' && (
                <>
                    <Welcome title="Waiting time fell by half" text="From 31 minutes on Monday to 16 on Saturday. Monday is still the longest wait." action={{ label: 'See who is busiest', icon: Users, run: () => go('people') }}
                        flower={<Flower petals={[{ icon: Users, label: 'Visits', area: 'centres', done: true }, { icon: Wallet, label: 'Money', area: 'money', done: true }, { icon: Smile, label: 'Happy patients', area: 'support', done: true }, { icon: HeartPulse, label: 'Records complete', area: 'control', done: true }, { icon: Clock, label: 'Wait', area: 'store' }]} now={4} value="4 of 5" caption="targets reached" />} />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(visits), label: 'Visits', note: '24 more than the week before', trend: week.visits.slice(0, 5) },
                        { area: 'store', icon: Clock, value: `${wait} min`, label: 'Average wait', note: 'Target: 20 min', trend: week.wait },
                        { area: 'money', icon: Wallet, value: money(total), label: 'Money received', note: 'Up 6%', trend: week.days.map((_, i) => sum(paid.map((p) => p.values[i]!))).slice(0, 5) },
                        { area: 'support', icon: CalendarDays, value: '7', label: 'Did not come', note: '5 fewer than the week before', trend: [14, 13, 12, 7] },
                    ]} />
                    <div className="mt-4 grid gap-4 lg:grid-cols-2">{waitChart}{moneyChart}</div>
                </>
            )}
            {at === 'money' && <div className="grid items-start gap-4 lg:grid-cols-2">{moneyChart}<Card title="How people paid" note="Last week"><BarList format={money} rows={paid.map((p) => ({ name: p.name, value: sum(p.values) })).sort((a, b) => b.value - a.value)} /></Card></div>}
            {at === 'people' && (
                <div className="grid gap-4">
                    <Card title="Doctors last week">
                        <List rows={week.doctors} id={(d) => d.name} caption="Doctors last week" empty="No doctors yet." columns={[
                            { title: 'Doctor', cell: (d) => <b className="font-head text-lg">{d.name}</b> },
                            { title: 'Visits', right: true, cell: (d) => d.visits },
                            { title: 'Average wait', right: true, cell: (d) => `${d.wait} min` },
                            { title: 'Patients say', right: true, cell: (d) => <span className="inline-flex items-center gap-1"><Star size={16} aria-hidden fill="#ffbf2f" color="#8f6000" />{d.rating} of 5</span> },
                            { title: 'Charged', right: true, cell: (d) => money(d.money) },
                        ]} />
                    </Card>
                    <div className="grid gap-4 lg:grid-cols-2"><Card title="Visits per doctor"><BarList rows={week.doctors.map((d) => ({ name: d.name, value: d.visits }))} /></Card>{waitChart}</div>
                </div>
            )}
        </Shell>
    );
}
