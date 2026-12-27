import { employerRules, type CompanyHome } from '@bwm/domain/employers';
import { router } from '@inertiajs/react';
import { CalendarDays, FileBadge, LockKeyhole, ReceiptText, UsersRound } from 'lucide-react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CompanyShell, dayText, taking, type CompanyFrame } from '@/kit/employers';
import { day, money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

export default function Home({ page: p, frame }: CompanyFrame & { page: CompanyHome }) {
    const next = p.days[0];
    const n = p.numbers;
    const series = [{ name: 'Came', values: p.months.came }, { name: 'Did not come', values: p.months.missed }];
    return (
        <CompanyShell at="home" title="My company" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{next ? `Next day: ${day(next.day)}` : 'No day is planned'}</h2><p className="mt-1 text-lg break-words">{next ? `${dayText(next)}. ${taking(next)}` : `Ask ${frame.centre} for a day.`}</p></div>{next && <Button icon={CalendarDays} className="max-sm:w-full" onClick={() => router.visit('/employer/book')}>Give times</Button>}</section>
            {p.left <= employerRules.soonDays && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>Your agreement ends on {day(p.until)}.</b> After that this page is closed. Save what you need, and talk to {frame.centre}.</p>}
            <Tiles tiles={[{ area: 'centres', icon: UsersRound, value: String(n.workers), label: 'People in your list' }, { area: 'control', icon: CalendarDays, value: String(p.days.reduce((s, d) => s + d.booked, 0)), label: 'Have a time' }, { area: 'money', icon: FileBadge, value: String(n.papers), label: 'Papers you can see' }, { area: 'store', icon: ReceiptText, value: money(n.owed), label: 'To pay', note: n.late ? `${money(n.late)} is late` : 'Nothing is late' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="Who came" note="Your people, 6 months" first="Month" labels={p.months.labels} series={series}><ColumnChart label="Who came" labels={p.months.labels} series={series} /></ChartCard>
                <Card title="What you do not see here" note="The law protects it"><ul className="grid gap-2.5">{['Why somebody is not fit, or has limits', 'A paper before the person has read it and said yes', 'If somebody is a patient at the centre'].map((w) => <li key={w} className="flex items-start gap-2.5"><LockKeyhole size={20} aria-hidden className="mt-0.5 shrink-0" />{w}</li>)}</ul><p className="mt-3 text-mute">Your people see each day on which one of you looked at their paper.</p></Card></div>
        </CompanyShell>
    );
}
