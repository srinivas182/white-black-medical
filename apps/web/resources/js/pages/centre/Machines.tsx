import type { MachineBoard } from '@bwm/domain/machines';
import { router } from '@inertiajs/react';
import { BadgeCheck, CalendarClock, CircleOff, Plus, Truck, Wrench, Zap } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { DuePill, JobPill, MachinePill } from '@/kit/machines';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Show = 'all' | 'out' | 'due';

export default function Machines({ board: b, ...frame }: CentreFrame & { board: MachineBoard }) {
    const n = b.numbers;
    const [show, setShow] = useState<Show>('all');
    const [find, setFind] = useState('');
    const text = find.trim().toLowerCase();
    const list = b.machines.filter((m) => (show === 'all' || (show === 'out' ? m.stage !== 'use' : m.due === 'late' || m.due === 'soon')) && (!text || `${m.name} ${m.serial} ${m.place}`.toLowerCase().includes(text)));
    const first = b.machines.find((m) => m.job?.stage === 'priced' || m.sign) ?? b.machines.find((m) => m.stage === 'out' && !m.job) ?? b.machines.find((m) => m.due === 'late' && !m.job);
    const title = n.all === 0 ? 'Which machines do you have?' : first ? (first.sign ? `Sign for ${first.name}` : first.job?.stage === 'priced' ? `A price for ${first.name}` : first.stage === 'out' ? `${first.name} needs a repair` : `${first.name} is too late`) : n.out > 0 ? 'Help is on the way' : 'All machines can work';
    return (
        <CentreShell at="machines" title="Machines" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{title}</h2><p className="mt-1 text-lg">{n.all === 0 ? 'Write down each machine once. Then we tell you when somebody has to come.' : 'Broken or strange? Open it and stop it. Everybody sees it at once.'}</p></div>
                {n.all === 0 ? b.may.keep && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/machines/new')}>Add a machine</Button> : first && b.may.keep && <Button icon={Wrench} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/machines/${first.id}`)}>Open it</Button>}
            </section>
            {b.found > 0 && b.may.keep && <Card area="money" title={`${b.found} ${b.found === 1 ? 'machine has' : 'machines have'} a certificate`} note="A technician set them up here. They are not on this list yet." className="mt-4"><Button icon={BadgeCheck} className="max-sm:w-full" onClick={() => router.post('/centre/machines/take-over')}>Put them on the list</Button></Card>}
            <Tiles tiles={[
                { area: 'centres', icon: Wrench, value: String(n.all), label: 'Machines' }, { area: 'support', icon: CircleOff, value: String(n.out), label: 'Out of use' },
                { area: 'store', icon: CalendarClock, value: String(n.late), label: 'Service or test is late' }, { area: 'day', icon: CalendarClock, value: String(n.soon), label: 'In the next 30 days' },
            ]} />
            {n.all > 0 && <Card title="Your machines" note="What needs you stands first" action={b.may.keep ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => router.visit('/centre/machines/new')}>Add one</Button> : undefined} className="mt-4">
                <div className="mb-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                    <Field label="Find a machine" unit="name, number or room" htmlFor="find"><input id="find" type="search" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></Field>
                    <div role="group" aria-label="Show" className="flex flex-wrap gap-2">{([['all', 'All'], ['out', 'Out of use'], ['due', 'Needs care']] as [Show, string][]).map(([k, w]) => <button key={k} type="button" aria-pressed={show === k} className={chip(show === k)} onClick={() => setShow(k)}>{w}</button>)}</div>
                </div>
                <List rows={list} id={(m) => m.id} caption="Machines" empty="Nothing like that here." columns={[
                    { title: 'Machine', cell: (m) => <span className="min-w-0"><b className="font-head text-lg break-words">{m.name}</b><span className="block text-mute break-words">{[m.serial && `Number ${m.serial}`, m.place].filter(Boolean).join(', ') || 'No number'}</span></span> },
                    { title: 'State', cell: (m) => <span className="flex flex-wrap gap-1.5"><MachinePill m={m} />{m.lent && <Pill area="centres" icon={Truck}>Loan</Pill>}{m.radiation && <Pill area="control" icon={Zap}>X-rays</Pill>}</span> },
                    { title: 'Next service or test', cell: (m) => <span className="flex flex-wrap items-center gap-2">{m.next && <span>{day(m.next)}</span>}<DuePill m={m} /></span> },
                    { title: 'Help', cell: (m) => (m.sign ? <Pill area="day">Sign it</Pill> : m.job ? <JobPill stage={m.job.stage} side="centre" /> : <span className="text-mute">Nobody is asked</span>) },
                    { title: '', right: true, cell: (m) => <Button quiet className="!min-h-11" aria-label={`Open ${m.name}${m.serial ? `, ${m.serial}` : ''}`} onClick={() => router.visit(`/centre/machines/${m.id}`)}>Open</Button> },
                ]} />
            </Card>}
            {n.all > 0 && <div className="mt-4"><ChartCard title="When somebody has to come" note="Services and tests in the next 12 months. What is late counts for now" first="Month" labels={b.months.labels} series={[{ name: 'Machines', values: b.months.values }]}><ColumnChart labels={b.months.labels} series={[{ name: 'Machines', values: b.months.values }]} label="Services and tests per month" /></ChartCard></div>}
        </CentreShell>
    );
}
