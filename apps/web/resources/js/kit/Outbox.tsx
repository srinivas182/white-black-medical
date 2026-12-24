import type { Area } from '@bwm/design';
import { CheckCheck, Clock, FlaskConical, MessageSquareText, Send, X, type LucideIcon } from 'lucide-react';
import { BarList, ChartCard, ColumnChart } from './charts';
import { Tiles } from './Tiles';
import { Card, IconBox, Pill } from './ui';

type State = 'waiting' | 'sending' | 'sent' | 'delivered' | 'failed' | 'test';
export interface OutLine { id: string; title: string; to: string; text: string | null; way: string | null; state: State; reason: string | null; at: string }
export interface OutboxData {
    messages: OutLine[]; numbers: { sent: number; waiting: number; failed: number; test: number }; ways: { name: string; value: number }[]; days: { labels: string[]; values: number[] };
}

const states: Record<State, [Area, LucideIcon, string]> = {
    waiting: ['day', Clock, 'Waiting'], sending: ['day', Clock, 'Waiting'], sent: ['centres', Send, 'Sent'], delivered: ['money', CheckCheck, 'Arrived'], failed: ['store', X, 'Not sent'], test: ['setup', FlaskConical, 'Test, not sent'],
};
export function StatePill({ state }: { state: State }) {
    const [area, icon, word] = states[state];
    return <Pill area={area} icon={icon}>{word}</Pill>;
}

/** Everything that was sent, for HQ and for a centre. */
export function Outbox({ messages, numbers: n, ways, days }: OutboxData) {
    return (
        <>
            <Tiles tiles={[
                { area: 'centres', icon: Send, value: String(n.sent), label: 'Sent', note: 'Last 7 days' },
                { area: 'day', icon: Clock, value: String(n.waiting), label: 'Waiting', note: 'Reminders wait until 07:00' },
                { area: 'store', icon: X, value: String(n.failed), label: 'Not sent', note: n.failed ? 'Read why below' : 'Nothing went wrong' },
                { area: 'setup', icon: FlaskConical, value: String(n.test), label: 'Test', note: 'Shown here only' },
            ]} />
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="Messages" note="Per day, last 7 days" labels={days.labels} series={[{ name: 'Messages', values: days.values }]}><ColumnChart label="Messages per day" labels={days.labels} series={[{ name: 'Messages', values: days.values }]} /></ChartCard>
                <Card title="How they went" note="Last 7 days"><BarList rows={ways} /></Card>
            </div>
            <Card title="Newest messages" note="A message never names an illness or a treatment" className="mt-4">
                {messages.length === 0 ? <p>No messages yet.</p> : (
                    <ul className="grid gap-3.5">
                        {messages.map((m) => (
                            <li key={m.id} className="flex items-start gap-3 border-b border-line pb-3.5 last:border-0 last:pb-0">
                                <IconBox icon={MessageSquareText} area={states[m.state][0]} size={36} />
                                <div className="min-w-0 flex-1">
                                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1"><b className="font-head text-lg">{m.title}</b><StatePill state={m.state} /></p>
                                    <p className="wrap-anywhere">{m.text ?? 'We never keep the code itself.'}</p>
                                    <p className="text-mute">To {m.to}{m.way && ` by ${m.way}`}, {m.at}</p>
                                    {m.reason && <p className="font-semibold">{m.reason}</p>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </>
    );
}
