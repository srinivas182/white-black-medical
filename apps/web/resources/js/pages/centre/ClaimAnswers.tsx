import { land } from '@bwm/domain/place';
import { shortMoney } from '@bwm/domain/place';
import { answerAreas, answerWords, canGo, lastArea, lastWords, leftWords, stepWords, type AnswerBoard, type LeftOver } from '@bwm/domain/claims';
import { router } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, Hourglass, Landmark, MailOpen, RefreshCw, Send, Timer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const box = '!size-6 !min-h-0 shrink-0';

/** Finished claims. All that can go are chosen, and one tap sends them. */
function Together({ p, left }: { p: AnswerBoard; left: LeftOver[] }) {
    const [off, setOff] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const go = canGo(p).filter((id) => !off.includes(id));
    const cents = p.ready.filter((r) => go.includes(r.id)).reduce((s, r) => s + r.cents, 0);
    const flip = (id: string) => setOff(off.includes(id) ? off.filter((x) => x !== id) : [...off, id]);
    return (
        <Card area="money" title={p.ready.length ? `${p.ready.length} finished ${p.ready.length === 1 ? 'claim' : 'claims'}` : 'Nothing waits to be sent'} note="Each one is checked again before it leaves" className="mt-4">
            {left.length > 0 && <div role="alert" className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Not sent:</b><ul>{left.map((l) => <li key={l.id} className="break-words"><button type="button" className="min-h-11 text-left underline" onClick={() => router.visit(`/centre/claims/${l.id}`)}>Bill {l.bill}</button>. {l.why}</li>)}</ul></div>}
            {p.ready.length === 0 ? <p>Claims come here when somebody has finished them.</p> : <>
                {p.works ? <Button icon={Send} className="min-h-14 max-sm:w-full" disabled={go.length === 0 || busy} onClick={() => router.post('/centre/claims/send', { ids: go }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setOff([]) })}>{go.length ? `Send ${go.length} ${go.length === 1 ? 'claim' : 'claims'}, ${money(cents)}` : 'Choose at least one'}</Button>
                    : <p>The link to the medical aids is not connected. Open each claim and send it by hand.</p>}
                <ul aria-label="Finished claims" tabIndex={0} className="mt-3 grid max-h-96 gap-2 overflow-y-auto lg:grid-cols-2">{p.ready.map((r) => {
                    const words = <span className="min-w-0 flex-1 break-words"><b>{r.patient}</b><span className="block text-mute">Bill {r.bill}, {r.scheme || 'no medical aid'}, {money(r.cents)}</span>{r.why && <span className="block font-semibold">{r.why}</span>}</span>;
                    return <li key={r.id} className={`rounded-2xl border-[1.5px] ${r.why ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>{p.works && !r.why
                        ? <label className="flex min-h-14 cursor-pointer items-center gap-3 p-3"><input type="checkbox" className={box} aria-label={`Send the claim of ${r.patient}, bill ${r.bill}`} checked={go.includes(r.id)} onChange={() => flip(r.id)} />{words}</label>
                        : <div className="flex items-center gap-3 p-3">{words}<Button quiet className={small} aria-label={`Open the claim of ${r.patient}, bill ${r.bill}`} onClick={() => router.visit(`/centre/claims/${r.id}`)}>Open</Button></div>}</li>;
                })}</ul></>}
        </Card>
    );
}

/** The day of who works with claims: send, read, decide, and never miss a last day. */
export default function ClaimAnswers({ page: p, left, ...frame }: CentreFrame & { page: AnswerBoard; left: LeftOver[] }) {
    const n = p.numbers;
    const series = [{ name: 'Asked for', values: p.weeks.asked }, { name: 'They pay', values: p.weeks.paid }];
    const rand = shortMoney;
    const moving = p.works && n.waiting > 0;
    useEffect(() => { if (!moving) return; const t = setInterval(() => router.reload({ only: ['page'] }), 10_000); return () => clearInterval(t); }, [moving]);
    return (
        <CentreShell at="claims" title="Send and read answers" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button>{frame.new.includes('match-payments') && <Button quiet icon={Landmark} onClick={() => router.visit('/centre/matching')}>Match payments</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.work ? `${n.work} ${n.work === 1 ? 'answer needs' : 'answers need'} you` : 'Every answer is read'}</h2>
                    <p className="mt-1 text-lg">An answer is only words. Money is written down when you have seen it in your account, and no patient is asked before you decide.</p></div>
                {p.works && n.waiting > 0 && <Button quiet icon={RefreshCw} className="max-sm:w-full" onClick={() => router.post('/centre/claims/answers/look', {}, { preserveScroll: true })}>Ask for answers now</Button>}
            </section>
            <Tiles tiles={[{ area: 'centres', icon: Hourglass, value: String(n.waiting), label: 'Wait for an answer', note: money(n.waitingCents) }, { area: 'day', icon: MailOpen, value: String(n.work), label: 'Answers to work on' }, { area: 'support', icon: CalendarClock, value: String(n.soon), label: 'Last day in 30 days', note: n.late ? `${n.late} ${n.late === 1 ? 'answer is' : 'answers are'} late` : undefined }, { area: 'money', icon: Timer, value: n.days === null ? 'None yet' : `${n.days} ${n.days === 1 ? 'day' : 'days'}`, label: 'Until the money is there' }]} />
            <Together p={p} left={left} />
            <Card title="Answers" note="What you have to do stands first" className="mt-4">
                <List rows={p.work} id={(r) => r.id} caption="Answers" empty="Nothing to do. New answers come up here." columns={[
                    { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block break-words text-mute">Bill {r.bill}, {r.scheme}, {day(r.answered)}</span></span> },
                    { title: 'Answer', cell: (r) => <span><Pill area={answerAreas[r.kind]}>{answerWords[r.kind].title}</Pill>{r.reason && <span className="mt-1 block break-words text-mute">They say: {r.reason}</span>}</span> },
                    { title: 'Next', cell: (r) => <span className="font-semibold">{r.step === 'read' && r.kind === 'none' ? 'Read why' : stepWords[r.step].words}</span> },
                    { title: 'They pay', right: true, cell: (r) => <span className="tabular-nums">{r.kind === 'needs' ? 'Not decided' : `${money(r.said)} of ${money(r.cents)}`}</span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the answer for ${r.patient}, bill ${r.bill}`} onClick={() => router.visit(`/centre/claims/${r.id}`)}>Open</Button> },
                ]} />
            </Card>
            <Card area="support" title="Last days" note="The soonest first" className="mt-4">
                {p.last.length === 0 ? <p>Nothing ends in the next 30 days.</p> : <ul aria-label="Last days" tabIndex={0} className="grid max-h-[32rem] gap-2.5 overflow-y-auto lg:grid-cols-2">{p.last.map((r) => <li key={r.claimId} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                    <div className="min-w-40 flex-1"><Pill area={lastArea(r)}>{r.kind === 'wait' ? `${-r.days} ${r.days === -1 ? 'day' : 'days'} late` : leftWords(r.days)}</Pill><b className="mt-1.5 block break-words">{r.patient}, bill {r.bill}</b><span className="block text-mute">{lastWords[r.kind].title}: {day(r.day)}. {money(r.cents)}</span><span className="block">{r.kind === 'wait' ? 'Call them. Now they have to show what is wrong, not you.' : lastWords[r.kind].todo}</span></div>
                    <Button quiet className={small} aria-label={`Open the claim of ${r.patient}, bill ${r.bill}, before its last day`} onClick={() => router.visit(`/centre/claims/${r.claimId}`)}>Open</Button></li>)}</ul>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Asked for, and what they pay" note="By the day of the answer, 8 weeks" first="Week from" labels={p.weeks.labels} series={series} format={money}><LineChart label="Asked for, and what they pay" labels={p.weeks.labels} series={series} format={money} axis={rand} /></ChartCard>
                <Card title="Why they pay less" note="Money that did not come, 90 days. Their own words">{p.reasons.length ? <BarList rows={p.reasons} format={money} /> : <p>They paid everything.</p>}</Card>
                <Card title="What each medical aid pays" note={`Of each ${money(10_000)} that you ask for, 90 days`}>{p.schemes.length ? <BarList rows={p.schemes} max={100} format={(v) => `${land().sign}${v}`} /> : <p>No answers yet.</p>}</Card>
                <Card title="Sent together" note="The last 5 groups">{p.groups.length ? <ul className="grid gap-2">{p.groups.map((g) => <li key={g.number} className="border-b border-line pb-2 last:border-0"><b>Group {g.number}</b>, {g.many} {g.many === 1 ? 'claim' : 'claims'}, {money(g.cents)}<span className="block text-mute">{when(g.at)}. {g.arrived} arrived, {g.refused} refused, {g.answered} answered</span></li>)}</ul> : <p>Nothing was sent as a group yet.</p>}</Card>
            </div>
        </CentreShell>
    );
}
