import type { NextPlace } from '@bwm/domain/watch';
import { land, plain } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { Building2, Check, Clock, FlaskConical, Hospital, Layers, MailOpen, Plus, Server, Stethoscope, type LucideIcon } from 'lucide-react';
import { OwnGroup, WhereItGoes } from '@/kit/WhereItGoes';
import { useState, type FormEvent } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { List } from '@/kit/List';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Welcome } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

interface Props extends HqFrame {
    cell: { name: string; used: number; size: number }; place: NextPlace | null; groups: { name: string; place: NextPlace }[];
    packages: { key: string; title: string; centres: number }[];
    weeks: { labels: string[]; values: number[] };
    /** What HQ searches for. */ find: string;
    centres: { id: string; name: string; package: string; cell: string; opened: string; state: 'invited' | 'ended' | 'working' }[];
}
const icons: Record<string, LucideIcon> = { 'solo-gp': Stethoscope, centre: Building2, diagnostics: FlaskConical, hospital: Hospital };
const areas = ['support', 'centres', 'setup', 'control'] as const;
export default function Centres({ cell, place: usual, groups, packages, weeks, find, centres, ...frame }: Props) {
    const [look, setLook] = useState(find);
    const [at, go] = useState<'list' | 'new'>(() => (frame.mayOpen && new URLSearchParams(window.location.search).has('new') ? 'new' : 'list'));
    const form = useForm({ name: '', package: 'centre', owner_name: '', owner_phone: '', here: false, group: '' });
    const place = groups.find((g) => g.name === form.data.group)?.place ?? usual;
    const save = (e: FormEvent) => { e.preventDefault(); form.post('/hq/centres', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') { form.reset(); go('list'); } } }); };
    const total = packages.reduce((n, p) => n + p.centres, 0);
    return (
        <HqShell at={at} go={(k) => { if (k !== 'list' && k !== 'new') return false; go(k); return true; }} title={at === 'list' ? 'Centres' : 'Open a centre'} frame={frame}>
            {at === 'new' ? (
                <Card className="lg:max-w-3xl lg:p-7">
                    <form onSubmit={save} noValidate className="grid gap-5">
                        <Field label="Name of the centre" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                        <div><p className="mb-2 font-semibold">Package</p><div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Package">{packages.map((p, i) => <Choice key={p.key} on={form.data.package === p.key} onPick={() => form.setData('package', p.key)} title={p.title} icon={icons[p.key]} area={areas[i % 4]} />)}</div></div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Name of the owner" htmlFor="owner_name" error={form.errors.owner_name}><input id="owner_name" value={form.data.owner_name} onChange={(e) => form.setData('owner_name', e.target.value)} /></Field>
                            <Field label="Phone of the owner" htmlFor="owner_phone" error={form.errors.owner_phone}><input id="owner_phone" type="tel" inputMode="tel" placeholder={land().phone.example} value={form.data.owner_phone} onChange={(e) => form.setData('owner_phone', e.target.value)} /></Field>
                        </div>
                        <OwnGroup groups={groups} value={form.data.group} onPick={(v) => { form.setData((d) => ({ ...d, group: v, here: false })); form.clearErrors('here'); }} />
                        {place && <WhereItGoes place={place} here={form.data.here} onHere={(v) => form.setData('here', v)} error={form.errors.here} />}
                        <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Open this centre</Button>
                    </form>
                </Card>
            ) : (
                <>
                    <Welcome title={total === 0 ? 'Open the first centre' : `${total} ${total === 1 ? 'centre is' : 'centres are'} open`} text={`Cell ${cell.name} has room for ${plain((cell.size - cell.used))} more. Every centre has its own key.`} action={frame.mayOpen ? { label: 'Open a centre', icon: Plus, run: () => go('new') } : undefined}
                        flower={<Flower petals={packages.map((p, i) => ({ icon: icons[p.key] ?? Layers, area: areas[i % 4]!, label: p.title, done: p.centres > 0 }))} value={String(packages.filter((p) => p.centres > 0).length)} caption={`of ${packages.length} packages in use`} />} />
                    <Tiles tiles={packages.map((p, i) => ({ area: areas[i % 4]!, icon: icons[p.key] ?? Layers, value: String(p.centres), label: p.title, note: p.centres === 1 ? 'centre' : 'centres' }))} />
                    <div className="mt-4 grid gap-4 lg:grid-cols-2">
                        <ChartCard title="New centres" note="Per week, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Centres', values: weeks.values }]}><ColumnChart label="New centres per week" labels={weeks.labels} series={[{ name: 'Centres', values: weeks.values }]} /></ChartCard>
                        <Card title="Centres per package" note={`${cell.used} of ${plain(cell.size)} places in this cell`}><BarList rows={packages.map((p) => ({ name: p.title, value: p.centres }))} /></Card>
                    </div>
                    <Card title="All centres" note={find ? `With "${find}" in the name, the newest 50` : 'The newest 50. Search for the others'} className="mt-4">
                        <form role="search" className="mb-3 flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); router.get('/hq', look.trim() ? { find: look.trim() } : {}, { preserveScroll: true, preserveState: true }); }}><div className="min-w-56 flex-1"><Field label="Name of the centre" htmlFor="find-centre"><input id="find-centre" type="search" maxLength={60} autoComplete="off" value={look} onChange={(e) => setLook(e.target.value)} /></Field></div><Button type="submit" quiet className="max-sm:w-full">Search</Button></form>
                        <List rows={centres} id={(c) => c.id} caption="All centres" empty={find ? 'No centre has this in its name.' : 'No centre yet.'} columns={[
                            { title: 'Name', cell: (c) => <b className="font-head text-lg">{c.name}</b> },
                            { title: 'Package', cell: (c) => c.package },
                            { title: 'Cell', cell: (c) => <Pill area="setup" icon={Server}>{c.cell}</Pill> },
                            { title: 'Opened', cell: (c) => c.opened },
                            { title: 'State', cell: (c) => (c.state === 'working' ? <Pill area="money" icon={Check}>Working</Pill> : c.state === 'invited' ? <Pill area="day" icon={MailOpen}>Owner invited</Pill> : <Pill area="store" icon={Clock}>Invitation ended</Pill>) },
                            { title: '', right: true, cell: (c) => (frame.maySeeInvoices && c.state !== 'ended' ? <Button quiet className="!min-h-11" onClick={() => router.visit(`/hq/centres/${c.id}`)} aria-label={`Open ${c.name}`}>Open</Button> : frame.mayOpen && c.state === 'ended' ? <Button quiet className="!min-h-11" onClick={() => router.post(`/hq/centres/${c.id}/invite-again`, {}, { preserveScroll: true })} aria-label={`Invite the owner of ${c.name} again`}>Invite again</Button> : null) },
                        ]} />
                    </Card>
                </>
            )}
        </HqShell>
    );
}
