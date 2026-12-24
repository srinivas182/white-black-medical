import { Activity, ClipboardCheck, Clock, Droplets, HeartPulse, Save, Sun, Thermometer, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Notice, Pill, type Message } from '@/kit/ui';
import { centre, doctorOf, now, patientOf, pressure, today } from '@/visit/sample';
import { step, useVisits } from '@/visit/store';
import { saveVitals, waited, waiting, type Visit, type Vitals } from '@/visit/visit';

type Key = 'day' | 'checks';
const help = [
    { question: 'Who do I call next?', answer: 'The person who has waited longest is always on top.' },
    { question: 'I typed a wrong number', answer: 'You can change it until you tap Save. Numbers that are not possible are stopped.' },
];
const fields = [
    { key: 'upper', label: 'Blood pressure, upper', unit: 'mmHg', icon: HeartPulse, area: 'support' },
    { key: 'lower', label: 'Blood pressure, lower', unit: 'mmHg', icon: HeartPulse, area: 'support' },
    { key: 'pulse', label: 'Pulse', unit: 'per minute', icon: Activity, area: 'control' },
    { key: 'temperature', label: 'Temperature', unit: '°C', icon: Thermometer, area: 'store' },
    { key: 'oxygen', label: 'Oxygen', unit: '%', icon: Droplets, area: 'setup' },
] as const;

function Checks({ visit, onSaved }: { visit: Visit; onSaved: (v: Visit) => void }) {
    const [problem, setProblem] = useState<Message | null>(null);
    const save = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const data = new FormData(e.currentTarget);
        const number = (k: string) => { const t = String(data.get(k) ?? '').trim().replace(',', '.'); return t === '' ? Number.NaN : Number(t); };
        const vitals = Object.fromEntries(fields.map((f) => [f.key, number(f.key)])) as unknown as Vitals;
        const r = step((all) => saveVitals(all, visit.id, vitals));
        if (r.ok) onSaved(r.visit);
        else setProblem({ kind: 'stopped', title: 'Check one number', text: r.reason });
    };
    return (
        <form onSubmit={save} noValidate>
            <Notice message={problem} />
            <div className="grid gap-4 sm:grid-cols-2">
                {fields.map((f) => (
                    <div key={f.key} data-area={f.area} className="flex items-end gap-3 rounded-3xl bg-k-tint p-4">
                        <IconBox icon={f.icon} />
                        <div className="min-w-0 flex-1"><Field label={f.label} unit={f.unit} htmlFor={f.key}><input id={f.key} name={f.key} inputMode="decimal" autoComplete="off" className="num !text-2xl" /></Field></div>
                    </div>
                ))}
            </div>
            <Button type="submit" icon={Save} className="mt-4 w-full">Save and send to the doctor</Button>
        </form>
    );
}

export default function Nurse() {
    const [at, go] = useState<Key>('day');
    const [chosen, choose] = useState<string | null>(null);
    const [message, setMessage] = useState<Message | null>(null);
    const visits = useVisits();
    const queue = waiting(visits, 'arrived');
    const ready = visits.filter((v) => v.vitals);
    const visit = queue.find((v) => v.id === chosen) ?? queue[0];
    const menu: MenuItem<Key>[] = [
        { key: 'day', label: 'My day', icon: Sun, area: 'store' },
        { key: 'checks', label: 'Checks', icon: HeartPulse, area: 'support', count: queue.length },
    ];
    const show = (key: Key) => { setMessage(null); go(key); };
    const start = (id: string) => { choose(id); show('checks'); };
    const person = visit && patientOf(visit.patientId);

    return (
        <Shell demo menu={menu} at={at} go={show} person="Thandi Radebe" help={help} under={today} place={centre} title={at === 'day' ? 'My day' : 'Checks before the doctor'}>
            <Notice message={message} />
            {at === 'day' && (
                <>
                    <Welcome
                        title={visit ? `Call ${person!.name}` : 'Nobody is waiting for you'}
                        text={visit ? `${person!.name.split(' ')[0]} has waited ${waited(visit, now)} minutes for ${doctorOf(visit.doctorId).short}.` : 'New people show here as soon as reception checks them in.'}
                        action={visit && { label: 'Start the checks', icon: HeartPulse, run: () => start(visit.id) }}
                        flower={<Flower petals={fields.map((f) => ({ icon: f.icon, label: f.label, area: f.area, done: !visit }))} value={String(queue.length)} caption={queue.length === 1 ? 'person waiting' : 'people waiting'} />}
                    />
                    <Tiles tiles={[
                        { area: 'store', icon: Users, value: String(queue.length), label: 'Waiting for checks', note: 'Longest wait first' },
                        { area: 'support', icon: Clock, value: visit ? `${waited(visit, now)} min` : '0 min', label: 'Longest wait', note: person?.name ?? 'Nobody waiting' },
                        { area: 'money', icon: ClipboardCheck, value: String(ready.length), label: 'Checks done today', note: 'All with the doctor', trend: [0, 1, 2, 3, ready.length] },
                        { area: 'control', icon: Activity, value: '6 min', label: 'Usual time per check', note: '1 minute less than last week', trend: [8, 8, 7, 7, 6] },
                    ]} />
                    <div className="mt-4 grid gap-4 lg:grid-cols-2">
                        <Card title="Who is waiting">
                            {queue.length === 0 && <p>Nobody. Take a breath.</p>}
                            <ul className="grid gap-2.5">
                                {queue.map((v) => (
                                    <li key={v.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5">
                                        <span className="num grid size-14 place-items-center rounded-2xl bg-white text-xl text-k-ink">{waited(v, now)}<small className="font-sans text-sm font-normal">min</small></span>
                                        <span className="min-w-36 flex-1"><b className="block font-head text-lg">{patientOf(v.patientId).name}</b><span>{v.reason}, {doctorOf(v.doctorId).short}</span></span>
                                        <Button className="max-sm:w-full" onClick={() => start(v.id)} aria-label={`Start checks for ${patientOf(v.patientId).name}`}>Start</Button>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                        <Card title="Minutes since arrival" note="Everyone still in the centre" area="support"><BarList format={(n) => `${n} min`} rows={visits.filter((v) => ['arrived', 'ready', 'with-doctor'].includes(v.stage)).map((v) => ({ name: patientOf(v.patientId).name, value: waited(v, now) })).sort((a, b) => b.value - a.value)} /></Card>
                    </div>
                </>
            )}
            {at === 'checks' && (visit && person ? (
                <div className="grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                    <Card title={person.name} note={`${person.age} years, ${visit.reason.toLowerCase()}, for ${doctorOf(visit.doctorId).short}`}>
                        <p className="mb-4"><Pill area={person.allergies === 'None known' ? 'money' : 'day'}>Allergies: {person.allergies}</Pill></p>
                        <Checks key={visit.id} visit={visit} onSaved={(v) => { go('day'); setMessage({ kind: 'done', title: `${patientOf(v.patientId).name} is ready`, text: `${doctorOf(v.doctorId).short} can see the numbers now.` }); }} />
                    </Card>
                    {person.id === 'p1' ? (
                        <ChartCard title="Earlier blood pressure" note="Last six months" first="Month" labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]}><LineChart label="Earlier blood pressure" from={60} labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]} /></ChartCard>
                    ) : <Card title="Earlier numbers"><p>First visit here. The numbers you save today start the line.</p></Card>}
                </div>
            ) : <Card title="Nobody is waiting"><p>New people show here as soon as reception checks them in.</p></Card>)}
        </Shell>
    );
}
