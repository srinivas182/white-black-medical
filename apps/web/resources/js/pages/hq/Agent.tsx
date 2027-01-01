import { percent, wayName, type AgentHome, type AgentMoney, type AgentTeam } from '@bwm/domain/agents';
import { router } from '@inertiajs/react';
import { ArrowLeft, Banknote, Building2, Check, Clock, FileText, UserRound } from 'lucide-react';
import { useState } from 'react';
import { AgentCentres, AgentLines, WayBars } from '@/kit/agents';
import { ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

interface Page extends AgentHome { agent: { id: string; name: string; phone: string; town: string; code: string; since: string; parent: { id: string; name: string } | null; ended: { on: string; by: string; why: string } | null }; team: AgentTeam['levels']; money: AgentMoney }

export default function Agent({ page: p, may, ...frame }: HqFrame & { page: Page; may: { write: boolean; pay: boolean } }) {
    const [open, setOpen] = useState('');
    const a = p.agent;
    const path = `/hq/agents/${a.id}`;
    const m = p.money;
    const ending = p.centres.find((c) => c.id === open);
    const series = [{ name: 'People', values: p.days.people }, { name: 'Opened', values: p.days.views }];
    return (
        <HqShell at="agents" title={a.name} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/agents')}>All agents</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{a.ended ? 'This agent is stopped' : `${p.numbers.centres} ${p.numbers.centres === 1 ? 'centre' : 'centres'} through this agent`}</h2><p className="mt-1 text-lg break-words">{a.phone}, {a.town}, code {a.code}. Agent since {day(a.since)}.{a.parent && ` Brought by ${a.parent.name}.`}{a.ended && ` Stopped on ${day(a.ended.on)} by ${a.ended.by}: ${a.ended.why}`}</p></section>
            <Tiles tiles={[{ area: 'store', icon: UserRound, value: String(p.numbers.people), label: 'People in 30 days' }, { area: 'centres', icon: Building2, value: String(p.numbers.centres), label: 'Centres', note: `${p.asked.length} ask to join` }, { area: 'day', icon: FileText, value: money(Math.max(0, m.open.total)), label: 'To write on a paper' }, { area: 'money', icon: Banknote, value: money(m.paid), label: 'Paid so far' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="For the next paper" note={m.open.waits > 0 ? `${money(m.open.waits)} more when centres have paid` : 'Only what centres have paid'}>{m.open.ready.length === 0 ? <p>Nothing yet.</p> : <><AgentLines lines={m.open.ready} caption="For the next paper" /><p className="mt-2 flex justify-between"><b>Together</b><b className="num text-xl">{money(m.open.total)}</b></p></>}
                    <p className="mt-3">{m.bank === null ? 'The agent has not typed a bank account yet.' : m.bank.waits ? `The bank account is new. It can be used from ${day(m.bank.waits)}.` : m.bank.words}</p>
                    {may.pay && m.open.total > 0 && m.bank && !m.bank.waits && <Button icon={FileText} className="mt-3 max-sm:w-full" onClick={() => router.post(`${path}/paper`, { seen: m.open.total }, { preserveScroll: true })}>Write the paper</Button>}</Card>
                <Card area="money" title="Papers">{m.papers.length === 0 ? <p>No paper yet.</p> : <ul className="grid gap-3">{m.papers.map((x) => <li key={x.id} data-testid="paper" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">Paper {x.number}, {money(x.total)}</b>{x.paid ? <Pill area="money" icon={Check}>Paid on {day(x.paid)}</Pill> : <Pill area="day" icon={Clock}>Not paid yet</Pill>}</div><p className="mb-2 text-mute">Written by {x.by}, {day(x.on)}{x.paidBy && `. Paid by ${x.paidBy}`}</p><AgentLines lines={x.lines} caption={`Paper ${x.number}`} /></li>)}</ul>}</Card>
            </div>
            <Card area="centres" title="Centres" className="mt-4">{ending && <div className="mb-3 rounded-2xl bg-k-tint p-3.5"><p className="font-semibold break-words">{ending.name} does not count any more</p><WordsForm path={`${path}/centres/${ending.id}/end`} name="why" label="Why? Commission ends with this month" button="End it" onDone={() => setOpen('')} /></div>}
                <AgentCentres centres={p.centres} end={may.write ? (c) => (c.ended ? null : <Button quiet className={small} aria-label={`End for ${c.name}`} onClick={() => setOpen(c.id)}>End it</Button>) : undefined} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Who opened the link" note="Last 30 days" labels={p.days.labels} series={series}><LineChart labels={p.days.labels} series={series} label={`People who opened the link in the last 30 days: ${p.numbers.people}.`} /></ChartCard>
                <div className="grid gap-4"><Card area="store" title="Where they found it" note="People in 30 days"><WayBars rows={p.ways} name={wayName} empty="Nobody has opened it yet." /></Card>
                    <Card area="support" title="Team by level"><List rows={p.team} id={(l) => String(l.level)} caption="Team by level" empty="" columns={[{ title: 'Level', cell: (l) => l.level }, { title: 'Agents', right: true, cell: (l) => l.agents }, { title: 'Centres', right: true, cell: (l) => l.centres }, { title: 'Percent', right: true, cell: (l) => (l.percent === null ? 'Not set' : percent(l.percent)) }]} /></Card></div>
            </div>
            {may.write && !a.ended && <div className="mt-4">{open === 'stop' ? <Card area="control" title="Stop this agent"><WordsForm path={`${path}/stop`} name="why" label="Why? What was earned until today is still paid" button="Stop the agent" onDone={() => setOpen('')} /></Card> : <Button quiet onClick={() => setOpen('stop')}>Stop this agent</Button>}</div>}
        </HqShell>
    );
}
