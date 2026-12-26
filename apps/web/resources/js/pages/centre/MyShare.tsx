import { statementWords, type StatementState } from '@bwm/domain/finance';
import { router } from '@inertiajs/react';
import { Banknote, CalendarClock, HandCoins, Hourglass } from 'lucide-react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

interface Row { id: string; title: string; state: StatementState; total: number; base: number; paid: string | null }
interface Props extends CentreFrame { share: { list: Row[]; terms: string[]; now: { title: string; base: number; total: number } | null; months: { labels: string[]; values: number[] } } }

/** What a doctor sees: only the own numbers. */
export default function MyShare({ share: s, ...frame }: Props) {
    const waits = s.list.filter((r) => r.state === 'sent');
    const unpaid = s.list.filter((r) => r.state === 'agreed' && !r.paid);
    const rand = (v: number) => money(Math.round(v * 100));
    const series = [{ name: 'My share', values: s.months.values.map((v) => Math.max(0, v) / 100) }];
    return (
        <CentreShell at="share" title="My share" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{waits.length === 0 ? 'Nothing waits for you' : waits.length === 1 ? `Look at ${waits[0]!.title}` : `${waits.length} statements wait for you`}</h2><p className="mt-1 text-lg">Only you, the owner and finance see this.</p></div>
                {waits[0] && <Button icon={HandCoins} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/statements/${waits[0]!.id}`)}>Open {waits[0].title}</Button>}
            </section>
            <Tiles tiles={[
                { area: 'day', icon: CalendarClock, value: money(s.now?.total ?? 0), label: 'So far this month', note: 'Still moves' },
                { area: 'centres', icon: Banknote, value: money(s.now?.base ?? 0), label: 'Worked out on', note: s.now?.title },
                { area: 'support', icon: Hourglass, value: String(waits.length), label: 'Wait for your answer' },
                { area: 'money', icon: HandCoins, value: money(unpaid.reduce((a, r) => a + r.total, 0)), label: 'Agreed, not paid yet', note: 'The centre pays you itself' },
            ]} />
            <div className="mt-4 grid items-start gap-4 2xl:grid-cols-[1.7fr_1fr]">
                <Card title="Statements" note="One for each month">
                    <List rows={s.list} id={(r) => r.id} caption="Statements" empty="No statement yet. It comes after the end of the month." columns={[
                        { title: 'Month', cell: (r) => <b className="font-head text-lg">{r.title}</b> },
                        { title: 'State', cell: (r) => <Pill area={r.paid || r.state === 'agreed' ? 'money' : r.state === 'asked' ? 'support' : 'day'}>{r.paid ? `Paid on ${day(r.paid)}` : r.state === 'sent' ? 'Waits for you' : r.state === 'asked' ? 'You asked' : r.state === 'agreed' ? 'You agree' : statementWords[r.state]}</Pill> },
                        { title: 'My share', right: true, cell: (r) => <b className="whitespace-nowrap">{money(r.total)}</b> },
                        { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`See ${r.title}`} onClick={() => router.visit(`/centre/statements/${r.id}`)}>Open</Button> },
                    ]} />
                </Card>
                <div className="grid items-start gap-4 lg:max-2xl:grid-cols-2">
                    <Card title="What is agreed" note="The newest first"><ul className="grid gap-2">{s.terms.map((t) => <li key={t} className="border-b border-line pb-2 break-words last:border-0">{t}</li>)}</ul></Card>
                    {s.months.values.length > 1 && <ChartCard title="My share per month" note="From the statements" first="Month" labels={s.months.labels} series={series} format={rand}><ColumnChart label="My share per month" labels={s.months.labels} series={series} format={rand} /></ChartCard>}
                </div>
            </div>
        </CentreShell>
    );
}
