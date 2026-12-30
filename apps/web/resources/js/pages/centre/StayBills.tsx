import { finalHead, finalLook, finalShown, type FinalBoard, type FinalFilter, type FinalRow } from '@bwm/domain/stay-final';
import { router } from '@inertiajs/react';
import { CalendarCheck, FileCheck2, HandCoins, PiggyBank, ReceiptText, Scale, ScanSearch } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { MoneyPill } from '@/kit/ownMoney';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const went = (r: FinalRow) => (r.gone === null ? 'Still here' : r.days === 0 ? 'Went home today' : r.days === 1 ? 'Went home yesterday' : `Went home on ${day(r.gone)}`);
const columns = [
    { title: 'Patient', cell: (r: FinalRow) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Stay {r.number}. {r.died ? `Died on ${r.gone ? day(r.gone) : ''}` : went(r)}</span></span> },
    { title: 'Now', cell: (r: FinalRow) => <span className="grid justify-items-start gap-1"><Pill area={finalLook[r.state].area}>{finalLook[r.state].words}</Pill>{r.open > 0 && <span className="font-semibold text-bad">{r.open} without a price</span>}{r.state === 'closed' && r.money && <MoneyPill state={r.money} />}</span> },
    { title: 'Who pays', cell: (r: FinalRow) => (r.aid ? 'Medical aid' : 'The patient') },
    { title: 'Amount', right: true, cell: (r: FinalRow) => (r.total === null || r.state === 'none' ? <span className="text-mute">Not yet</span> : <span><b className="num">{money(r.total)}</b>{r.held > 0 && <span className="block text-mute">{money(r.held)} deposit</span>}</span>) },
    { title: '', right: true, cell: (r: FinalRow) => <Button quiet={r.state !== 'write' && r.state !== 'draft'} className={small} aria-label={`Open the bill of the stay of ${r.name}, stay ${r.number}`} onClick={() => router.visit(`/centre/stay-bills/${r.id}`)}>{r.state === 'write' ? 'Write it' : r.state === 'draft' ? 'Check it' : 'Open'}</Button> },
];

/** Every stay that is over needs one bill. Nothing about an illness stands here. */
export default function StayBills({ board: b, ...frame }: CentreFrame & { board: FinalBoard }) {
    const [only, setOnly] = useState<FinalFilter>('open');
    const head = finalHead(b.rows);
    const closed = finalShown(b.rows, 'closed');
    const sum = (of: FinalRow[], k: 'total' | 'due' | 'held') => of.reduce((n, r) => n + (r[k] ?? 0), 0);
    const filters: [FinalFilter, string][] = [['open', 'Without a bill'], ['here', 'Goes home soon'], ['closed', 'Bill is made'], ['none', 'No bill from here']];
    const series = [{ name: 'Went home', values: b.chart.went }, { name: 'Bills made', values: b.chart.closed }];
    const held = b.rows.filter((r) => r.held > 0);
    return (
        <CentreShell at="stayBills" title="Bills of stays" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 empty:hidden">{frame.new.includes('money-day') && b.mayCheck && <Button icon={CalendarCheck} onClick={() => router.visit('/centre/money-today')}>Money today</Button>}{frame.new.includes('stay-claims') && <Button quiet icon={FileCheck2} onClick={() => router.visit('/centre/stay-claims')}>Claims of stays</Button>}{frame.new.includes('bill-check') && b.mayCheck && <Button quiet icon={Scale} onClick={() => router.visit('/centre/bill-check')}>Compare with the old system</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'day', icon: ReceiptText, value: String(finalShown(b.rows, 'open').length), label: 'Without a bill' }, { area: 'support', icon: ScanSearch, value: String(b.rows.filter((r) => r.state === 'draft').length), label: 'Drafts to check', note: b.mayClose ? undefined : 'Billing closes them' }, { area: 'store', icon: HandCoins, value: money(sum(closed, 'due')), label: 'Patients pay now', note: 'From bills of stays' }, { area: 'money', icon: PiggyBank, value: money(sum(held, 'held')), label: 'Deposits not used', note: `${held.length} ${held.length === 1 ? 'person' : 'people'}` }]} />
            <Card area="money" title="Stays of the last 90 days" note="Whoever waits longest stands first" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{filters.map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{w} ({finalShown(b.rows, k).length})</button>)}</div>
                <List rows={finalShown(b.rows, only)} id={(r) => r.id} caption="Stays" empty="Nobody here." columns={columns} />
            </Card>
            <ChartCard className="mt-4" title="Does the desk keep up?" note="14 days. Both columns should be about the same" labels={b.chart.labels} series={series}><ColumnChart side label="Went home and bills made, by day" labels={b.chart.labels} series={series} /></ChartCard>
            <p className="mt-4 text-mute">An open bill never keeps anybody in hospital, and never stops care.</p>
        </CentreShell>
    );
}
