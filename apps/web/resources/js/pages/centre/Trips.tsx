import { newKey } from '@bwm/domain/bill';
import type { TripBoard, TripRow } from '@bwm/domain/trips';
import { router } from '@inertiajs/react';
import { Ambulance, CircleCheck, Hospital, Siren, Timer } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/imaging';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { TripPill } from '@/kit/trips';
import { Button, Card, Pill } from '@/kit/ui';

const open = (t: TripRow) => router.visit(`/centre/trips/${t.id}`);

/** Who is on the way now, what was handed over, and how long each part takes. */
export default function Trips({ board: b, ...frame }: CentreFrame & { board: TripBoard }) {
    const [busy, setBusy] = useState(false);
    const [all, setAll] = useState(false);
    const key = useRef('');
    // Somebody who is on the way comes up by itself.
    useEffect(() => { const timer = setInterval(() => { if (!document.hidden) router.reload({ only: ['board'] }); }, 15_000); return () => clearInterval(timer); }, []);
    const n = b.numbers;
    const series = [{ name: 'Trips', values: b.weeks.values }];
    const begin = () => { key.current ||= newKey(); router.post('/centre/trips', { key: key.current, started: new Date().toISOString(), lines: [] }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) }); };
    return (
        <CentreShell at="trips" title="Emergencies" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.coming ? `${n.coming} ${n.coming === 1 ? 'patient comes' : 'patients come'} to us` : n.on ? `${n.on} ${n.on === 1 ? 'trip is' : 'trips are'} on now` : 'Nobody is on the way'}</h2><p className="mt-1 text-lg">Each patient is handed over once, to a person with a name.</p></div>
                <Button icon={Siren} className="min-h-16 text-xl max-sm:w-full" disabled={busy} onClick={begin}>Begin a trip</Button>
            </section>
            <Tiles tiles={[{ area: 'store', icon: Ambulance, value: String(n.on), label: 'On now' }, { area: 'support', icon: Hospital, value: String(n.coming), label: 'Come to us' }, { area: 'money', icon: CircleCheck, value: String(n.handed), label: 'Handed over', note: 'Last 30 days' }, { area: 'centres', icon: Timer, value: n.whole === null ? 'None' : `${n.whole} min`, label: 'Patient to handover', note: 'The middle of 30 days' }]} />
            {b.open.length > 0 && <Card area="store" title="Now" note="Whoever comes to us first stands on top" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{b.open.map((t) => (
                <li key={t.id}><button type="button" onClick={() => open(t)} className={`flex w-full flex-wrap items-start gap-3 rounded-2xl border-2 p-4 text-left ${t.toUs ? 'border-k bg-k-tint' : 'border-line'}`}>
                    <span className="min-w-40 flex-1"><b className="block font-head text-xl break-words">{t.name}{t.age && `, ${t.age}`}</b><span className="block text-mute">Trip {t.number}, {t.crew}, since {t.started.slice(11)}</span></span><TripPill t={t} /></button></li>
            ))}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Before" note="The newest first">
                    <List rows={all ? b.old : b.old.slice(0, 8)} id={(t) => t.id} caption="Trips that ended" empty="No trip has ended yet." columns={[
                        { title: 'Patient', cell: (t) => <span><b className="font-head text-lg break-words">{t.name}</b><span className="block text-mute">Trip {t.number}, {when(t.started)}</span></span> },
                        { title: 'What happened', cell: (t) => <span className="flex flex-wrap gap-2"><TripPill t={t} />{t.late && <Pill area="day">Lines came later</Pill>}</span> },
                        { title: 'Taken over by', cell: (t) => (t.taken ? <span className="break-words">{t.taken.name}, {t.taken.place}</span> : <span className="text-mute">Nobody</span>) },
                        { title: '', right: true, cell: (t) => <Button quiet className={small} aria-label={`Open trip ${t.number}`} onClick={() => open(t)}>Open</Button> },
                    ]} />
                    {!all && b.old.length > 8 && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setAll(true)}>Show {b.old.length - 8} more</Button>}
                </Card>
                <div className="grid min-w-0 gap-4">
                    <Card title="How long each part takes" note="The middle of the last 30 days, in minutes">{b.parts.length ? <BarList rows={b.parts} format={(m) => `${m} min`} /> : <p>It comes when crews tap the times.</p>}</Card>
                    <ChartCard title="Trips per week" note="Last 8 weeks" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="Trips per week" labels={b.weeks.labels} series={series} /></ChartCard>
                </div>
            </div>
        </CentreShell>
    );
}
