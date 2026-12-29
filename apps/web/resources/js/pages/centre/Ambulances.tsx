import { askHead, askLook, waited, type AmbulanceBoard } from '@bwm/domain/ambulances';
import { router } from '@inertiajs/react';
import { Ambulance, CircleHelp, Plus, Route, Timer, Truck } from 'lucide-react';
import { clock, NotTheNumber, StatePill, Way, When } from '@/kit/ambulances';
import { FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

/** Every trip that a service drives for this centre, and who still waits for a yes. */
export default function Ambulances({ board: b, ...frame }: CentreFrame & { board: AmbulanceBoard }) {
    const { stale } = useLive('board', b, 20);
    const head = askHead(b);
    const waits = b.open.filter((r) => r.state === 'asked');
    const door = b.parts.find((p) => p.name === 'Answer to the door');
    const series = [{ name: 'Handed over', values: b.weeks.done }, { name: 'Ended before', values: b.weeks.off }];
    return (
        <CentreShell at="ambulances" title="Ambulances" frame={frame}>
            <NotTheNumber numbers={b.emergency} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></div>
                {b.services > 0 && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/ambulances/new')}>Ask for an ambulance</Button>}{b.services === 0 && b.keeps && <Button icon={Ambulance} className="min-h-14 max-sm:w-full" onClick={() => { window.location.href = '/centre/ambulances/services'; }}>Let a service in</Button>}</section>
            <Tiles tiles={[{ area: 'day', icon: CircleHelp, value: String(waits.length), label: 'Wait for a yes', note: waits[0] ? `The longest: ${waited(Math.max(...waits.map((w) => w.minutes)))}` : undefined }, { area: 'centres', icon: Route, value: String(b.open.length - waits.length), label: 'Trips on now' }, { area: 'control', icon: Timer, value: door ? `${door.value} min` : 'None', label: 'Yes until the door', note: 'The middle of 30 days' }, { area: 'money', icon: Truck, value: String(b.old.filter((o) => o.state === 'handed').length), label: 'Handed over', note: '30 days' }]} />
            {b.open.length > 0 && <Card area="day" title="Open" note="Who waits for a yes comes first" className="mt-4"><ol className="grid gap-3 lg:grid-cols-2">{b.open.map((r) => { const nobody = r.state === 'asked' && r.asked.no === r.asked.all; return (
                <li key={r.id} className={`grid content-start gap-3 rounded-2xl border-2 p-4 ${nobody ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
                    <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{r.name}<span className="block font-body text-base font-normal text-mute">Number {r.number}, asked {waited(r.minutes)}</span></h3>{nobody ? <Pill area="store">Nobody can come</Pill> : <StatePill r={r} />}</div>
                    <Way r={r} /><When r={r} />{r.service && <p className="text-mute break-words">{r.service}</p>}{r.state === 'asked' && !nobody && <p className="text-mute">{r.asked.no} of {r.asked.all} said no</p>}
                    <Button className={`${small} justify-self-start max-sm:w-full`} quiet={r.state !== 'asked'} aria-label={`Open number ${r.number}, ${r.name}`} onClick={() => router.visit(`/centre/ambulances/${r.id}`)}>Open</Button>
                </li>); })}</ol></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Trips each week" note="8 weeks" first="Week" labels={b.weeks.labels} series={series}><ColumnChart label="Trips each week" labels={b.weeks.labels} series={series} /></ChartCard>
                <Card area="control" title="How long each part takes" note="The middle, in minutes. Trips for another day are not counted">{b.parts.length === 0 ? <p>No trip has ended yet.</p> : <BarList rows={b.parts} />}</Card>
            </div>
            <Card area="centres" title="Before" note="30 days" className="mt-4"><List rows={b.old} id={(r) => r.id} caption="Trips before" empty="Nothing yet." columns={[
                { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Number {r.number}, {clock(r.at)}</span></span> },
                { title: 'To', cell: (r) => <span className="break-words">{r.to.name}</span> }, { title: 'How it ended', cell: (r) => <span><Pill area={askLook[r.state].area}>{askLook[r.state].words}</Pill>{r.why && <span className="block">{r.why}</span>}</span> },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open number ${r.number}`} onClick={() => router.visit(`/centre/ambulances/${r.id}`)}>Open</Button> }]} /></Card>
            {b.keeps && b.services > 0 && <Card area="setup" title="Services and places" note="Whom you can ask, and from which door" className="mt-4"><div className="flex flex-wrap items-center gap-3"><p className="min-w-48 flex-1">{b.services} {b.services === 1 ? 'service' : 'services'} can be asked today.</p><Button quiet icon={Ambulance} className="max-sm:w-full" onClick={() => { window.location.href = '/centre/ambulances/services'; }}>Services and places</Button></div></Card>}
            <p className="mt-4 text-mute">The times are typed or tapped by the crew. We do not follow a car, and we know no traffic.</p>
        </CentreShell>
    );
}

