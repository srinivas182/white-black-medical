import { router } from '@inertiajs/react';
import { Banknote, CalendarCheck, ChevronRight, HandCoins, Landmark, ReceiptText, type LucideIcon } from 'lucide-react';
import type { Area } from '@bwm/design';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { FinanceShell } from '@/kit/finance';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox } from '@/kit/ui';

interface Props extends CentreFrame {
    money: {
        title: string; received: number; costs: number; shares: number | null; left: number | null; kinds: { name: string; value: number }[]; toPay: number; toPayCount: number; late: number; asks: number; lines: number;
        /** Invoices to employers. Null: not here. */ employers?: { billed: number; vat: number; open: number } | null;
        doctors: { asked: number; sent: number; toPay: number } | null; before: { month: string; title: string; closed: boolean }; lastFile: string | null; months: { labels: string[]; received: number[]; costs: number[] };
    };
}
const n = (count: number, one: string, many: string) => (count === 1 ? one : many.replace('#', String(count)));
const rand = (v: number) => money(Math.round(v * 100));

/** What waits first, then how it goes. */
export default function Finance({ money: m, ...frame }: Props) {
    const sees = m.doctors !== null;
    const todo: { key: string; icon: LucideIcon; area: Area; title: string; text: string; path: string }[] = [
        ...(m.asks ? [{ key: 'asks', icon: ReceiptText, area: 'store' as const, title: n(m.asks, 'A cost waits for a yes', '# costs wait for a yes'), text: 'Without a yes it does not count.', path: '/centre/finance/costs' }] : []),
        ...(m.doctors?.asked ? [{ key: 'asked', icon: HandCoins, area: 'support' as const, title: n(m.doctors.asked, 'A doctor asks about the statement', '# doctors ask about their statement'), text: 'Read the question and answer.', path: '/centre/finance/doctors' }] : []),
        ...(m.late ? [{ key: 'late', icon: Banknote, area: 'store' as const, title: n(m.late, 'A cost is late', '# costs are late'), text: 'The last day to pay is over.', path: '/centre/finance/costs' }] : []),
        ...(m.lines ? [{ key: 'lines', icon: Landmark, area: 'centres' as const, title: n(m.lines, 'A line of the bank has no match', '# lines of the bank have no match'), text: 'Many of them take one tap.', path: '/centre/finance/bank' }] : []),
        ...(m.before.closed ? [] : [{ key: 'month', icon: CalendarCheck, area: 'money' as const, title: `${m.before.title} is still open`, text: 'See what is missing, and close it.', path: `/centre/finance/month?month=${m.before.month}` }]),
    ];
    const series = [{ name: 'Received', values: m.months.received.map((v) => v / 100) }, { name: 'Costs', values: m.months.costs.map((v) => v / 100) }];
    return (
        <FinanceShell at="home" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-5 rounded-3xl p-5 lg:p-8">
                <div className="min-w-60 flex-1">
                    <p className="text-lg">{sees ? 'What is left' : 'Received'}, {m.title} so far</p>
                    <h2 className="num text-5xl lg:text-7xl">{money(m.left ?? m.received)}</h2>
                    <p className="mt-2 text-lg">{sees ? `Received ${money(m.received)}, less costs and the shares of doctors. Before tax and VAT.` : `Costs so far: ${money(m.costs)}.`}</p>
                </div>
                <Button icon={ReceiptText} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/finance/costs?new=1')}>Write down a cost</Button>
            </section>
            <Tiles tiles={[
                { area: 'store', icon: ReceiptText, value: money(m.toPay), label: 'To pay', note: m.toPayCount === 0 ? 'Nothing is open' : `${n(m.toPayCount, '1 cost', '# costs')}${m.late ? `, ${m.late} late` : ''}` },
                { area: 'centres', icon: Landmark, value: String(m.lines), label: 'Bank lines without a match', note: m.lastFile ? `Bank file up to ${day(m.lastFile)}` : 'No bank file yet' },
                { area: 'money', icon: Banknote, value: money(m.costs), label: 'Costs this month', note: 'With a yes' },
                m.doctors ? { area: 'support', icon: HandCoins, value: String(m.doctors.toPay), label: 'Shares to pay', note: m.doctors.sent ? `${n(m.doctors.sent, '1 doctor has', '# doctors have')} not answered` : 'Every statement is answered' } : { area: 'day', icon: CalendarCheck, value: m.before.closed ? 'Closed' : 'Open', label: m.before.title },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.2fr_1fr]">
                <Card title="What waits" note="The first one first">
                    {todo.length === 0 && <p className="rounded-2xl bg-k-tint p-4">Nothing waits. Well done.</p>}
                    <ul className="grid gap-2.5">{todo.map((t) => <li key={t.key}><button type="button" onClick={() => router.visit(t.path)} className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><IconBox icon={t.icon} area={t.area} /><span className="min-w-0 flex-1"><b className="block font-head text-lg">{t.title}</b><span className="text-mute">{t.text}</span></span><ChevronRight size={22} aria-hidden className="shrink-0 text-mute" /></button></li>)}</ul>
                </Card>
                <Card title="Where the money goes" note={`Costs, ${m.title}`}>{m.kinds.length ? <BarList rows={m.kinds} format={money} /> : <p>No costs yet in this month.</p>}</Card>
            </div>
            {m.employers && <p className="mt-4 rounded-3xl bg-[#e8ecff] p-4"><b>Employers:</b> {money(m.employers.billed)} invoiced this month, with {money(m.employers.vat)} VAT. {money(m.employers.open)} still to be paid. <b>This does not stand in the sums here.</b> Tell your accountant. <a className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4" href="/centre/employers">Look at them</a></p>}
            <ChartCard className="mt-4" title="Received and costs" note="Last 6 months, without the shares of doctors" first="Month" labels={m.months.labels} series={series} format={rand}><LineChart label="Received and costs per month" labels={m.months.labels} series={series} format={rand} /></ChartCard>
            <p className="mt-5 text-mute">We only calculate and compare. We never pay anybody, and we are not connected to your bank. Your accountant checks tax and VAT.</p>
        </FinanceShell>
    );
}
