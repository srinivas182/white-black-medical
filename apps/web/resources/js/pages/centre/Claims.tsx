import { claimSays, leftWords, problemOf, sorted, whoWords, type ClaimBoard, type ClaimRow } from '@bwm/domain/claims';
import { router } from '@inertiajs/react';
import { Files, GraduationCap, CircleCheckBig, Clock, MailOpen, Plug, PlugZap, Scale, Settings, Target, Stethoscope, Wrench } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const kinds = [['work', 'To do'], ['doctor', 'Waits for the code'], ['ready', 'Ready'], ['done', 'Over'], ['all', 'All']] as const;
type Kind = (typeof kinds)[number][0];
const isKind = (r: ClaimRow, k: Kind) => { const s = claimSays(r).key; return k === 'all' || (k === 'work' ? ['doctor', 'repair', 'send'].includes(s) : k === 'ready' ? ['ready', 'going'].includes(s) : k === 'done' ? ['given', 'closed'].includes(s) : s === k); };

/** What the first problem is, and who repairs it. */
function First({ r }: { r: ClaimRow }) {
    const p = sorted(r.problems)[0];
    if (!p || r.state !== 'open') return null;
    return <span className="block break-words text-mute">{problemOf(p.key).title}{p.about && `: ${p.about}`}. {whoWords[problemOf(p.key).who]}{r.problems.length > 1 && `, and ${r.problems.length - 1} more`}</span>;
}

/** All claims of the centre. A doctor sees the own ones, and the desk sees whom to ask about before they come. */
export default function Claims({ board: b, ...frame }: CentreFrame & { board: ClaimBoard }) {
    const [kind, setKind] = useState<Kind>('work');
    const mine = b.rows.filter((r) => r.mine && r.state === 'open' && !r.confirmed);
    const rows = b.rows.filter((r) => isKind(r, kind));
    const series = [{ name: 'New', values: b.weeks.made }, { name: 'Finished', values: b.weeks.ready }];
    const setUp = b.setup.number && b.setup.list && b.setup.codes >= b.setup.services;
    const head = b.may.confirm && mine.length ? `${mine.length} ${mine.length === 1 ? 'claim waits' : 'claims wait'} for your code` : b.may.work ? (b.numbers.repair ? `${b.numbers.repair} to repair` : b.numbers.doctor ? `${b.numbers.doctor} wait for a code` : 'Nothing to repair') : b.toCheck.length ? `${b.toCheck.length} to ask before they come` : 'Nothing waits for you';
    return (
        <CentreShell at="claims" title="Claims" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head}</h2><p className="mt-1 text-lg">{b.rows.length > 0 && <>{money(b.openCents)} is not claimed yet. </>}Each claim is checked before it leaves. The money goes from the medical aid straight to your centre.</p></div>
                {b.answers && <Button icon={MailOpen} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/answers')}>Send and read answers{b.answers.waiting > 0 && `, ${b.answers.waiting} new`}</Button>}
                {b.link && b.may.work && <Button quiet icon={b.link.works ? PlugZap : Plug} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/link')}>{b.link.works ? 'The link works' : 'Link not connected'}{b.link.lost > 0 && `, ${b.link.lost} without an answer`}</Button>}
                {b.proof && <Button quiet icon={Files} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/proof')}>Papers and letters{b.proof.waiting > 0 && `, ${b.proof.waiting} wait`}</Button>}
                {b.better && <Button quiet icon={Target} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/better')}>Paid at the first try</Button>}
                {b.side && <Button quiet icon={Scale} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/side')}>Side by side</Button>}
                {b.learns && <Button quiet icon={GraduationCap} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/learning')}>Help with codes</Button>}
                {b.may.setup && <Button quiet icon={Settings} className="max-sm:w-full" onClick={() => router.visit('/centre/claims/setup')}>Settings of claims</Button>}
            </section>
            {(b.may.work || b.may.confirm) && <Tiles tiles={[{ area: 'day', icon: Stethoscope, value: String(b.numbers.doctor), label: 'Wait for a code' }, { area: 'support', icon: Wrench, value: String(b.numbers.repair), label: 'To repair' }, { area: 'money', icon: CircleCheckBig, value: String(b.numbers.ready), label: 'Ready' }, { area: 'control', icon: Clock, value: String(b.numbers.soon), label: 'Soon too late' }]} />}
            {b.may.setup && !setUp && <Card area="setup" title="First fill this in once" note="Without it no claim gets ready" className="mt-4">
                <ul className="mb-3 grid gap-1.5"><li>{b.setup.number ? '✓' : '○'} Practice number of the centre</li><li>{b.setup.codes >= b.setup.services ? '✓' : '○'} Codes of your services: {b.setup.codes} of {b.setup.services}</li><li>{b.setup.list ? '✓' : '○'} Your list of codes for illnesses</li></ul>
                <Button onClick={() => router.visit('/centre/claims/setup')}>Fill it in</Button></Card>}
            {b.older > 0 && <Card area="day" title={`${b.older} older ${b.older === 1 ? 'bill has' : 'bills have'} no claim`} note="They can still be sent" className="mt-4"><Button onClick={() => router.post('/centre/claims/older', {}, { preserveScroll: true })}>Bring them in</Button></Card>}
            {(b.may.work || b.may.confirm) && <>
                <Card title="Claims" note="What is soon too late stands first" className="mt-4">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{kinds.map(([k, w]) => <button key={k} type="button" aria-pressed={kind === k} className={chip(kind === k)} onClick={() => setKind(k)}>{w}</button>)}</div>
                    <List rows={rows} id={(r) => r.id} caption="Claims" empty={b.rows.length ? 'None here. Good.' : 'A claim starts by itself with each bill of a medical aid.'} columns={[
                        { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block break-words text-mute">Bill {r.bill}, {day(r.day)}, {r.scheme || 'no medical aid'}</span></span> },
                        { title: 'State', cell: (r) => <span><Pill area={claimSays(r).area}>{claimSays(r).words}</Pill><First r={r} /></span> },
                        { title: 'Time left', cell: (r) => (r.state === 'open' || r.state === 'ready' ? <span className={r.days <= 30 ? 'font-semibold text-bad' : ''}>{leftWords(r.days)}</span> : <span className="text-mute">Over</span>) },
                        { title: 'Amount', right: true, cell: (r) => <span className="tabular-nums">{money(r.cents)}</span> },
                        { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the claim of ${r.patient}, bill ${r.bill}`} onClick={() => router.visit(`/centre/claims/${r.id}`)}>Open</Button> },
                    ]} />
                </Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card title="What is missing most" note="In claims that are not finished">{b.missing.length ? <BarList rows={b.missing.map((m) => ({ name: problemOf(m.key).title, value: m.count, note: whoWords[problemOf(m.key).who] }))} /> : <p>Nothing is missing.</p>}</Card>
                    <ChartCard title="New and finished" note="Last 8 weeks" first="Week from" labels={b.weeks.labels} series={series}><LineChart label="New and finished" labels={b.weeks.labels} series={series} /></ChartCard>
                </div>
            </>}
            {b.toCheck.length > 0 && <Card area="centres" title="Ask before they come" note={b.link?.works ? 'The program asks by itself. These still have no answer' : 'Is the person a member, and is there money left?'} className="mt-4">
                <ul className="grid gap-2.5 lg:grid-cols-2">{b.toCheck.map((v) => <li key={v.visitId} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0"><b className="font-head text-lg break-words">{v.patient}</b><p className="break-words text-mute">{when(v.at)}, {v.scheme}</p></div><Button quiet className={small} aria-label={`Medical aid of ${v.patient}`} onClick={() => router.visit(`/centre/claims/patients/${v.patientId}`)}>Medical aid</Button></li>)}</ul></Card>}
        </CentreShell>
    );
}
