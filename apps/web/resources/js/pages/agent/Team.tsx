import { levelSays, percent, type AgentTeam } from '@bwm/domain/agents';
import { AgentShell, GiveLink, type AgentFrame } from '@/kit/agents';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Card } from '@/kit/ui';

export default function Team({ page: p, invite, ...frame }: AgentFrame & { page: AgentTeam; invite: string | null }) {
    const below = p.levels.slice(1).reduce((a, l) => a + l.agents, 0);
    return (
        <AgentShell at="team" title="My team" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{below === 0 ? 'You work alone, and that is fine' : `${below} ${below === 1 ? 'agent' : 'agents'} below you`}</h2><p className="mt-1 max-w-[62ch] text-lg">Nobody earns because an agent joined. Only a centre that has paid for its package counts.</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="money" title="Levels" note="Your part of what a centre has paid to us, without VAT"><List rows={p.levels} id={(l) => String(l.level)} caption="Levels" empty="" columns={[
                    { title: 'Level', cell: (l) => <span><b className="font-head text-lg">Level {l.level}</b><span className="block text-mute">{levelSays(l.level)}</span></span> }, { title: 'Agents', right: true, cell: (l) => (l.level === 1 ? 'You' : l.agents) }, { title: 'Centres', right: true, cell: (l) => l.centres },
                    { title: 'Your part', right: true, cell: (l) => (l.percent === null ? 'Not set yet' : percent(l.percent)) }]} /></Card>
                <div className="grid gap-4">{invite && <Card area="support" title="Bring somebody who knows practices" note="They join free and get an own link"><GiveLink link={invite} words="Tell practices about one system for their work, and get a part when they pay for it. Joining is free:" /></Card>}
                    <Card area="support" title="Agents that you brought" note="First name and town">{p.from && <p className="mb-2">{p.from} brought you.</p>}<List rows={p.people.map((x, i) => ({ ...x, id: String(i) }))} id={(x) => x.id} caption="Agents that you brought" empty="Nobody yet." columns={[{ title: 'Name', cell: (x) => <span><b className="break-words">{x.name}</b><span className="block text-mute">{x.town}</span></span> }, { title: 'Since', cell: (x) => day(x.on) }, { title: 'Centres', right: true, cell: (x) => x.centres }]} /></Card></div>
            </div>
        </AgentShell>
    );
}
