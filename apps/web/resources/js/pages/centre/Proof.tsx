import { appealWords, boardHead, stepWords, type ProofBoard, type Won } from '@bwm/domain/proof';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Clock, FileStack, MailQuestion } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const days = (n: number) => (n < 0 ? `${-n} ${n === -1 ? 'day' : 'days'} late` : n === 0 ? 'Today' : n === 1 ? '1 day left' : `${n} days left`);

function Bars({ title, note, rows }: { title: string; note: string; rows: Won[] }) {
    const most = Math.max(1, ...rows.map((r) => r.all));
    return <Card title={title} note={note}>{rows.length ? <ul className="grid gap-3">{rows.map((r) => <li key={r.name}><p className="flex justify-between gap-3"><span className="min-w-0 break-words">{r.name}</span><b className="shrink-0 tabular-nums">{r.won} of {r.all}</b></p><div aria-hidden className="mt-1 h-2.5 rounded-full bg-[#eef1f8]"><div className="flex h-full gap-0.5" style={{ width: `${(100 * r.all) / most}%` }}><span className="rounded-full bg-[#3f55dd]" style={{ width: `${(100 * r.won) / r.all}%` }} /><span className="flex-1 rounded-full bg-[#b9c1d6]" /></div></div><p className="text-mute">{money(r.cents)} more</p></li>)}</ul> : <p>No letter has come to its end yet.</p>}</Card>;
}

/** What medical aids want to see, letters that ask again, and who can look from outside. */
export default function Proof({ page: b, ...frame }: CentreFrame & { page: ProofBoard }) {
    const n = b.numbers;
    const head = boardHead(b);
    const go = (id: string) => router.visit(`/centre/claims/${id}/proof`);
    const who = (r: { patient: string; scheme: string; bill: number }) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block break-words text-mute">{r.scheme}, bill {r.bill}</span></span>;
    const series = [{ name: 'In time', values: b.weeks.inTime }, { name: 'Too late', values: b.weeks.late }];
    return (
        <CentreShell at="claims" title="Papers and letters" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></section>
            {b.work && <Tiles tiles={[{ area: 'day', icon: FileStack, value: String(n.open), label: 'Papers to give', note: n.late ? `${n.late} too late` : undefined }, { area: 'centres', icon: Clock, value: n.given ? `${n.inTime} of ${n.given}` : '0', label: 'Given in time', note: '180 days' }, { area: 'money', icon: BadgeCheck, value: money(n.wonCents), label: 'More after a letter', note: `${money(n.bankCents)} seen in the account` }, { area: 'support', icon: MailQuestion, value: String(n.questions), label: 'Questions to answer' }]} />}
            <Card title="Asked for" note="Least time first" className="mt-4"><List rows={b.asks} id={(r) => r.id} caption="Asked for" empty="Nobody asks for papers now." columns={[{ title: 'Claim', cell: who }, { title: 'Step', cell: (r) => <span><Pill area={stepWords[r.step].area}>{stepWords[r.step].title}</Pill><span className="mt-1 block text-mute">{r.ready} of {r.all} papers looked at</span></span> }, { title: 'Until', cell: (r) => <span>{day(r.until)}<b className={`block ${r.days < 0 ? 'text-bad' : ''}`}>{days(r.days)}</b></span> }, { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the papers of ${r.patient}`} onClick={() => go(r.claimId)}>Open</Button> }]} /></Card>
            {b.work && <>
                <Card title="Letters that ask again" note="While a letter is on its way, nobody asks the patient for the rest" className="mt-4"><List rows={b.letters} id={(r) => r.id} caption="Letters that ask again" empty="No letter is on its way." columns={[{ title: 'Claim', cell: who }, { title: 'Step', cell: (r) => <span><Pill area={appealWords[r.state].area}>{appealWords[r.state].title}</Pill><span className="mt-1 block break-words text-mute">{r.to}</span></span> }, { title: 'We ask for', right: true, cell: (r) => <b className="num">{money(r.open)}</b> }, { title: 'Answer until', cell: (r) => (r.due && r.days !== null ? <span>{day(r.due)}<b className={`block ${r.days < 0 ? 'text-bad' : ''}`}>{days(r.days)}</b></span> : <span className="text-mute">Not sent</span>) }, { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the letter of ${r.patient}`} onClick={() => go(r.claimId)}>Open</Button> }]} /></Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <ChartCard title="Given in time" note="Papers, by week" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="Given in time" labels={b.weeks.labels} series={series} /></ChartCard>
                    <Card title="Who can look now" note="Each look is written down, and the patient sees it"><List rows={b.doors} id={(r) => r.id} caption="Who can look now" empty="Nobody from outside." columns={[{ title: 'Person', cell: (r) => <span><b className="break-words">{r.who}</b><span className="block break-words text-mute">{r.company}, until {when(r.until)}</span></span> }, { title: '', right: true, cell: (r) => <Button quiet={!r.questions} className={small} aria-label={`Open the claim for ${r.who}`} onClick={() => go(r.claimId)}>{r.questions ? `${r.questions} ${r.questions === 1 ? 'question' : 'questions'}` : 'Open'}</Button> }]} /></Card>
                    <Bars title="Each medical aid" note="Letters where it paid more, 180 days" rows={b.schemes} />
                    <Bars title="Each reason" note="In the words of the medical aid" rows={b.reasons} />
                </div></>}
        </CentreShell>
    );
}
