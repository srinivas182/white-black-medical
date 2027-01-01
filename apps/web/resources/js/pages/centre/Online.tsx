import type { Area } from '@bwm/design';
import { wants, type OnlineLine, type OnlinePage } from '@bwm/domain/room';
import { router, usePoll } from '@inertiajs/react';
import { CalendarPlus, Check, CircleCheck, Clock, Hourglass, MessageCircle, PlugZap, Send, UserX, Video } from 'lucide-react';
import { useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { NowCard } from '@/kit/NowCard';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Notice, Pill, type Message } from '@/kit/ui';

const states: Record<OnlineLine['state'], [string, Area, typeof Clock]> = { coming: ['Not here yet', 'setup', Clock], waits: ['Waits', 'day', Hourglass], open: ['In the visit', 'centres', Video], done: ['Done', 'money', Check], missed: ['Did not come', 'support', UserX] };

export default function Online({ today, next, calls, numbers, ways, weeks, ends, mayHold, mayConnect, now = null, services = [], ...frame }: CentreFrame & OnlinePage & { mayHold: boolean; mayConnect: boolean }) {
    usePoll(8000, { only: ['today', 'numbers', 'online', 'now'] });
    const [message, setMessage] = useState<Message | null>(null);
    const first = today.find((v) => v.state === 'waits');
    const send = async (v: OnlineLine) => { const got = await ask<{ message: Message }>('POST', `/centre/visits/${v.id}/online/invite`, {}); setMessage(got.ok ? got.data.message : got.message); };
    return (
        <CentreShell at="online" title="Online visits" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{first ? `${first.patient} waits for you` : 'Nobody waits online'}</h2><p className="mt-1 text-lg">{first ? `${first.waited ? `For ${first.waited} ${first.waited === 1 ? 'minute' : 'minutes'}` : 'Has just come'}, booked for ${first.time} with ${first.person}.` : 'This page looks again by itself. Patients can come in half an hour before their time.'}</p></div>
                {frame.new.includes('my-hours') && mayHold && <Button quiet icon={Clock} className="max-sm:w-full" onClick={() => router.visit('/centre/hours')}>My hours</Button>}
                {first && mayHold && <Button icon={Video} className="min-h-14 max-sm:w-full lg:text-xl" onClick={() => router.visit(`/centre/visits/${first.id}/online`)}>Open the room</Button>}
            </section>
            {!calls && <section data-area="day" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><PlugZap aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>No call service yet.</b> Waiting room, chat and photos work. For the voice, call the patient by phone.</p>{mayConnect && <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/integrations')}>Connect one</Button>}</section>}
            {frame.new.includes('my-hours') && mayHold && <NowCard key={String(now?.until)} now={now} services={services} />}
            <div className="mt-4"><Notice message={message} /></div>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(numbers.waiting), label: 'Wait now' }, { area: 'centres', icon: Video, value: String(numbers.today), label: 'Online today' },
                { area: 'control', icon: Clock, value: numbers.wait === null ? 'None' : `${numbers.wait} min`, label: 'Usual wait', note: 'Last 30 days' }, { area: 'money', icon: CircleCheck, value: numbers.enough === null ? 'None' : `${numbers.enough}%`, label: 'Online was enough', note: 'The others had to come in' },
            ]} />
            <Card title="Today" className="mt-4"><List rows={today} id={(v) => v.id} caption="Online visits of today" empty="No online visit today. Patients book them like other visits, when the service is open for booking." columns={[
                { title: 'Patient', cell: (v) => <span><b className="font-head text-lg break-words">{v.patient}</b><span className="block text-mute break-words">{v.time}, {v.person}</span></span> },
                { title: 'State', cell: (v) => <span className="flex flex-wrap gap-1.5"><Pill area={states[v.state][1]} icon={states[v.state][2]}>{states[v.state][0]}{v.state === 'waits' && v.waited !== null && ` ${v.waited} min`}</Pill>{v.state === 'waits' && !v.there && <Pill area="support">Page is closed</Pill>}</span> },
                { title: 'Wants', cell: (v) => (v.want ? wants[v.want].title : 'Not said yet') },
                { title: '', right: true, cell: (v) => <span className="flex flex-wrap justify-end gap-2">{['coming', 'waits'].includes(v.state) && (v.linked ? <Button quiet icon={Send} className="!min-h-11" aria-label={`Send the link to ${v.patient}`} onClick={() => void send(v)}>Send link</Button> : <Button quiet className="!min-h-11" aria-label={`${v.patient} has no app yet: open the file`} onClick={() => router.visit(`/centre/patients/${v.patientId}`)}>No app yet</Button>)}{mayHold && <Button quiet={v.state !== 'waits'} icon={v.state === 'done' ? MessageCircle : Video} className="!min-h-11" aria-label={`Open the room of ${v.patient}`} onClick={() => router.visit(`/centre/visits/${v.id}/online`)}>{v.state === 'done' ? 'Read' : 'Open'}</Button>}</span> },
            ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Online visits per week" note="Finished ones" labels={weeks.labels} series={[{ name: 'Online', values: weeks.online }]}><ColumnChart label="Online visits per week" labels={weeks.labels} series={[{ name: 'Online', values: weeks.online }]} /></ChartCard>
                <Card title="How they talked" note="Last 30 days">{ways.length ? <BarList rows={ways} /> : <p>It starts with the first online visit.</p>}</Card>
                <Card title="How it ended" note="Last 30 days">{ends.length ? <BarList rows={ends} /> : <p>It starts with the first online visit.</p>}</Card>
                <Card title="Next days" action={frame.can.book ? <Button quiet icon={CalendarPlus} className="!min-h-11" onClick={() => router.visit('/centre/patients')}>Book</Button> : undefined}>{next.length === 0 ? <p>Nothing booked.</p> : <ul className="grid gap-2.5">{next.map((n) => <li key={n.id} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2.5 last:border-0"><b className="break-words">{n.patient}</b><span>{day(n.day)}, {n.time}, {n.person}</span></li>)}</ul>}</Card>
            </div>
        </CentreShell>
    );
}
