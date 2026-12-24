import { CalendarDays, CalendarPlus, Check, FileText, FlaskConical, HeartPulse, House, MapPin, Pill as PillIcon, Stethoscope, Wallet } from 'lucide-react';
import { useState } from 'react';
import { Book } from '@/kit/Book';
import { ChartCard, LineChart } from '@/kit/charts';
import { Flower, type Petal } from '@/kit/Flower';
import { Pay } from '@/kit/Pay';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Notice, Pill, type Message } from '@/kit/ui';
import { centre, doctorOf, history, methodLabel, now, patientOf, pressure, rand, today } from '@/visit/sample';
import { step, useVisits } from '@/visit/store';
import { checkIn, pay, stages, type Stage, type Visit } from '@/visit/visit';

type Key = 'home' | 'book' | 'records' | 'pay';
const me = patientOf('p1');
const help = [
    { question: 'How do I book a visit?', answer: 'Tap Book, choose the doctor, choose a time and write why you want to come.' },
    { question: 'Who can see my records?', answer: 'Only a doctor you say yes to. You can stop it at any time.' },
    { question: 'Who do I pay?', answer: 'You pay the centre or doctor directly. The app is free for you.' },
];
const kindIcon = { Visit: Stethoscope, Medicine: PillIcon, Result: FlaskConical } as const;
const kindArea = { Visit: 'centres', Medicine: 'support', Result: 'setup' } as const;

const words: Record<Stage, (v: Visit) => { title: string; text: string }> = {
    booked: (v) => ({ title: `Your visit is at ${v.time}`, text: `${doctorOf(v.doctorId).name}, ${v.type === 'video' ? 'video visit' : centre}. Tell us when you arrive.` }),
    arrived: () => ({ title: 'We know you are here', text: 'Take a seat. The nurse will call you for a few quick checks.' }),
    ready: (v) => ({ title: 'You are next for the doctor', text: `Your checks are done. ${doctorOf(v.doctorId).short} will call you.` }),
    'with-doctor': (v) => ({ title: `You are with ${doctorOf(v.doctorId).short}`, text: 'Ask anything you like. Notes will be in your records after the visit.' }),
    'to-pay': (v) => ({ title: 'One last step: pay', text: `${rand(doctorOf(v.doctorId).priceCents)} to ${centre}. Pay here or at the front desk.` }),
    done: () => ({ title: 'All done, thank you', text: 'Your notes are in your records.' }),
};

export default function Patient() {
    const [at, go] = useState<Key>('home');
    const [message, setMessage] = useState<Message | null>(null);
    const [from, setFrom] = useState('All doctors');
    const mine = useVisits().filter((v) => v.patientId === me.id);
    const visit = mine.at(-1);
    const toPay = mine.filter((v) => v.stage === 'to-pay');
    const menu: MenuItem<Key>[] = [
        { key: 'home', label: 'Home', icon: House, area: 'day' },
        { key: 'book', label: 'Book', icon: CalendarPlus, area: 'support' },
        { key: 'records', label: 'Records', icon: FileText, area: 'centres' },
        { key: 'pay', label: 'Pay', icon: Wallet, area: 'money', count: toPay.length },
    ];
    const open = (key: Key) => { setMessage(null); go(key); };

    const order = visit ? stages.findIndex((s) => s.key === visit.stage) : -1;
    const petals: Petal[] = [
        { icon: CalendarDays, label: 'Book', area: 'support', done: order >= 0 },
        { icon: MapPin, label: 'Arrive', area: 'centres', done: order >= 1 },
        { icon: HeartPulse, label: 'Nurse', area: 'store', done: order >= 2 },
        { icon: Stethoscope, label: 'Doctor', area: 'control', done: order >= 4 },
        { icon: Wallet, label: 'Pay', area: 'money', done: order >= 5 },
    ];
    const count = petals.filter((p) => p.done).length;
    const text = visit ? words[visit.stage](visit) : { title: 'How are you today?', text: 'Book a visit at the centre or by video. It takes about a minute.' };
    const arrive = () => {
        if (!visit) return;
        const r = step((all) => checkIn(all, visit.id, now));
        setMessage(r.ok ? { kind: 'done', title: 'You are checked in', text: 'The front desk and the nurse can see that you are here.' } : { kind: 'stopped', title: 'Not checked in', text: r.reason });
    };
    const action = !visit || visit.stage === 'done' ? { label: 'Book a visit', icon: CalendarPlus, run: () => open('book') }
        : visit.stage === 'booked' ? { label: 'I am here', icon: MapPin, run: arrive }
        : visit.stage === 'to-pay' ? { label: 'Pay now', icon: Wallet, run: () => open('pay') } : undefined;

    const notes = mine.filter((v) => v.note).map((v) => ({ date: 'Today', doctor: doctorOf(v.doctorId).name, place: centre, title: v.note!, kind: 'Visit' }));
    const records = [...notes, ...history];
    const sources = ['All doctors', ...new Set(records.map((r) => r.doctor))];
    const shown = records.filter((r) => from === 'All doctors' || r.doctor === from);

    return (
        <Shell demo menu={menu} at={at} go={open} person={me.name} help={help} title={{ home: `Hello, ${me.name.split(' ')[0]}`, book: 'Book a visit', records: 'My records', pay: 'Pay' }[at]} under={{ home: today, book: 'Three short steps', records: 'From every doctor, in one place', pay: 'You pay the centre directly' }[at]}>
            <Notice message={message} />
            {at === 'home' && (
                <>
                    <Welcome {...text} action={action} flower={<Flower petals={petals} now={petals.findIndex((p) => !p.done)} value={`${count} of 5`} caption="steps done" />} />
                    <Tiles tiles={[
                        { area: 'centres', icon: HeartPulse, value: '129 / 83', label: 'Blood pressure', note: 'Measured today at home', trend: pressure.upper },
                        { area: 'support', icon: PillIcon, value: '9 left', label: 'Amlodipine', note: 'Ask for more by Friday', trend: [30, 25, 20, 14, 9] },
                        { area: 'store', icon: CalendarDays, value: visit && visit.stage !== 'done' ? visit.time : 'None', label: 'Next visit', note: visit && visit.stage !== 'done' ? doctorOf(visit.doctorId).short : 'Book when you need one' },
                        { area: 'money', icon: Wallet, value: rand(toPay.reduce((n, v) => n + doctorOf(v.doctorId).priceCents, 0)), label: 'To pay', note: toPay.length ? 'After your visit' : 'Nothing open' },
                    ]} />
                    <div className="mt-4 grid gap-4 lg:grid-cols-2">
                        <ChartCard title="My blood pressure" note="It went down over the last six months" first="Month" labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]}>
                            <LineChart label="Blood pressure per month" from={60} labels={pressure.labels} series={[{ name: 'Upper', values: pressure.upper }, { name: 'Lower', values: pressure.lower }]} />
                        </ChartCard>
                        <Card title="Latest in my records" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => open('records')}>See all</Button>}>
                            <ul className="grid gap-3">
                                {records.slice(0, 4).map((r) => {
                                    const kind = r.kind as keyof typeof kindIcon;
                                    return <li key={r.title} className="flex items-center gap-3"><IconBox icon={kindIcon[kind]} area={kindArea[kind]} /><span><b className="font-head text-lg">{r.title}</b><span className="block text-mute">{r.doctor}, {r.date}</span></span></li>;
                                })}
                            </ul>
                        </Card>
                    </div>
                </>
            )}
            {at === 'book' && <Card className="lg:p-7"><Book patientId={me.id} who="patient" onBooked={(v) => { go('home'); setMessage({ kind: 'done', title: 'Your visit is booked', text: `${doctorOf(v.doctorId).name}, ${today}, ${v.time}.` }); }} /></Card>}
            {at === 'records' && (
                <>
                    <div className="mb-4 flex flex-wrap gap-2" role="group" aria-label="Show records from">
                        {sources.map((s) => <button key={s} type="button" aria-pressed={from === s} onClick={() => setFrom(s)} className={`min-h-11 rounded-full px-4 font-semibold ${from === s ? 'bg-k text-white' : 'bg-k-tint text-k-ink'}`}>{s}</button>)}
                    </div>
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {shown.map((r) => {
                            const kind = r.kind as keyof typeof kindIcon;
                            return (
                                <li key={r.title + r.date} data-area={kindArea[kind]} className="flex flex-wrap items-start gap-3.5 rounded-3xl bg-k-tint p-4">
                                    <IconBox icon={kindIcon[kind]} />
                                    <span className="min-w-40 flex-1"><b className="block font-head text-xl">{r.title}</b><span className="block">{r.doctor}</span><span className="block text-mute">{r.place}, {r.date}</span></span>
                                    <Pill area={kindArea[kind]}>{r.kind}</Pill>
                                </li>
                            );
                        })}
                    </ul>
                </>
            )}
            {at === 'pay' && (
                <Card className="lg:max-w-2xl lg:p-7">
                    {toPay[0] ? (
                        <Pay verb="Pay" visit={toPay[0]} methods={['card', 'transfer', 'medical-aid']} onPay={(m) => {
                            const r = step((all) => pay(all, toPay[0]!.id, m));
                            setMessage(r.ok ? { kind: 'done', title: m === 'medical-aid' ? 'Sent to your medical aid' : 'Payment received', text: `${methodLabel[m]}, to ${centre}. This is a test: no real money moved.` } : { kind: 'stopped', title: 'Not paid', text: r.reason });
                        }} />
                    ) : (
                        <div className="flex flex-wrap items-center gap-4"><IconBox icon={Check} area="money" /><p className="min-w-52 flex-1 text-lg"><b className="font-head">Nothing to pay.</b> After a visit the amount shows here.</p></div>
                    )}
                </Card>
            )}
        </Shell>
    );
}
