import { wayName, type AgentHome } from '@bwm/domain/agents';
import { router } from '@inertiajs/react';
import { Building2, DoorOpen, Eye, Megaphone, UserRound } from 'lucide-react';
import { AgentCentres, AgentShell, GiveLink, WayBars, type AgentFrame } from '@/kit/agents';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

export default function Home({ page: p, picture, ...frame }: AgentFrame & { page: AgentHome; /** The link as a code to scan. */ picture: string | null }) {
    const series = [{ name: 'People', values: p.days.people }, { name: 'Opened', values: p.days.views }];
    return (
        <AgentShell at="home" title="My link" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.numbers.centres > 0 ? `${p.numbers.centres} ${p.numbers.centres === 1 ? 'centre' : 'centres'} came through you` : p.numbers.people > 0 ? 'People open your link' : 'Send your link to one practice that you know'}</h2>
                <p className="mt-1 max-w-[62ch] text-lg">{p.numbers.asked > 0 ? `${p.numbers.asked} asked to join, of ${p.numbers.people} people who opened it in 30 days.` : 'You see numbers, never who it was.'}</p></section>
            <Tiles tiles={[{ area: 'store', icon: UserRound, value: String(p.numbers.people), label: 'People in 30 days' }, { area: 'centres', icon: Eye, value: String(p.numbers.views), label: 'Times opened' }, { area: 'day', icon: DoorOpen, value: String(p.numbers.asked), label: 'Asked to join' }, { area: 'money', icon: Building2, value: String(p.numbers.centres), label: 'Your centres' }]} />
            {p.link && <Card area="store" title="Your link" note="The practice reads your name, and that you get a commission" className="mt-4"><div className="flex flex-wrap items-center gap-5"><div className="min-w-64 flex-1"><GiveLink link={`${p.link}?w=link`} words="One system for your practice: diary, files, queue and bills. Have a look:" /></div>
                {picture && <figure className="text-center max-sm:w-full"><div role="img" aria-label="Your link as a code to scan" className="mx-auto size-40 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: picture.replace(/^<\?xml[^>]*\?>\s*/, '') }} /><figcaption className="text-mute">Let them scan it</figcaption></figure>}</div></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4"><ChartCard title="Who opened it" note="Last 30 days" labels={p.days.labels} series={series}><LineChart labels={p.days.labels} series={series} label={`People who opened your link in the last 30 days: ${p.numbers.people}.`} /></ChartCard>
                    <Card area="money" title="Your centres"><AgentCentres centres={p.centres} /></Card></div>
                <div className="grid gap-4"><Card area="centres" title="Where they found it" note="People in 30 days"><WayBars rows={p.ways} name={wayName} empty="Nobody has opened it yet." /></Card>
                    <Card area="store" title="Which post works best" note="People in 30 days">{p.posts.length === 0 ? <p>Send a post from the library, and you see here what it brings.</p> : <BarList rows={p.posts.slice(0, 5).map((x) => ({ name: x.title, value: x.people }))} />}<Button quiet icon={Megaphone} className="mt-3" onClick={() => router.visit('/agent/library')}>Choose a post</Button></Card>
                    <Card area="day" title="Ask to join" note="We call them and check the numbers"><List rows={p.asked} id={(a) => String(a.number)} caption="Practices that ask" empty="Nobody asks now." columns={[{ title: 'Practice', cell: (a) => <span><b className="font-head text-lg break-words">{a.name}</b><span className="block text-mute">{a.town}</span></span> }, { title: 'Asked on', cell: (a) => day(a.on) }]} /></Card></div>
            </div>
        </AgentShell>
    );
}
