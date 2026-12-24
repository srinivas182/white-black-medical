import { CalendarDays, CalendarPlus, Clock, HeartPulse, MapPin, Stethoscope, Sun, UserRoundCheck, Users, Wallet } from 'lucide-react';
import { useState } from 'react';
import { Book } from '@/kit/Book';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Flower } from '@/kit/Flower';
import { List } from '@/kit/List';
import { Pay } from '@/kit/Pay';
import { Shell, Welcome, type MenuItem } from '@/kit/Shell';
import { StagePill } from '@/kit/StagePill';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, type Message } from '@/kit/ui';
import { centre, doctorOf, hours, methodLabel, now, patientOf, patients, rand, today } from '@/visit/sample';
import { step, useVisits } from '@/visit/store';
import { checkIn, pay, waited, waiting, type Visit } from '@/visit/visit';

type Key = 'day' | 'book' | 'diary' | 'money';
const help = [
    { question: 'How do I check someone in?', answer: 'On My day, find the name and tap Check in. The nurse sees it at once.' },
    { question: 'Somebody came without booking', answer: 'Tap Book, choose the person and take the first open time.' },
    { question: 'Where does the money go?', answer: 'Into the centre’s own account, never through the platform.' },
];

export default function Reception() {
    const [at, go] = useState<Key>('day');
    const [message, setMessage] = useState<Message | null>(null);
    const [who, setWho] = useState('p1');
    const [paying, setPaying] = useState<string | null>(null);
    const visits = useVisits();
    const inside = visits.filter((v) => ['arrived', 'ready'].includes(v.stage));
    const longest = [...inside].sort((a, b) => waited(b, now) - waited(a, now))[0];
    const toCome = visits.filter((v) => v.stage === 'booked').sort((a, b) => a.time.localeCompare(b.time));
    const toPay = waiting(visits, 'to-pay');
    const open = toPay.find((v) => v.id === paying) ?? toPay[0];
    const next = toCome[0];
    const menu: MenuItem<Key>[] = [
        { key: 'day', label: 'My day', icon: Sun, area: 'centres' },
        { key: 'book', label: 'Book', icon: CalendarPlus, area: 'support' },
        { key: 'diary', label: 'Diary', icon: CalendarDays, area: 'control' },
        { key: 'money', label: 'Money', icon: Wallet, area: 'money', count: toPay.length },
    ];
    const show = (key: Key) => { setMessage(null); go(key); };
    const arrive = (v: Visit) => {
        const r = step((all) => checkIn(all, v.id, now));
        setMessage(r.ok ? { kind: 'done', title: `${patientOf(v.patientId).name} is checked in`, text: 'The nurse can see it now.' } : { kind: 'stopped', title: 'Not checked in', text: r.reason });
    };
    const act = (v: Visit) => (v.stage === 'booked' ? <Button icon={UserRoundCheck} className="!min-h-11" onClick={() => arrive(v)} aria-label={`Check in ${patientOf(v.patientId).name}`}>Check in</Button>
        : v.stage === 'to-pay' ? <Button area="money" icon={Wallet} className="!min-h-11" onClick={() => { setPaying(v.id); show('money'); }} aria-label={`Take payment from ${patientOf(v.patientId).name}`}>Take payment</Button> : null);
    const queue = [...toPay, ...toCome, ...waiting(visits, 'arrived'), ...waiting(visits, 'ready'), ...waiting(visits, 'with-doctor')];
    const doing = [
        { icon: MapPin, label: 'Check in', area: 'centres' as const, n: toCome.length },
        { icon: HeartPulse, label: 'With the nurse', area: 'store' as const, n: waiting(visits, 'arrived').length },
        { icon: Stethoscope, label: 'For the doctor', area: 'control' as const, n: waiting(visits, 'ready').length },
        { icon: Wallet, label: 'To pay', area: 'money' as const, n: toPay.length },
        { icon: CalendarDays, label: 'Diary checked', area: 'support' as const, n: 0 },
    ];
    const methods = visits.filter((v) => v.paidBy);

    return (
        <Shell demo menu={menu} at={at} go={show} person="Busisiwe Nkosi" help={help} under={today} place={centre} title={{ day: 'My day', book: 'Book a visit', diary: 'Diary', money: 'Money' }[at]}>
            <Notice message={message} />
            {at === 'day' && (
                <>
                    <Welcome
                        title={next ? `${patientOf(next.patientId).name} is next` : 'Everyone is checked in'}
                        text={next ? `${next.time} with ${doctorOf(next.doctorId).short}. ${inside.length} people are waiting inside.` : `${inside.length} people are waiting. The desk is up to date.`}
                        action={next ? { label: `Check in ${patientOf(next.patientId).name.split(' ')[0]}`, icon: UserRoundCheck, run: () => arrive(next) } : { label: 'Book a visit', icon: CalendarPlus, run: () => show('book') }}
                        flower={<Flower petals={doing.map((d) => ({ ...d, done: d.n === 0 }))} now={doing.findIndex((d) => d.n > 0)} value={String(doing.reduce((s, d) => s + d.n, 0))} caption="people to help" />}
                    />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(inside.length), label: 'Waiting now', note: 'Inside the centre', trend: [1, 2, 4, 3, inside.length] },
                        { area: 'store', icon: Clock, value: longest ? `${waited(longest, now)} min` : '0 min', label: 'Longest wait', note: longest ? patientOf(longest.patientId).name : 'Nobody is waiting' },
                        { area: 'support', icon: CalendarDays, value: String(toCome.length), label: 'Still to come', note: next ? `Next at ${next.time}` : 'None today' },
                        { area: 'money', icon: Wallet, value: String(toPay.length), label: 'Ready to pay', note: rand(toPay.reduce((n, v) => n + doctorOf(v.doctorId).priceCents, 0)) },
                    ]} />
                    <div className="mt-4 grid gap-4 min-[1400px]:grid-cols-[2.4fr_1fr]">
                        <Card title="People today" note="The ones who need you are on top">
                            <List rows={queue} id={(v) => v.id} caption="People today" empty="Nobody left today. Well done." columns={[
                                { title: 'Name', cell: (v) => <b className="font-head text-lg">{patientOf(v.patientId).name}</b> },
                                { title: 'Time', cell: (v) => <span className="tabular-nums">{v.time}</span> },
                                { title: 'Doctor', cell: (v) => doctorOf(v.doctorId).short },
                                { title: 'Here for', cell: (v) => (v.arrivedAt ? `${waited(v, now)} min` : 'Not here yet') },
                                { title: 'Step', cell: (v) => <StagePill stage={v.stage} /> },
                                { title: '', right: true, cell: act },
                            ]} />
                        </Card>
                        <ChartCard title="People per hour" note="Booked today. The rush is until 11" first="Hour" labels={hours.labels} series={[{ name: 'People', values: hours.people }]}>
                            <ColumnChart label="People per hour" labels={hours.labels} series={[{ name: 'People', values: hours.people }]} now={2} />
                        </ChartCard>
                    </div>
                </>
            )}
            {at === 'book' && (
                <Card className="lg:p-7">
                    <div className="mb-6 max-w-md"><Field label="Who is it for?" htmlFor="who"><select id="who" value={who} onChange={(e) => setWho(e.target.value)}>{patients.map((p) => <option key={p.id} value={p.id}>{p.name}, {p.age}</option>)}</select></Field></div>
                    <Book key={who} patientId={who} who="desk" onBooked={(v) => { go('day'); setMessage({ kind: 'done', title: `${patientOf(v.patientId).name} is booked`, text: `${v.time} with ${doctorOf(v.doctorId).name}.` }); }} />
                </Card>
            )}
            {at === 'diary' && (
                <div className="grid gap-4 lg:grid-cols-3">
                    {(['d1', 'd2', 'd3'] as const).map((id, i) => (
                        <Card key={id} title={doctorOf(id).name} note={doctorOf(id).kind} area={(['centres', 'store', 'support'] as const)[i]}>
                            <ul className="grid gap-2">
                                {visits.filter((v) => v.doctorId === id).sort((a, b) => a.time.localeCompare(b.time)).map((v) => (
                                    <li key={v.id} className="flex items-center gap-3 rounded-2xl bg-k-tint p-3"><span className="num text-lg text-k-ink">{v.time}</span><span className="min-w-0 flex-1"><b className="block">{patientOf(v.patientId).name}</b><span className="block truncate text-mute">{v.reason}</span></span></li>
                                ))}
                                {doctorOf(id).times.filter((t) => !visits.some((v) => v.doctorId === id && v.time === t)).map((t) => <li key={t} className="flex items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-line p-3"><span className="num text-lg text-mute">{t}</span><span className="text-mute">Open</span></li>)}
                            </ul>
                        </Card>
                    ))}
                </div>
            )}
            {at === 'money' && (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Card title={open ? 'Take payment' : 'Nobody has to pay now'} className="lg:p-6">
                        {open ? <Pay key={open.id} visit={open} methods={['card', 'cash', 'transfer', 'medical-aid']} onPay={(m) => {
                            const r = step((all) => pay(all, open.id, m));
                            setMessage(r.ok ? { kind: 'done', title: 'Payment saved', text: `${patientOf(open.patientId).name}, ${methodLabel[m]}. This is a test: no real money moved.` } : { kind: 'stopped', title: 'Not saved', text: r.reason });
                        }} /> : <p>When a doctor finishes a visit, the person shows here.</p>}
                    </Card>
                    <Card title="Paid today" note={`${methods.length} visits, into the centre’s own account`}>
                        <BarList format={rand} rows={(['card', 'cash', 'transfer', 'medical-aid'] as const).map((m) => ({ name: methodLabel[m], value: methods.filter((v) => v.paidBy === m).reduce((n, v) => n + doctorOf(v.doctorId).priceCents, 0) }))} />
                    </Card>
                </div>
            )}
        </Shell>
    );
}
