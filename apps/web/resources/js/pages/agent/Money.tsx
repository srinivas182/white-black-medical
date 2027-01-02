import { bankWaitDays, planSays, type AgentMoney } from '@bwm/domain/agents';
import { useForm } from '@inertiajs/react';
import { Banknote, Check, Clock, FileText, Landmark } from 'lucide-react';
import { useState } from 'react';
import { AgentLines, AgentShell, type AgentFrame } from '@/kit/agents';
import { day, money } from '@/kit/money';
import { MonthChart } from '@/kit/partners';
import { taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const boxes = [['holder', 'Name on the account', 120, 'text'], ['bank', 'Bank', 80, 'text'], ['branch', 'Branch code', 15, 'numeric'], ['account', 'Account number', 30, 'numeric']] as const;
function Bank({ onDone }: { onDone: () => void }) {
    const form = useForm({ holder: '', bank: '', branch: '', account: '' });
    return (
        <form noValidate autoComplete="off" className="grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post('/agent/money/bank', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {boxes.map(([k, label, most, mode]) => <Field key={k} label={label} htmlFor={`b-${k}`} error={form.errors[k]}><input id={`b-${k}`} inputMode={mode} maxLength={most} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>)}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save my account</Button></div>
        </form>
    );
}

export default function Money({ page: p, ...frame }: AgentFrame & { page: AgentMoney }) {
    const [typing, setTyping] = useState(false);
    const way = p.papers.filter((x) => x.paid === null).reduce((a, x) => a + x.total, 0);
    const earned = p.open.total > 0;
    return (
        <AgentShell at="money" title="Money" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{earned && !p.bank ? 'Tell us where your money goes' : way > 0 ? `${money(way)} is on its way to you` : earned ? `${money(p.open.total)} is ready for the next paper` : 'Nothing is ready yet'}</h2><p className="mt-1 max-w-[62ch] text-lg">Your part comes from us, after a centre has paid us. The centre does not pay more because of you.</p></section>
            <Tiles tiles={[{ area: 'money', icon: Banknote, value: money(Math.max(0, p.open.total)), label: 'For the next paper' }, { area: 'day', icon: Clock, value: money(p.open.waits), label: 'Centre has not paid yet' }, { area: 'centres', icon: FileText, value: money(way), label: 'Written, not paid' }, { area: 'support', icon: Check, value: money(p.paid), label: 'Paid to you' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card area="store" title="What counts now" note={p.plan ? `Since ${day(p.plan.from)}, of what a centre has paid without VAT` : undefined}>{p.plan ? <p className="break-words first-letter:uppercase">{planSays(p.plan)}.</p> : <p>HQ has not set the percentages yet. Until then nothing is counted, and nobody can tell you an amount.</p>}</Card>
                    <Card area="centres" title="Your bank account" note={`A new account waits ${bankWaitDays} days. That protects you if somebody has your phone`}>
                        {typing ? <Bank onDone={() => setTyping(false)} /> : <>{p.bank ? <p className="flex items-start gap-2 break-words"><Landmark aria-hidden className="shrink-0" />{p.bank.words}</p> : <p>You have not typed one yet.</p>}{p.bank?.waits && <p className="mt-2"><Pill area="day" icon={Clock}>Ready on {day(p.bank.waits)}</Pill></p>}{!frame.me.ended && <Button quiet className="mt-3" onClick={() => setTyping(true)}>{p.bank ? 'Use another account' : 'Type my account'}</Button>}</>}</Card>
                </div>
                <div className="grid gap-4">
                    <Card area="money" title="For the next paper" note={p.open.total < 0 ? 'Below zero: it comes off the next one' : undefined}>{p.open.ready.length === 0 ? <p>Nothing yet. A line comes when a centre has paid.</p> : <><AgentLines lines={p.open.ready} caption="For the next paper" /><p className="mt-2 flex justify-between"><b>Together</b><b className="num text-xl">{money(p.open.total)}</b></p></>}</Card>
                    <MonthChart title="Written for you" note="Last 6 months" name="Commission" m={p.months} format={(c) => money(c)} />
                </div>
            </div>
            <Card area="centres" title="Papers" note="We pay them by bank" className="mt-4">{p.papers.length === 0 ? <p>No paper yet.</p> : <ul className="grid gap-3 lg:grid-cols-2">{p.papers.map((x) => <li key={x.id} data-testid="paper" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">Paper {x.number}, {money(x.total)}</b>{x.paid ? <Pill area="money" icon={Check}>Paid on {day(x.paid)}</Pill> : <Pill area="day" icon={Clock}>Not paid yet</Pill>}</div><AgentLines lines={x.lines} caption={`Paper ${x.number}`} /></li>)}</ul>}</Card>
        </AgentShell>
    );
}
