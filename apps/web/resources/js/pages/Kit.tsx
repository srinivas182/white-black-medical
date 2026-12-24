import { areas, type Area } from '@bwm/design';
import { Head, Link } from '@inertiajs/react';
import { Box, Building2, CalendarDays, LifeBuoy, RefreshCw, Settings, ShieldCheck, Store, Sun, Wallet } from 'lucide-react';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Notice, Steps } from '@/kit/ui';
import { week } from '@/visit/sample';

const use: Record<Area, [string, typeof Sun]> = {
    day: ['My day', Sun], centres: ['Centres and patients', Building2], store: ['Equipment store', Store], money: ['Money', Wallet], support: ['Support and diary', LifeBuoy], control: ['Control', ShieldCheck], setup: ['Set-up', Settings],
};

export default function Kit() {
    const names = Object.keys(use) as Area[];
    return (
        <main className="mx-auto grid max-w-6xl gap-5 px-4 py-8">
            <Head title="Design parts" />
            <header><Link href="/demo" className="inline-flex min-h-11 items-center underline underline-offset-4">Back to the roles</Link><h1 className="text-4xl">Design parts</h1><p className="mt-2 max-w-[60ch] text-lg">Every screen is built from these. The colours are shared with the phone apps.</p></header>
            <Card title="One colour per area">
                <ul className="grid grid-cols-2 gap-3 md:grid-cols-4">{names.map((a) => <li key={a} data-area={a} className="flex items-center gap-3 rounded-2xl bg-k-tint p-3"><IconBox icon={use[a][1]} /><span><b className="block font-head">{use[a][0]}</b><span className="text-mute">{areas[a].base}</span></span></li>)}</ul>
            </Card>
            <div className="grid gap-5 lg:grid-cols-2">
                <Card title="The flower" note="One petal per job. Gold with a tick means done."><div className="mx-auto w-72"><Flower petals={names.map((a, i) => ({ area: a, icon: use[a][1], label: use[a][0], done: i < 3 }))} now={3} value="3 of 7" caption="jobs done" /></div></Card>
                <Card title="Messages">
                    <Notice message={{ kind: 'done', title: 'Saved', text: 'The nurse can see it now.' }} />
                    <Notice message={{ kind: 'stopped', title: 'Choose a time', text: 'Tap one of the open times, then go on.' }} />
                    <Notice message={{ kind: 'failed', title: 'No connection', text: 'Your text is kept. Try again when you are online.' }} action={<Button quiet icon={RefreshCw}>Try again</Button>} />
                    <Steps names={['Doctor', 'Time', 'Reason']} current={1} />
                    <div className="flex flex-wrap gap-2.5"><Button icon={CalendarDays}>Book this visit</Button><Button quiet>Back</Button><Button disabled>Not possible</Button></div>
                </Card>
            </div>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: '360', label: 'Visits', trend: week.visits }, { area: 'store', icon: Box, value: '24 min', label: 'Average wait', trend: week.wait }, { area: 'money', icon: Wallet, value: 'R183 800', label: 'Money received' }, { area: 'support', icon: CalendarDays, value: '7', label: 'Did not come' }]} />
            <div className="grid gap-5 lg:grid-cols-2">
                <ChartCard title="Line" note="For change over time" labels={week.days} series={[{ name: 'Wait', values: week.wait }]}><LineChart label="Example line" labels={week.days} series={[{ name: 'Wait', values: week.wait }]} target={{ value: 20, name: 'Target' }} /></ChartCard>
                <ChartCard title="Columns" note="For amounts" labels={week.days} series={[{ name: 'Visits', values: week.visits }]}><ColumnChart label="Example columns" labels={week.days} series={[{ name: 'Visits', values: week.visits }]} /></ChartCard>
            </div>
        </main>
    );
}
