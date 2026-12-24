import { useForm } from '@inertiajs/react';
import { Building2, Check, FlaskConical, Hospital, Layers, Plus, Server, Stethoscope, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { List } from '@/kit/List';
import { useMessage } from '@/kit/page';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Notice, Pill } from '@/kit/ui';

interface Props {
    me: { name: string; role: string };
    mayOpen: boolean;
    cell: { name: string; used: number; size: number };
    packages: { key: string; title: string; centres: number }[];
    weeks: { labels: string[]; values: number[] };
    centres: { id: string; name: string; package: string; cell: string; opened: string }[];
}
const icons: Record<string, LucideIcon> = { 'solo-gp': Stethoscope, centre: Building2, diagnostics: FlaskConical, hospital: Hospital };
const areas = ['support', 'centres', 'setup', 'control'] as const;
const help = [
    { question: 'What is a cell?', answer: 'A cell holds about 1,000 centres on their own servers. A problem in one cell does not touch the others.' },
    { question: 'Can I look inside a centre?', answer: 'No. HQ sees the name, the package and the date only.' },
];

export default function Centres({ me, mayOpen, cell, packages, weeks, centres }: Props) {
    const [at, go] = useState<'list' | 'new'>('list');
    const form = useForm({ name: '', package: 'centre', owner_name: '', owner_phone: '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.post('/hq/centres', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') { form.reset(); go('list'); } } }); };
    const menu: MenuItem<'list' | 'new'>[] = [
        { key: 'list', label: 'Centres', icon: Building2, area: 'centres' },
        ...(mayOpen ? [{ key: 'new', label: 'New', icon: Plus, area: 'control' } as const] : []),
    ];
    const total = packages.reduce((n, p) => n + p.centres, 0);
    return (
        <Shell menu={menu} at={at} go={go} person={me.name} help={help} title={at === 'list' ? 'Centres' : 'Open a centre'} under={me.role} place="HQ">
            <Notice message={useMessage()} />
            {at === 'new' ? (
                <Card className="lg:max-w-3xl lg:p-7">
                    <form onSubmit={save} noValidate className="grid gap-5">
                        <Field label="Name of the centre" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                        <div><p className="mb-2 font-semibold">Package</p><div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Package">{packages.map((p, i) => <Choice key={p.key} on={form.data.package === p.key} onPick={() => form.setData('package', p.key)} title={p.title} icon={icons[p.key]} area={areas[i % 4]} />)}</div></div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Name of the owner" htmlFor="owner_name" error={form.errors.owner_name}><input id="owner_name" value={form.data.owner_name} onChange={(e) => form.setData('owner_name', e.target.value)} /></Field>
                            <Field label="Phone of the owner" htmlFor="owner_phone" error={form.errors.owner_phone}><input id="owner_phone" type="tel" inputMode="tel" placeholder="082 123 4567" value={form.data.owner_phone} onChange={(e) => form.setData('owner_phone', e.target.value)} /></Field>
                        </div>
                        <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Open this centre</Button>
                    </form>
                </Card>
            ) : (
                <>
                    <Welcome title={total === 0 ? 'Open the first centre' : `${total} ${total === 1 ? 'centre is' : 'centres are'} open`} text={`Cell ${cell.name} has room for ${(cell.size - cell.used).toLocaleString('en-ZA')} more. Every centre has its own key.`} action={mayOpen ? { label: 'Open a centre', icon: Plus, run: () => go('new') } : undefined}
                        flower={<Flower petals={packages.map((p, i) => ({ icon: icons[p.key] ?? Layers, area: areas[i % 4]!, label: p.title, done: p.centres > 0 }))} value={String(packages.filter((p) => p.centres > 0).length)} caption={`of ${packages.length} packages in use`} />} />
                    <Tiles tiles={packages.map((p, i) => ({ area: areas[i % 4]!, icon: icons[p.key] ?? Layers, value: String(p.centres), label: p.title, note: p.centres === 1 ? 'centre' : 'centres' }))} />
                    <div className="mt-4 grid gap-4 lg:grid-cols-2">
                        <ChartCard title="New centres" note="Per week, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Centres', values: weeks.values }]}><ColumnChart label="New centres per week" labels={weeks.labels} series={[{ name: 'Centres', values: weeks.values }]} /></ChartCard>
                        <Card title="Centres per package" note={`${cell.used} of ${cell.size.toLocaleString('en-ZA')} places in this cell`}><BarList rows={packages.map((p) => ({ name: p.title, value: p.centres }))} /></Card>
                    </div>
                    <Card title="All centres" note="The newest 50" className="mt-4">
                        <List rows={centres} id={(c) => c.id} caption="All centres" empty="No centre yet." columns={[
                            { title: 'Name', cell: (c) => <b className="font-head text-lg">{c.name}</b> },
                            { title: 'Package', cell: (c) => c.package },
                            { title: 'Cell', cell: (c) => <Pill area="setup" icon={Server}>{c.cell}</Pill> },
                            { title: 'Opened', right: true, cell: (c) => c.opened },
                        ]} />
                    </Card>
                </>
            )}
        </Shell>
    );
}
