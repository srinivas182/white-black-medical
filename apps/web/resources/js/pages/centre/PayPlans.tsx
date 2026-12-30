import { planSays, type PlanRow, type PlansPage } from '@bwm/domain/matching';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck, CalendarX2, Check, FileText, HandCoins, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { MakePlan } from '@/kit/payplan';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

function Plan({ p, mayMake }: { p: PlanRow; mayMake: boolean }) {
    const [end, setEnd] = useState(false);
    const s = planSays[p.state];
    const live = ['offered', 'agreed', 'broken'].includes(p.state);
    return (
        <li data-testid="plan" className={`rounded-2xl border-[1.5px] p-3.5 ${p.state === 'broken' ? 'border-bad' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-40 flex-1 font-head text-lg break-words">{p.name}</b><Pill area={s.area}>{s.words}</Pill></div>
            <p className="text-mute">{money(p.paid)} of {money(p.cents)}{p.next && live && `. Next ${money(p.next.cents - p.next.paid)} on ${day(p.next.due)}`}{p.way === 'paper' && '. Agreed on paper'}{p.why && `. ${p.why}`}</p>
            <div role="img" aria-label={`${money(p.paid)} of ${money(p.cents)} paid`} className="mt-2 flex gap-1">{p.days.map((d) => <span key={d.due} className={`h-2.5 flex-1 rounded-full ${d.state === 'paid' ? 'bg-good' : d.state === 'late' ? 'bg-bad' : 'bg-line'}`} />)}</div>
            {live && <div className="mt-2.5 flex flex-wrap gap-2">{p.state === 'broken' && p.phone && <a href={`tel:${p.phone}`} className="inline-flex min-h-11 items-center rounded-2xl bg-k px-4 font-head font-bold text-white">Call {p.phone}</a>}{mayMake && !end && <Button quiet className={small} aria-label={`End the plan of ${p.name}`} onClick={() => setEnd(true)}>End the plan</Button>}</div>}
            {end && <WordsForm path={`/centre/plans/${p.id}/end`} label="Why does it end?" button="End it" onDone={() => setEnd(false)} />}
        </li>
    );
}

/** What patients still pay: one paper for each, and paying in parts. */
export default function PayPlans({ page: p, mayMake, ...frame }: CentreFrame & { page: PlansPage; mayMake: boolean }) {
    const [open, setOpen] = useState('');
    const n = p.numbers;
    const series = [{ name: 'Came', values: p.months.paid }, { name: 'Not yet', values: p.months.promised.map((v, i) => Math.max(0, v - (p.months.paid[i] ?? 0))) }];
    return (
        <CentreShell at="bills" title="Overviews and payment plans" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bills/own')}>What patients pay</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.broken ? `${n.broken} ${n.broken === 1 ? 'patient has' : 'patients have'} missed a day` : n.people ? `${money(n.owe)} from ${n.people} ${n.people === 1 ? 'patient' : 'patients'}` : 'Nobody owes anything'}</h2><p className="mt-1 text-lg">{n.broken ? 'Call them. Most of the time there is a reason, and another way.' : 'A plan helps people pay. We remind them kindly, and never tell anybody else.'}</p></section>
            <Tiles tiles={[{ area: 'store', icon: HandCoins, value: money(n.owe), label: 'To pay by patients', note: `${n.people} ${n.people === 1 ? 'person' : 'people'}` }, { area: 'centres', icon: CalendarCheck, value: String(n.running), label: 'Plans that run', note: `${money(n.promised)} still to come` }, { area: 'support', icon: CalendarX2, value: String(n.broken), label: 'Missed a day' }, { area: 'money', icon: Check, value: n.kept + n.ended === 0 ? 'None yet' : `${Math.round((100 * n.kept) / (n.kept + n.ended))}%`, label: 'Plans kept to the end', note: `${n.kept} of ${n.kept + n.ended}` }]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.3fr_1fr]">
                <Card area="store" title="Who still pays" note="Only what the patient pays, never what the medical aid owes">{p.rows.length ? <ul className="grid gap-2.5">{p.rows.map((r) => (
                    <li key={r.id} data-testid="owing" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-3"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.bills} {r.bills === 1 ? 'bill' : 'bills'}, since {day(r.since)}</span></span>{r.plan && <Pill area="centres" icon={CalendarCheck}>Has a plan</Pill>}<b className="num text-xl">{money(r.cents)}</b></div>
                        {open === r.id ? <MakePlan r={r} today={p.today} onDone={() => setOpen('')} /> : <div className="mt-2.5 flex flex-wrap gap-2"><Button quiet icon={FileText} className={small} aria-label={`Overview for ${r.name}`} onClick={() => router.visit(`/centre/plans/statement/${r.id}`)}>Overview</Button>{mayMake && !r.plan && <Button quiet icon={CalendarCheck} className={small} aria-label={`Pay in parts: ${r.name}`} onClick={() => setOpen(r.id)}>Pay in parts</Button>}</div>}</li>))}</ul> : <p>Nobody.</p>}</Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="Payment plans" note="Who missed a day stands first">{p.plans.length ? <ul className="grid gap-2.5">{p.plans.map((x) => <Plan key={x.id} p={x} mayMake={mayMake} />)}</ul> : <p>None yet. Offer one when a bill is too much at once.</p>}</Card>
                    {p.months.promised.some((v) => v > 0) && <ChartCard title="What came of the promised money" note="All agreed plans, by the month of the day" first="Month" labels={p.months.labels} series={series} format={money}><ColumnChart label="What came of the promised money, per month" labels={p.months.labels} series={series} format={money} /></ChartCard>}
                </div>
            </div>
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><UsersRound aria-hidden className="mt-0.5 shrink-0" /><span>No message says an amount or that somebody owes money. The program gives no name to a debt collector.</span></p>
        </CentreShell>
    );
}
