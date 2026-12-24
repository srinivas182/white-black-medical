import { CheckCheck, ClipboardList, Clock, FileText, HeartPulse, Pill as PillIcon, ShieldAlert, Stethoscope, Sun, Users } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { List } from '@/kit/List';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { StagePill } from '@/kit/StagePill';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, Pill, type Message } from '@/kit/ui';
import { centre, doctorOf, now, patientOf, pressure, today } from '@/visit/sample';
import { step, useVisits } from '@/visit/store';
import { finishVisit, startVisit, waited, waiting, type Visit } from '@/visit/visit';

type Key = 'day' | 'visit';
const me = doctorOf('d1');
const help = [
    { question: 'How do I open the next visit?', answer: 'On My day, tap the big button. People are ready when the nurse has done the checks.' },
    { question: 'Can I change a finished visit?', answer: 'No. You add a new note. The first one always stays.' },
];
const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const seen = [24, 27, 25, 28, 26, 12];

export default function Doctor() {
    const [at, go] = useState<Key>('day');
    const [message, setMessage] = useState<Message | null>(null);
    const [note, setNote] = useState('');
    const [plan, setPlan] = useState('');
    const mine = useVisits().filter((v) => v.doctorId === me.id);
    const open = mine.find((v) => v.stage === 'with-doctor');
    const ready = waiting(mine, 'ready');
    const next = open ?? ready[0];
    const finished = mine.filter((v) => ['to-pay', 'done'].includes(v.stage)).length;
    const menu: MenuItem<Key>[] = [
        { key: 'day', label: 'My day', icon: Sun, area: 'control' },
        { key: 'visit', label: 'Visit', icon: Stethoscope, area: 'centres', count: ready.length },
    ];
    const show = (key: Key) => { setMessage(null); go(key); };
    const start = (v: Visit) => {
        if (v.stage === 'with-doctor') return show('visit');
        const r = step((all) => startVisit(all, v.id));
        if (r.ok) { setNote(''); setPlan(''); show('visit'); } else setMessage({ kind: 'stopped', title: 'Not opened', text: r.reason });
    };
    const finish = () => {
        if (!open) return;
        const r = step((all) => finishVisit(all, open.id, note, plan));
        if (!r.ok) return setMessage({ kind: 'stopped', title: 'Not finished yet', text: r.reason });
        setNote(''); setPlan(''); go('day');
        setMessage({ kind: 'done', title: 'Visit finished', text: `${patientOf(open.patientId).name} can pay and go home. Real signing comes with the prescription sprint.` });
    };
    const person = open && patientOf(open.patientId);
    const name = next && patientOf(next.patientId).name;

    return (
        <Shell demo menu={menu} at={at} go={show} person={me.name} help={help} under={today} place={centre} title={at === 'day' ? 'My day' : person ? person.name : 'Visit'}>
            <Notice message={message} />
            {at === 'day' && (
                <>
                    <Welcome
                        title={next ? (open ? `${name} is with you` : `${name} is ready`) : 'Nobody is ready yet'}
                        text={next ? `${next.reason}. The nurse has done the checks.` : 'The nurse sends the next person as soon as the checks are done.'}
                        action={next && { label: open ? 'Go back to the visit' : 'Open the visit', icon: Stethoscope, run: () => start(next) }}
                        flower={<Flower petals={mine.slice(0, 8).map((v, i) => ({ icon: Users, label: `${v.time} ${patientOf(v.patientId).name}`, area: (['centres', 'support', 'store', 'setup', 'control', 'money', 'centres', 'support'] as const)[i]!, done: ['to-pay', 'done'].includes(v.stage) }))} now={mine.findIndex((v) => v.id === next?.id)} value={`${finished} of ${mine.length}`} caption="visits finished" />}
                    />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(ready.length), label: 'Ready for you', note: ready[0] ? `Waiting ${waited(ready[0], now)} min` : 'Nobody waiting' },
                        { area: 'money', icon: CheckCheck, value: String(finished), label: 'Finished today', note: `${mine.length - finished} to go`, trend: [0, 0, 1, 2, finished] },
                        { area: 'store', icon: Clock, value: '14 min', label: 'Usual visit', note: 'Same as last week', trend: [15, 14, 15, 13, 14] },
                        { area: 'support', icon: ClipboardList, value: '3', label: 'Results to read', note: 'Opens in the results sprint' },
                    ]} />
                    <div className="mt-4 grid gap-4 min-[1400px]:grid-cols-[2.4fr_1fr]">
                        <Card title="My patients today">
                            <List rows={mine} id={(v) => v.id} caption="My patients today" empty="No visits today." columns={[
                                { title: 'Name', cell: (v) => <b className="font-head text-lg">{patientOf(v.patientId).name}</b> },
                                { title: 'Time', cell: (v) => <span className="tabular-nums">{v.time}</span> },
                                { title: 'Reason', cell: (v) => v.reason },
                                { title: 'Step', cell: (v) => <StagePill stage={v.stage} /> },
                                { title: '', right: true, cell: (v) => (v.stage === 'ready' || v.stage === 'with-doctor' ? <Button className="!min-h-11" onClick={() => start(v)} aria-label={`Open the visit of ${patientOf(v.patientId).name}`}>Open</Button> : null) },
                            ]} />
                        </Card>
                        <ChartCard title="Visits last week" note="142 in total, busiest on Thursday" labels={days} series={[{ name: 'Visits', values: seen }]}><ColumnChart label="Visits per day last week" labels={days} series={[{ name: 'Visits', values: seen }]} /></ChartCard>
                    </div>
                </>
            )}
            {at === 'visit' && (open && person ? (
                <div className="grid items-start gap-4 xl:grid-cols-[1fr_1.15fr]">
                    <div className="grid min-w-0 gap-4">
                        <section className="hero rounded-3xl p-5">
                            <h2 className="text-2xl">{open.reason}</h2>
                            <p className="mt-1">{person.age} years, {person.cover.toLowerCase()}</p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <span className="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 font-semibold"><ShieldAlert size={18} aria-hidden />Allergies: {person.allergies}</span>
                                {person.medicines.map((m) => <span key={m} className="inline-flex items-center gap-2 rounded-2xl bg-white px-3.5 py-1.5 font-semibold"><PillIcon size={18} aria-hidden className="shrink-0" />{m}</span>)}
                            </div>
                            {open.vitals && (
                                <dl className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                    {[['Blood pressure', `${open.vitals.upper}/${open.vitals.lower}`], ['Pulse', open.vitals.pulse], ['Temperature', `${open.vitals.temperature}°`], ['Oxygen', `${open.vitals.oxygen}%`]].map(([k, v]) => <div key={k} className="rounded-2xl bg-white p-3"><dt className="text-mute">{k}</dt><dd className="num mt-1 text-2xl">{v}</dd></div>)}
                                </dl>
                            )}
                        </section>
                        {person.id === 'p1' ? (
                            <ChartCard title="Blood pressure" note="Six months, falling" first="Month" labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]}><LineChart label="Blood pressure per month" from={60} labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]} /></ChartCard>
                        ) : <Card title="Earlier records"><p className="mb-3">Records from other doctors open only after the patient says yes.</p><Pill area="control" icon={FileText}>Ask for a code: built in the records sprint</Pill></Card>}
                    </div>
                    <Card title="Today’s visit" className="lg:p-6">
                        <div className="grid gap-4">
                            <Field label="What did you find?" htmlFor="note"><textarea id="note" rows={7} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
                            <Field label="What happens next?" htmlFor="plan"><textarea id="plan" rows={4} value={plan} onChange={(e) => setPlan(e.target.value)} placeholder="Medicine, tests, when to come back" /></Field>
                            <Button icon={CheckCheck} className="min-h-14" onClick={finish}>Finish the visit</Button>
                        </div>
                    </Card>
                </div>
            ) : <Card title="No visit is open" note="Open the next person from My day."><Button icon={HeartPulse} onClick={() => show('day')}>Go to My day</Button></Card>)}
        </Shell>
    );
}
