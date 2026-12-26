import { callAbout, callEnds, callTitle, type CallBoard, type CallRow } from '@bwm/domain/people-work';
import { router } from '@inertiajs/react';
import { CheckCheck, ListTodo, PhoneCall, PhoneIncoming, PhoneMissed, PhoneOutgoing, Target } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

const ways = { in: PhoneIncoming, out: PhoneOutgoing, missed: PhoneMissed };
const parts: Record<string, string> = { any: '', morning: ', in the morning', afternoon: ', in the afternoon' };

function Line({ c }: { c: CallRow }) {
    return (
        <li className={`flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] p-3.5 ${c.late ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <IconBox icon={ways[c.way]} area={c.way === 'missed' ? 'store' : c.about === 'care' || c.about === 'cover' ? 'support' : 'centres'} />
            <div className="min-w-40 flex-1"><b className="font-head text-lg break-words">{callTitle(c)}</b><p className="break-words text-mute">{c.way === 'missed' && c.about === 'other' ? 'Missed call' : callAbout[c.about]}{c.tries > 0 && `, tried ${c.tries} ${c.tries === 1 ? 'time' : 'times'}`}{c.owner && `, for ${c.owner}`}</p></div>
            {c.state === 'done' ? <Pill area="money">{c.ended ? callEnds[c.ended] : 'Finished'}</Pill> : <Pill area={c.next === null ? 'centres' : c.late ? 'day' : 'setup'}>{c.next === null ? 'On the line' : c.late ? `Call now${parts[c.part]}` : `${day(c.next)}${parts[c.part]}`}</Pill>}
            <Button quiet={!c.late} className={small} aria-label={`Open the call with ${callTitle(c)}`} onClick={() => router.visit(`/centre/calls/${c.id}`)}>Open</Button>
        </li>
    );
}

export default function Calls({ board: b, mayStart, ...frame }: CentreFrame & { board: CallBoard; mayStart: boolean }) {
    const [only, setOnly] = useState<'now' | 'open' | 'done'>('now');
    const n = b.numbers;
    const rows = only === 'done' ? b.done : b.rows.filter((r) => only === 'open' || r.late || r.next === null);
    const series = [{ name: 'Calls that came in', values: b.days.in }, { name: 'Missed and calls back', values: b.days.back }];
    return (
        <CentreShell at="calls" title="Calls" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.now ? `${n.now} ${n.now === 1 ? 'person waits' : 'people wait'} for your call` : 'Nobody waits for a call'}</h2><p className="mt-1 text-lg">First check who it is. Then help. Nothing is recorded.</p></div>
                {mayStart && <Button icon={PhoneCall} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/calls/new')}>A call comes in</Button>}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: PhoneOutgoing, value: String(n.now), label: 'Call now' }, { area: 'centres', icon: ListTodo, value: String(n.open), label: 'Open calls' },
                { area: 'money', icon: CheckCheck, value: String(n.today), label: 'Finished today' }, { area: 'support', icon: Target, value: n.first === null ? 'Soon' : `${n.first}%`, label: 'Helped at once', note: n.first === null ? 'After 5 calls' : 'Last 14 days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="The list" note="Who waits longest stands first">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['now', 'Now'], ['open', 'All open'], ['done', 'Finished']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k text-white' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{rows.map((c) => <Line key={c.id} c={c} />)}</ul> : <p>{only === 'done' ? 'Nothing was finished in the last 7 days.' : 'Nothing is open here.'}</p>}
                </Card>
                <div className="grid gap-4">
                    <ChartCard title="Calls per day" note="Last 14 days" labels={b.days.labels} series={series}><ColumnChart label="Calls per day" labels={b.days.labels} series={series} /></ChartCard>
                    <Card title="What it is about" note="Last 14 days">{b.about.length ? <BarList rows={b.about} /> : <p>No calls yet.</p>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
