import { claimRules, leftWords, problemOf, type ProblemKey } from '@bwm/domain/claims';
import { paidShare, stayClaimHead, stayClaimSays, stayClaimShown, stayParts, type StayClaimBoard, type StayClaimFilter, type StayClaimRow } from '@bwm/domain/stay-claims';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, HandCoins, Hash, Hourglass, ListTodo, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const columns = [
    { title: 'Patient', cell: (r: StayClaimRow) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block text-mute">Stay {r.stay}, went home on {day(r.day)}</span></span> },
    { title: 'Now', cell: (r: StayClaimRow) => { const s = stayClaimSays(r); return <span className="grid justify-items-start gap-1"><Pill area={s.area}>{s.words}</Pill>{(r.state === 'open' || r.state === 'ready') && <span className={r.days <= 30 ? 'font-semibold text-bad' : 'text-mute'}>{leftWords(r.days)}</span>}</span>; } },
    { title: 'Medical aid', cell: (r: StayClaimRow) => <span className="break-words">{r.scheme || 'None on the bill'}</span> },
    { title: 'Amount', right: true, cell: (r: StayClaimRow) => <span><b className="num">{money(r.cents)}</b>{r.said !== null && r.answer !== 'needs' && <span className="block text-mute">{money(r.said)} said</span>}</span> },
    { title: '', right: true, cell: (r: StayClaimRow) => <Button quiet={r.state !== 'open'} className={small} aria-label={`Open the claim of ${r.patient}, stay ${r.stay}`} onClick={() => router.visit(`/centre/stay-claims/${r.id}`)}>Open</Button> },
];

/** Claims of whole stays: whose turn it is, how long there is, and which part of a stay is paid. */
export default function StayClaims({ board: b, ...frame }: CentreFrame & { board: StayClaimBoard }) {
    const [only, setOnly] = useState<StayClaimFilter>('todo');
    const head = stayClaimHead(b.rows);
    const [todo, sent] = [stayClaimShown(b.rows, 'todo'), b.rows.filter((r) => ['given', 'going'].includes(r.state) && r.answer === null)];
    const sum = (of: StayClaimRow[]) => of.reduce((n, r) => n + r.cents, 0);
    const over = todo.filter((r) => r.problems.includes('stay_days'));
    const [asked, said] = [b.parts.reduce((n, p) => n + p.asked, 0), b.parts.reduce((n, p) => n + p.paid, 0)];
    const parts = b.parts.filter((p) => p.asked > 0);
    const series = [{ name: 'Asked', values: parts.map((p) => p.asked) }, { name: 'They said they pay', values: parts.map((p) => p.paid) }];
    const missing = Object.entries(todo.flatMap((r) => r.problems).reduce<Record<string, number>>((m, k) => ({ ...m, [k]: (m[k] ?? 0) + 1 }), {})).sort((x, y) => y[1] - x[1]).slice(0, 6);
    const filters: [StayClaimFilter, string][] = [['todo', 'To finish'], ['sent', 'Wait for an answer'], ['short', 'Not all is paid'], ['all', 'All']];
    return (
        <CentreShell at="stayBills" title="Claims of stays" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/stay-bills')}>Bills of stays</Button>{b.may.work && <Button quiet icon={Hash} onClick={() => router.visit('/centre/stay-claims/codes')}>Codes for stays{b.codes > 0 && ` (${b.codes} missing)`}</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'day', icon: ListTodo, value: String(todo.length), label: 'To finish', note: money(sum(todo)) }, { area: 'support', icon: CalendarClock, value: String(over.length), label: 'Longer than the yes', note: 'Not sent yet' }, { area: 'centres', icon: Hourglass, value: money(sum(sent)), label: 'Waits for an answer', note: `${sent.length} ${sent.length === 1 ? 'claim' : 'claims'}` }, { area: 'store', icon: HandCoins, value: asked === 0 ? 'None yet' : money(asked - said), label: 'Not paid by them', note: asked === 0 ? 'No answers' : `Of ${money(asked)} answered` }]} />
            <Card area="money" title="Claims" note="The one with the least time stands first" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{filters.map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{w} ({stayClaimShown(b.rows, k).length})</button>)}</div>
                <List rows={stayClaimShown(b.rows, only)} id={(r) => r.id} caption="Claims of stays" empty="Nobody here." columns={columns} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {parts.length > 0 ? <ChartCard title="Which part is paid?" note="Their last answer to each claim, 180 days" first="Part" labels={parts.map((p) => stayParts[p.part])} series={series} format={money}><ColumnChart side label="Asked, and what they said they pay, by part of the stay" labels={parts.map((p) => stayParts[p.part])} series={series} format={money} /><ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-mute">{parts.map((p) => <li key={p.part}>{stayParts[p.part]}: <b className="text-ink">{paidShare(p)}%</b></li>)}</ul></ChartCard> : <Card area="centres" title="Which part is paid?"><p>When the first answer comes, you see here if nights, the theatre or something in the body is not paid.</p></Card>}
                <Card area="support" title="What is missing most" note="In claims that are not sent yet">{missing.length === 0 ? <p className="flex items-center gap-2"><TriangleAlert size={20} aria-hidden />Nothing was found.</p> : <BarList rows={missing.map(([k, n]) => ({ name: problemOf(k as ProblemKey).title, value: n }))} />}</Card>
            </div>
            <p className="mt-4 text-mute">We know no rule of a medical aid. A yes before the stay is no promise to pay. A claim has to be sent within {claimRules.lateMonths} months, and the page counts from the last day of the stay.</p>
        </CentreShell>
    );
}
