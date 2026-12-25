import { addDays } from '@bwm/domain/visit';
import { router } from '@inertiajs/react';
import { CalendarPlus, Clock, Globe, Hourglass, ListOrdered, Printer, Settings2, Stethoscope, UserX } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { DayStrip } from '@/kit/DayStrip';
import { day as dayText } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { VisitList, visitLooks, type VisitLine } from '@/kit/VisitList';

interface Props extends CentreFrame {
    day: string; today: string; hasHours: boolean; mayPlan: boolean; people: { id: string; name: string }[]; visits: VisitLine[];
    week: { day: string; name: string; number: string; count: number; visits: VisitLine[] }[];
    numbers: { visits: number; waiting: number; wait: number | null; done: number; missed: number; free: number };
    full: { name: string; value: number }[];
}
const go = (day: string) => router.visit(`/centre/diary?day=${day}`, { preserveScroll: true, preserveState: true });
const minute = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

/** A column per doctor. Only where there is room; a phone shows the list. */
function Columns({ people, visits }: { people: Props['people']; visits: VisitLine[] }) {
    const from = Math.min(8 * 60, ...visits.map((v) => Math.floor(minute(v.time) / 60) * 60));
    const to = Math.max(17 * 60, ...visits.map((v) => Math.ceil(minute(v.until) / 60) * 60));
    // The shortest visit still gets 44 px, so two visits never lie over each other.
    const scale = Math.max(1.9, 45 / Math.min(60, ...visits.map((v) => v.minutes)));
    const hours = Array.from({ length: (to - from) / 60 + 1 }, (_, i) => from + i * 60);
    return (
        <div className="flex gap-2.5">
            <div className="relative w-12 shrink-0" style={{ height: (to - from) * scale + 48 }} aria-hidden>{hours.map((h) => <span key={h} className="num absolute right-1 text-[0.95rem] text-mute" style={{ top: (h - from) * scale + 36 }}>{String(h / 60).padStart(2, '0')}:00</span>)}</div>
            {people.map((p) => (
                <section key={p.id} aria-label={p.name} className="min-w-0 flex-1">
                    <h3 className="h-10 truncate text-lg">{p.name}</h3>
                    <div className="relative rounded-2xl bg-[#f6f8fc]" style={{ height: (to - from) * scale }}>
                        {hours.slice(1, -1).map((h) => <span key={h} aria-hidden className="absolute inset-x-0 border-t border-line" style={{ top: (h - from) * scale }} />)}
                        {visits.filter((v) => v.personId === p.id && v.state !== 'missed' && !v.walkIn).map((v) => (
                            <button key={v.id} type="button" data-area={visitLooks[v.state][0]} onClick={() => router.visit(`/centre/visits/${v.id}`)} aria-label={`Open the visit of ${v.patient} at ${v.time}`} title={`${v.time} ${v.patient}, ${v.service}`}
                                className="absolute inset-x-1 flex min-h-11 items-center gap-2 overflow-hidden rounded-xl border-l-4 border-k bg-k-tint px-2.5 text-left hover:z-10" style={{ top: (minute(v.time) - from) * scale, height: Math.max(44, v.minutes * scale - 2) }}>
                                <span className="num text-k-ink">{v.time}</span><b className="truncate">{v.patient}</b>
                            </button>
                        ))}
                    </div>
                </section>
            ))}
        </div>
    );
}

export default function Diary({ day, today, hasHours, mayPlan, people, visits, week, numbers: n, full, ...frame }: Props) {
    const [view, setView] = useState<'day' | 'week'>('day');
    const [who, setWho] = useState('');
    const shown = visits.filter((v) => !who || v.personId === who);
    const seen = people.filter((p) => !who || p.id === who);
    return (
        <CentreShell at="diary" title="Diary" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{day === today ? 'Today' : dayText(day)}</h2><p className="mt-1 text-lg">{!hasHours ? 'Set the working hours first. Then times can be booked.' : n.visits === 0 ? 'Nothing is booked.' : `${n.visits} ${n.visits === 1 ? 'visit' : 'visits'}, ${n.done} done.`}</p></div>
                {!hasHours && mayPlan ? <Button icon={Settings2} className="max-sm:w-full" onClick={() => router.visit('/centre/diary/plan')}>Set working hours</Button>
                    : frame.can.book && <Button icon={CalendarPlus} className="max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Book a visit</Button>}
            </section>
            <nav aria-label="Days" className="mt-4"><DayStrip days={week.map((d) => ({ ...d, label: `${dayText(d.day)}, ${d.count} visits` }))} on={day} today={today} before="Week before" after="Week after" onDay={go} onWeek={(by) => go(addDays(day, by))} /></nav>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Waiting now', note: n.wait === null ? 'No waits measured yet' : `${n.wait} min on average` },
                { area: 'money', icon: Clock, value: String(n.free), label: 'Free times', note: 'Of 15 minutes, all together' },
                { area: 'support', icon: Stethoscope, value: `${n.done} of ${n.visits}`, label: 'Visits done' },
                { area: 'store', icon: UserX, value: String(n.missed), label: 'Did not come', note: 'This week' },
            ]} />
            <Card className="mt-4">
                <div className="mb-4 flex flex-wrap items-center gap-2">
                    {day !== today && <Button quiet className="!min-h-11 !px-4 !text-base" onClick={() => go(today)}>Today</Button>}
                    {(['day', 'week'] as const).map((v) => <button key={v} type="button" aria-pressed={view === v} onClick={() => setView(v)} className={`min-h-11 rounded-full border-2 px-4 font-semibold ${view === v ? 'border-k bg-k text-white' : 'border-line'}`}>{v === 'day' ? 'Day' : 'Week'}</button>)}
                    {people.length > 1 && <label className="ml-auto flex items-center gap-2 max-sm:w-full"><span className="sr-only">Whose diary</span><select value={who} onChange={(e) => setWho(e.target.value)} className="!min-h-11 !py-1.5"><option value="">Everybody</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>}
                </div>
                {view === 'day' ? (
                    <>
                        <div className="lg:hidden"><VisitList visits={shown} show="time" empty="Nothing is booked on this day." /></div>
                        <div className="hidden lg:block">{seen.length === 0 ? <p>Invite a doctor or nurse first.</p> : <Columns people={seen} visits={shown.filter((v) => !v.walkIn)} />}{shown.some((v) => v.walkIn) && <section className="mt-5"><h3 className="mb-2 text-lg">Without an appointment</h3><VisitList visits={shown.filter((v) => v.walkIn)} show="time" empty="" /></section>}</div>
                    </>
                ) : (
                    <div className="grid gap-5 xl:grid-cols-2">
                        {week.map((d) => <section key={d.day}><h3 className="mb-2 text-lg">{dayText(d.day)}</h3><VisitList visits={d.visits.filter((v) => !who || v.personId === who)} show="time" empty="Nothing booked." /></section>)}
                    </div>
                )}
            </Card>
            <div className="mt-4 flex flex-wrap gap-2.5">
                {frame.new.includes('day-list') && <Button quiet icon={Printer} className="max-sm:w-full" onClick={() => router.visit(`/centre/diary/paper?day=${day}`)}>This day on paper</Button>}
                <Button quiet icon={ListOrdered} className="max-sm:w-full" onClick={() => router.visit('/centre/diary/waiting')}>Waiting list</Button>
                {mayPlan && <Button quiet icon={Globe} className="max-sm:w-full" onClick={() => router.visit('/centre/diary/online')}>Online booking</Button>}
                {mayPlan && <Button quiet icon={Settings2} className="max-sm:w-full" onClick={() => router.visit('/centre/diary/plan')}>Hours and rooms</Button>}
            </div>
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="Visits" note="Per day, this week" labels={week.map((d) => d.name)} series={[{ name: 'Visits', values: week.map((d) => d.count) }]}><ColumnChart label="Visits per day" labels={week.map((d) => d.name)} series={[{ name: 'Visits', values: week.map((d) => d.count) }]} /></ChartCard>
                <Card title="How full is this day?" note="Booked part of the working hours">{full.length === 0 ? <p>Nobody works on this day.</p> : <BarList rows={full} max={100} format={(v) => `${v}%`} />}</Card>
            </div>
        </CentreShell>
    );
}
