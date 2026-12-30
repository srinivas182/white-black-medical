import { appPart, asked, changeWords, did, stops, waitNames, type AppBoard, type AppChange } from '@bwm/domain/hospital-app';
import { CircleHelp, Flag, MessageCircleQuestion, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart, LineChart } from './charts';
import { day } from './money';
import { Tiles } from './Tiles';
import { Button, Card, Pill } from './ui';

const sum = (n: number[]) => n.reduce((a, b) => a + b, 0);
const when: Record<string, string> = { before: 'Before the hospital', inside: 'In the hospital', after: 'After the hospital' };

/** The numbers of the hospital app. The same for one hospital and for HQ. */
export function AppNumbers({ b, steps }: { b: AppBoard; steps: Record<string, { when: string }> }) {
    const worst = stops(b.steps)[0];
    const [of, done, asks] = [sum(b.line.of), sum(b.line.done), sum(b.line.asked)];
    const waits = waitNames.map((_, i) => sum(b.asks.filter((a) => !a.hidden).map((a) => a.waits[i] ?? 0)));
    // A week without a stay is not a week where nobody did anything.
    const some = b.weeks.map((week, i) => ({ week, of: b.line.of[i]!, done: b.line.done[i]! })).filter((w) => w.of > 0);
    const [weeks, share] = [some.map((w) => w.week), some.map((w) => Math.floor((w.done / w.of) * 100))];
    return (
        <>
            <Tiles tiles={[
                { area: 'centres', icon: Smartphone, value: of ? `${Math.floor((done / of) * 100)}%` : 'None yet', label: 'Steps done in the app', note: `${done} of ${of}` },
                { area: 'store', icon: Flag, value: worst ? `${did(worst)}%` : 'None yet', label: 'Lowest step', note: worst ? appPart(worst.key) : 'Too few patients' },
                { area: 'day', icon: MessageCircleQuestion, value: String(asks), label: 'Questions and wishes', note: '8 weeks' },
                { area: 'money', icon: CircleHelp, value: sum(waits) ? `${Math.floor((waits[0]! / sum(waits)) * 100)}%` : 'None yet', label: 'Answered in 4 hours', note: sum(waits) ? `${waits[3]} waited long, or still wait` : 'No question yet' },
            ]} />
            <Card title="Where patients stop" note="How many of 100 did each step in the app. The lowest one is where a better page helps most" className="mt-4">
                <div className="grid items-start gap-x-6 gap-y-4 lg:grid-cols-2">{['before', 'after'].map((w) => <section key={w}><h3 className="mb-2 text-lg">{when[w]}</h3><ul className="grid gap-3">{b.steps.filter((s) => steps[s.key]?.when === w).map((s) => { const n = did(s); const low = s.key === worst?.key; return (
                    <li key={s.key} data-testid="step"><div className="flex items-baseline justify-between gap-3"><span className="min-w-0 break-words">{appPart(s.key)}</span><b className="num shrink-0">{n === null ? '' : `${n}%`}</b></div>
                        {n === null ? <p className="text-mute">{b.least ? 'Hidden: too few hospitals or patients.' : 'Nobody had to do it yet.'}</p> : <><div className="mt-1 h-3 overflow-hidden rounded-full bg-line" aria-hidden><span className={`block h-full rounded-full ${low ? 'bg-[#c2410c]' : 'bg-k'}`} style={{ width: `${n}%` }} /></div><p className="text-mute">{s.done} of {s.of}{low && <b className="text-ink">. Most stop here</b>}</p></>}</li>
                ); })}</ul></section>)}</div>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="What patients ask" note="By the kind of wish, or by the place where they asked. Nobody reads their words for this">{asked(b.asks).length ? <BarList rows={asked(b.asks).map((a) => ({ name: appPart(a.key), value: a.of, note: `${a.done} answered` }))} /> : <p>{b.least ? 'Hidden, or nobody has asked yet.' : 'Nobody has asked yet.'}</p>}</Card>
                <ChartCard title="How long patients waited" note="Until somebody answered, or was on the way" first="Waited" labels={waitNames} series={[{ name: 'Questions', values: waits }]}>{sum(waits) ? <BarList rows={waits.map((n, i) => ({ name: waitNames[i]!, value: n }))} /> : <p>No question yet.</p>}</ChartCard>
                <ChartCard title="Steps done, of 100" note="By the week of the stay. Weeks without one are left out" first="Week from" labels={weeks} series={[{ name: 'Done', values: share }]} format={(n) => `${n}%`}>{weeks.length ? <LineChart label="Steps done by week, of 100" labels={weeks} series={[{ name: 'Done', values: share }]} format={(n) => `${n}%`} /> : <p>Too few patients yet.</p>}</ChartCard>
                <ChartCard title="Questions and wishes by week" note="More questions can be a good sign: people know where to ask" first="Week from" labels={b.weeks} series={[{ name: 'Questions', values: b.line.asked }]}><ColumnChart label="Questions and wishes by week" labels={b.weeks} series={[{ name: 'Questions', values: b.line.asked }]} /></ChartCard>
            </div>
        </>
    );
}

export function Changes({ rows }: { rows: AppChange[] }) {
    const [all, setAll] = useState(false);
    return rows.length === 0 ? <p>Nothing is written down yet.</p> : <><ul className="grid items-start gap-2.5 lg:grid-cols-2">{(all ? rows : rows.slice(0, 4)).map((c) => (
        <li key={c.id} data-testid="change" className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{appPart(c.key)}</b><Pill area={c.before === null || c.since === null ? 'setup' : c.since > c.before ? 'money' : 'store'}>{c.before === null || c.since === null ? 'Too early' : c.since > c.before ? 'Higher since' : c.since === c.before ? 'The same' : 'Lower since'}</Pill></div>
            <p className="break-words">{c.words}</p><p className="text-mute">{changeWords(c)}</p><p className="text-mute">{c.by}, {day(c.day)}</p></li>
    ))}</ul>{rows.length > 4 && !all && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setAll(true)}>Show all {rows.length}</Button>}</>;
}
