import type { MyNow } from '@bwm/domain/package';
import { wants, type Want } from '@bwm/domain/room';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, Check, Clock, MessageCircle, Phone, Plus, Radio, Video, X, type LucideIcon } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { money } from '@/kit/money';
import { NowCard } from '@/kit/NowCard';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

interface Stretch { weekday: number; starts: string; ends: string }
interface OnlineService { id: string; name: string; minutes: number; price: number | null; aid: number | null; ways: Want[]; booked: boolean }
interface Props extends CentreFrame {
    hours: Stretch[]; usualToo: boolean; hasUsual: boolean; services: OnlineService[]; now: MyNow | null; free: { name: string; value: number }[]; mayChange: boolean; mayPlan: boolean;
    numbers: { coming: number; free: number; month: number; atOnce: number }; weeks: { labels: string[]; values: number[] };
}
const names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const icons: Record<Want, LucideIcon> = { video: Video, voice: Phone, chat: MessageCircle };

function Times({ hours, usualToo, hasUsual }: Pick<Props, 'hours' | 'usualToo' | 'hasUsual'>) {
    const form = useForm({ usual_too: usualToo, hours });
    const set = (change: Stretch[]) => { form.setData('hours', change); form.clearErrors(); };
    const add = (weekday: number) => { const last = form.data.hours.filter((h) => h.weekday === weekday).at(-1); set([...form.data.hours, { weekday, starts: last?.ends ?? '18:00', ends: last ? '21:00' : '20:00' }]); };
    const workdays = () => set([...form.data.hours.filter((h) => h.weekday > 5), ...[1, 2, 3, 4, 5].flatMap((weekday) => form.data.hours.filter((h) => h.weekday === 1).map((h) => ({ ...h, weekday })))]);
    const problem = Object.values(form.errors)[0];
    return (
        <Card area="control" title="When can patients book you online?" note="Extra times from home, for example in the evening. Nobody can come into the building then.">
            <form noValidate className="grid grid-cols-1 gap-3" onSubmit={(e) => { e.preventDefault(); form.put('/centre/hours', { preserveScroll: true, preserveState: true }); }}>
                <label className="flex min-h-11 items-center gap-3 rounded-2xl bg-k-tint p-3.5 font-normal"><input type="checkbox" checked={form.data.usual_too} onChange={(e) => form.setData('usual_too', e.target.checked)} className="!size-6 shrink-0" /><span><b>In my normal working hours too</b>{!hasUsual && <span className="block text-mute">You have none yet.</span>}</span></label>
                <ul className="grid grid-cols-1 gap-2">{names.map((name, i) => {
                    const rows = form.data.hours.map((h, at) => ({ ...h, at })).filter((h) => h.weekday === i + 1);
                    const put = (at: number, change: Partial<Stretch>) => set(form.data.hours.map((h, k) => (k === at ? { ...h, ...change } : h)));
                    return (
                        <li key={name} className={`rounded-2xl border-[1.5px] p-2.5 ${rows.length ? 'border-k-light' : 'border-line'}`}>
                            <div className="flex items-center justify-between gap-2"><b className="font-head text-lg">{name}</b><Button quiet icon={Plus} className="!min-h-11 !px-3 !text-base" aria-label={`Add a time on ${name}`} onClick={() => add(i + 1)}>Add</Button></div>
                            {rows.map((h, n) => (
                                <div key={h.at} className="mt-2 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_44px] items-center gap-2">
                                    <input type="time" step={300} aria-label={`${name}, from, line ${n + 1}`} value={h.starts} onChange={(e) => put(h.at, { starts: e.target.value })} className="w-full min-w-0 !px-2.5 max-sm:[&::-webkit-calendar-picker-indicator]:hidden" />
                                    <input type="time" step={300} aria-label={`${name}, to, line ${n + 1}`} value={h.ends} onChange={(e) => put(h.at, { ends: e.target.value })} className="w-full min-w-0 !px-2.5 max-sm:[&::-webkit-calendar-picker-indicator]:hidden" />
                                    <button type="button" aria-label={`Take off line ${n + 1} of ${name}`} onClick={() => set(form.data.hours.filter((_, k) => k !== h.at))} className="grid size-11 place-items-center rounded-xl"><X size={20} aria-hidden /></button>
                                </div>
                            ))}
                            {i === 0 && rows.length > 0 && <Button quiet className="mt-2.5 w-full" onClick={workdays}>Same from Monday to Friday</Button>}
                        </li>
                    );
                })}</ul>
                {problem && <p role="alert" className="font-semibold text-bad">{problem}</p>}
                <Button type="submit" icon={Check} disabled={form.processing}>Save my online hours</Button>
            </form>
        </Card>
    );
}

function Service({ s, mayChange }: { s: OnlineService; mayChange: boolean }) {
    const turn = (w: Want) => router.put(`/centre/hours/ways/${s.id}`, { ways: s.ways.includes(w) ? s.ways.filter((x) => x !== w) : [...s.ways, w] }, { preserveScroll: true });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-baseline justify-between gap-x-4"><b className="font-head text-lg break-words">{s.name}, {s.minutes} min</b><b className="num text-xl">{s.price === null ? 'No price' : money(s.price)}</b></div>
            {s.aid !== null && <p className="text-mute">Medical aid {money(s.aid)}</p>}
            {!s.booked && <p>Patients cannot book it themselves yet.</p>}
            <div role="group" aria-label={`Ways to talk for ${s.name}`} className="mt-3 flex flex-wrap gap-2">{(Object.keys(wants) as Want[]).map((w) => { const Icon = icons[w]; const on = s.ways.includes(w); return <button key={w} type="button" disabled={!mayChange} aria-pressed={on} onClick={() => turn(w)} className={`inline-flex min-h-11 items-center gap-2 rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line'}`}>{on ? <Check size={18} aria-hidden /> : <Icon size={18} aria-hidden />}{wants[w].title}</button>; })}</div>
        </li>
    );
}

/** A solo doctor sets up the online practice here, alone. */
export default function MyHours({ hours, usualToo, hasUsual, services, now, free, mayChange, mayPlan, numbers: n, weeks, ...frame }: Props) {
    const full = Math.max(...free.map((f) => f.value), 1);
    return (
        <CentreShell at="online" title="My online hours" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.free === 0 ? 'Nobody can book you online yet' : `${n.free} free times in the next 7 days`}</h2><p className="mt-1 text-lg">You choose when, how and for how much. Patients pay you.</p></div>
                <Button quiet icon={Video} className="max-sm:w-full" onClick={() => router.visit('/centre/online')}>Online visits</Button>
            </section>
            <NowCard key={String(now?.until)} now={now} services={services.filter((s) => s.price !== null)} />
            <Tiles tiles={[
                { area: 'centres', icon: CalendarClock, value: String(n.coming), label: 'Booked ahead' }, { area: 'control', icon: Clock, value: String(n.free), label: 'Free times', note: 'Next 7 days' },
                { area: 'money', icon: Video, value: String(n.month), label: 'Online visits', note: 'Last 28 days' }, { area: 'day', icon: Radio, value: String(n.atOnce), label: 'Came in at once', note: 'Last 8 weeks' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Times key={JSON.stringify([hours, usualToo])} hours={hours} usualToo={usualToo} hasUsual={hasUsual} />
                <div className="grid min-w-0 gap-4">
                    <Card area="money" title="What you offer online" note="Tap what patients can choose. A chat can have its own, lower price: make it an own service." action={mayChange ? <Button quiet className="!min-h-11" onClick={() => router.visit('/centre/prices')}>Prices</Button> : undefined}>{services.length === 0 ? <p>No online service yet. Add one under Prices, of the kind video.</p> : <ul className="grid gap-2.5">{services.map((s) => <Service key={s.id} s={s} mayChange={mayChange} />)}</ul>}{mayPlan && services.some((s) => !s.booked) && <Button quiet className="mt-3 max-sm:w-full" onClick={() => router.visit('/centre/diary/online')}>Open it for booking</Button>}</Card>
                    <Card title="Free times" note="Next 7 days">{n.free === 0 ? <p>None. Add times, or work hours in the diary.</p> : <BarList rows={free} max={full} />}</Card>
                    <ChartCard title="Your online visits" note="Per week, finished ones" first="Week" labels={weeks.labels} series={[{ name: 'Visits', values: weeks.values }]}><ColumnChart label="Online visits per week" labels={weeks.labels} series={[{ name: 'Visits', values: weeks.values }]} /></ChartCard>
                </div>
            </div>
        </CentreShell>
    );
}
