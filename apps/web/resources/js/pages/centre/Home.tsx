import { router } from '@inertiajs/react';
import { CalendarDays, HeartPulse, History, MailOpen, Package, ShieldCheck, UserPlus, Users, Wallet } from 'lucide-react';
import { ActivityLines, type Line } from '@/kit/ActivityLines';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import type { CentreFrame } from '@/kit/page';
import { Welcome } from '@/kit/Shell';
import { Tiles, type Tile } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

interface Props extends CentreFrame {
    team: { active: number; invited: number };
    roles: { name: string; value: number }[];
    patients: number;
    hasPrices: boolean;
    week: { labels: string[]; values: number[] } | null;
    latest: Line[];
}

export default function Home({ team, roles, patients, hasPrices, week, latest, ...frame }: Props) {
    const first = frame.me.name.replace(/^Dr /, '').split(' ')[0];
    const today = week?.values.at(-1) ?? 0;
    const teamReady = team.active + team.invited > 1;
    const steps = [
        { icon: ShieldCheck, area: 'money', label: 'Safe sign-in', done: true },
        { icon: Users, area: 'support', label: 'Team', done: teamReady },
        { icon: Wallet, area: 'store', label: 'Prices', done: hasPrices },
        { icon: CalendarDays, area: 'control', label: 'Diary' },
        { icon: HeartPulse, area: 'centres', label: 'First patient', done: patients > 0 },
    ] as const;
    const done = steps.filter((s) => 'done' in s && s.done).length;
    const tiles: Tile[] = [
        { area: 'support', icon: Users, value: String(team.active), label: 'People working', note: 'With access now' },
        frame.can.patients
            ? { area: 'store', icon: HeartPulse, value: String(patients), label: 'Patients', note: 'In the files of this centre' }
            : { area: 'store', icon: MailOpen, value: String(team.invited), label: 'Invited', note: 'Not signed in yet' },
        { area: 'control', icon: week ? History : ShieldCheck, value: week ? String(today) : 'On', label: week ? 'Steps today' : 'Second step', note: week ? 'Everything is in the log' : 'Your sign-in is protected', trend: week && today > 0 ? week.values : undefined },
        { area: 'money', icon: Package, value: frame.centre.package, label: 'Package', note: 'Only the owner can change it' },
    ];
    return (
        <CentreShell at="home" title="My day" frame={frame}>
            <Welcome title={`Good to see you, ${first}`} text={frame.can.team ? (teamReady && !hasPrices ? 'Your team can sign in. Next, set what your services cost.' : 'Your centre is open. Bring in your team, so each person has their own sign-in.') : `You work here as ${frame.me.roles.join(' and ')}. Your own screens open sprint by sprint.`}
                action={frame.can.team ? (teamReady && !hasPrices ? { label: 'Set your prices', icon: Wallet, run: () => router.visit('/centre/prices') } : { label: 'Invite someone', icon: UserPlus, run: () => router.visit('/centre/team?invite=1') }) : frame.can.register ? { label: 'Register a patient', icon: UserPlus, run: () => router.visit('/centre/patients?new=1') } : undefined}
                flower={<Flower petals={steps.map((s) => ({ ...s }))} now={steps.findIndex((s) => !('done' in s && s.done))} value={`${done} of 5`} caption="set-up steps done" />} />
            <Tiles tiles={tiles} />
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                {week && <ChartCard title="Steps per day" note="Sign-ins and changes, last 7 days" labels={week.labels} series={[{ name: 'Steps', values: week.values }]}><ColumnChart label="Steps per day" labels={week.labels} series={[{ name: 'Steps', values: week.values }]} /></ChartCard>}
                <Card title="People per role" note="Only people with access now"><BarList rows={roles} /></Card>
                {frame.can.activity && <Card title="Latest" className="lg:col-span-2" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit('/centre/activity')}>See all</Button>}><ActivityLines lines={latest} /></Card>}
            </div>
        </CentreShell>
    );
}
