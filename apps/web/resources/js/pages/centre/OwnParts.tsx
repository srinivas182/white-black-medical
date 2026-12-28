import type { OwnPage, OwnRow } from '@bwm/domain/patient-money';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck, Clock, HandCoins, MessageCircleQuestion, Scale, Send } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/imaging';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

function Line({ r, amount, under, children }: { r: OwnRow; amount: string; under: string; children: ReactNode }) {
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{r.patient}</b><span className="text-mute">Bill {r.number}, {day(r.day)}</span></div><div className="text-right"><b className="num text-xl">{amount}</b><span className="block text-mute">{under}</span></div></div>
            <div className="mt-2.5 flex flex-wrap items-center gap-2">{children}{r.phone && <a href={`tel:${r.phone}`} className="inline-flex min-h-11 items-center px-1 font-semibold underline underline-offset-4">{r.phone}</a>}</div></li>
    );
}

/** What patients pay themselves: who still has to, where somebody has to decide, and who has a question. */
export default function OwnParts({ page: p, maySend, ...frame }: CentreFrame & { page: OwnPage; maySend: boolean }) {
    const [busy, setBusy] = useState('');
    const n = p.numbers;
    const series = [{ name: 'Asked for', values: p.weeks.asked }, { name: 'Paid', values: p.weeks.paid }];
    const open = (r: OwnRow, label: string, quiet = false) => <Button className={small} quiet={quiet} aria-label={`${label}: bill ${r.number} of ${r.patient}`} onClick={() => router.visit(`/centre/bills/${r.id}`)}>{label}</Button>;
    return (
        <CentreShell at="bills" title="What patients pay" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bills')}>Bills</Button>{frame.new.includes('match-payments') && <Button quiet icon={CalendarCheck} onClick={() => router.visit('/centre/plans')}>Overviews and payment plans</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.questions ? `${n.questions} ${n.questions === 1 ? 'patient has a question' : 'patients have a question'}` : n.rest ? `${n.rest} ${n.rest === 1 ? 'bill waits' : 'bills wait'} for a decision` : n.open ? `${money(n.open)} still to come` : 'Nothing is open'}</h2><p className="mt-1 text-lg">While a medical aid looks at a claim, nobody asks the patient for money.</p></section>
            <Tiles tiles={[{ area: 'store', icon: HandCoins, value: money(n.open), label: 'Own parts open', note: `${n.count} ${n.count === 1 ? 'bill' : 'bills'}` }, { area: 'day', icon: Scale, value: String(n.rest), label: 'To decide' }, { area: 'support', icon: MessageCircleQuestion, value: String(n.questions), label: 'Questions' }, { area: 'setup', icon: Clock, value: String(n.late), label: 'Late', note: `Over ${p.lateDays} days` }]} />
            {p.questions.length > 0 && <Card area="support" title="Questions" note="The oldest first" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{p.questions.map((q) => <li key={q.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{q.patient}</b><p className="text-mute">Bill {q.number}, asked {when(q.at)}</p><p className="mt-1.5 break-words">{q.words}</p><div className="mt-2.5">{open(q, 'Answer')}</div></li>)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {p.rest.length > 0 && <Card area="day" title="Who pays the rest?" note="The medical aid paid a part. Say what the patient pays, or ask the medical aid again"><ul className="grid gap-2.5">{p.rest.map((r) => <Line key={r.id} r={r} amount={money(r.open)} under={`open, ${money(r.aid)} came`}>{open(r, 'Decide')}</Line>)}</ul></Card>}
                    <Card area="store" title="Patients who still pay" note="Who waits longest is on top">{p.rows.length ? <ul className="grid gap-2.5">{p.rows.map((r) => <Line key={r.id} r={r} amount={money(r.due)} under={`since ${r.days} ${r.days === 1 ? 'day' : 'days'}`}>{r.days > p.lateDays && <Pill area="support">Late</Pill>}{maySend && <Button quiet icon={Send} className={small} disabled={busy === r.id} aria-label={`Send to phone: bill ${r.number} of ${r.patient}`} onClick={() => router.post(`/centre/bills/${r.id}/send`, {}, { onStart: () => setBusy(r.id), onFinish: () => setBusy('') })}>Send to phone</Button>}{open(r, 'Open', true)}</Line>)}</ul> : <p>Nobody owes an own part.</p>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="How long it is open">{n.open ? <BarList rows={p.ages} format={money} /> : <p>Nothing is open.</p>}</Card>
                    <ChartCard title="Asked for, and paid" note="Own parts, last 8 weeks" first="Week from" labels={p.weeks.labels} series={series} format={money}><LineChart label="Asked for, and paid" labels={p.weeks.labels} series={series} format={money} /></ChartCard>
                </div>
            </div>
        </CentreShell>
    );
}
