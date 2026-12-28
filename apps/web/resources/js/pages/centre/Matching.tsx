import { daySays, matchRules, remitSays, type AskColumns, type LetGoRow, type MatchPage, type RestRow } from '@bwm/domain/matching';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck, Check, CircleHelp, FileUp, Landmark, ListChecks, Scale, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { ColumnPick } from '@/kit/matching';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const titles = Object.fromEntries(Object.entries(matchRules.columns).map(([k, c]) => [k, c.title]));

/** The list that came with a payment. It is read once and thrown away. */
function ReadList({ page: p, ask, onDone }: { page: MatchPage; ask: AskColumns | null; onDone: () => void }) {
    const form = useForm<{ file: File | null; scheme: string; on: string; mark: string; chosen: Record<string, string> }>({ file: null, scheme: '', on: '', mark: '', chosen: {} });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, mark: ask?.mark ?? '', chosen: ask ? d.chosen : {} })); form.post('/centre/matching', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Which medical aid paid?" htmlFor="m-scheme" error={e.scheme}><input id="m-scheme" list="m-schemes" maxLength={80} autoComplete="off" value={form.data.scheme} onChange={(x) => { form.setData('scheme', x.target.value); form.clearErrors('scheme'); }} /></Field><datalist id="m-schemes">{p.known.map((s) => <option key={s} value={s} />)}</datalist>
                <Field label="Their list of the payment" unit="CSV" htmlFor="m-file" error={e.file}><input id="m-file" type="file" accept=".csv,.txt" onChange={(x) => { form.setData('file', x.target.files?.[0] ?? null); form.clearErrors(); }} /></Field>
            </div>
            {(e.on || form.data.on) && <Field label="When did they pay?" htmlFor="m-on" error={e.on}><input id="m-on" type="date" max={p.today} value={form.data.on} onChange={(x) => { form.setData('on', x.target.value); form.clearErrors('on'); }} /></Field>}
            {ask && <ColumnPick ask={ask} titles={titles} value={form.data.chosen} onChange={(c) => { form.setData('chosen', c); form.clearErrors(); }} error={e.columns} />}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={FileUp} className="min-h-14 max-sm:flex-1" disabled={form.processing || !form.data.file}>Read the list</Button></div>
            <p className="text-mute">We read it once and do not keep the file. Names and numbers in it are locked.</p>
        </form>
    );
}

function Rest({ r }: { r: RestRow }) {
    const [go, setGo] = useState(false);
    return (
        <li data-testid="rest" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-3"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{r.patient}</b><span className="block text-mute">Bill {r.number}, {day(r.day)}. {money(r.aid)} of {money(r.total)} came</span></span><b className="num text-xl">{money(r.open)}</b></div>
            {r.why && <p className="mt-1 break-words">They say: {r.why}</p>}
            {go ? <WordsForm path={`/centre/matching/bills/${r.id}/let-go`} label="Why do we let it go?" button="Ask a second person" onDone={() => setGo(false)} />
                : <div className="mt-2.5 flex flex-wrap gap-2"><Button className={small} aria-label={`The patient pays: bill ${r.number}`} onClick={() => router.visit(`/centre/bills/${r.id}`)}>The patient pays</Button>{r.claimId && <Button quiet className={small} aria-label={`Ask the medical aid again: bill ${r.number}`} onClick={() => router.visit(`/centre/claims/${r.claimId}`)}>Ask the medical aid again</Button>}<Button quiet className={small} aria-label={`Let it go: bill ${r.number}`} onClick={() => setGo(true)}>Let it go</Button></div>}
        </li>
    );
}

function Gone({ l }: { l: LetGoRow }) {
    const say = (yes: boolean) => router.post(`/centre/matching/let-go/${l.id}`, { yes }, { preserveScroll: true });
    return (
        <li className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-center justify-between gap-2"><b className="break-words">{money(l.cents)}, bill {l.number}</b><Pill area={l.state === 'asked' ? 'day' : l.state === 'yes' ? 'money' : 'store'}>{l.state === 'asked' ? 'Waits for a yes' : l.state === 'yes' ? 'Let go' : 'No'}</Pill></div><p className="break-words">{l.patient}: {l.why}</p><p className="text-mute">Asked by {l.by}, {day(l.on)}{l.said && `. Answer of ${l.said}${l.alone ? ', nobody else was there' : ''}`}</p>
            {l.mayAnswer && <div className="mt-2 flex flex-wrap gap-2"><Button className={small} icon={Check} aria-label={`Yes, let go: bill ${l.number}`} onClick={() => say(true)}>Yes, let it go</Button><Button quiet className={small} aria-label={`No, keep it open: bill ${l.number}`} onClick={() => say(false)}>No</Button></div>}</li>
    );
}

/** Money that came finds its bills. What is sure goes by itself, the rest takes one tap. */
export default function Matching({ page: p, columns, ...frame }: CentreFrame & { page: MatchPage; columns: AskColumns | null }) {
    const [reading, setReading] = useState(columns !== null || p.remits.length === 0);
    const n = p.numbers;
    const next = p.remits.find((r) => !r.atBank || r.open > 0);
    const m = p.months;
    const series = [{ name: 'By itself', values: m.itself }, { name: 'By a person', values: m.person }, { name: 'Open', values: m.open }];
    const some = [...m.itself, ...m.person, ...m.open].some((v) => v > 0);
    return (
        <CentreShell at={frame.finance != null ? 'finance' : 'claims'} title="Match payments" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.may.bank ? '/centre/finance/bank' : '/centre/claims/answers')}>{p.may.bank ? 'Bank' : 'Answers'}</Button><Button quiet icon={CalendarCheck} onClick={() => router.visit('/centre/plans')}>Overviews and payment plans</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.open > 0 ? `${n.open} ${n.open === 1 ? 'claim needs' : 'claims need'} one tap` : n.waiting > 0 ? `${n.waiting} ${n.waiting === 1 ? 'payment is' : 'payments are'} not at the bank yet` : p.remits.length ? 'Every payment has its place' : 'Start with the list of a medical aid'}</h2><p className="mt-1 text-lg">Nothing is written down before the bank shows the money. What is sure goes by itself.</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:w-full">{next && <Button icon={ListChecks} className="min-h-14" onClick={() => router.visit(`/centre/matching/${next.id}`)}>Go on</Button>}{!reading && <Button quiet={!!next} icon={FileUp} className="min-h-14" onClick={() => setReading(true)}>Read a list</Button>}</div>
            </section>
            {reading && <Card area="setup" title="Read a list" className="mt-4"><ReadList page={p} ask={columns} onDone={() => setReading(false)} /></Card>}
            <Tiles tiles={[
                { area: n.rate !== null && n.rate >= n.goal ? 'money' : 'day', icon: Sparkles, value: n.rate === null ? 'None yet' : `${n.rate}%`, label: 'Without typing', note: `${n.all} in ${p.reportDays} days. Aim ${n.goal}%` },
                { area: 'centres', icon: ListChecks, value: String(n.open), label: 'Need one tap' }, { area: 'store', icon: CircleHelp, value: money(n.lost), label: 'Nobody knows yet', note: `${n.lostLines} ${n.lostLines === 1 ? 'line' : 'lines'} of the bank, and claims` }, { area: 'support', icon: Scale, value: String(p.rest.length), label: 'Paid short, to decide' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="Payments of medical aids" note="What needs you stands first">{p.remits.length ? <ul className="grid gap-2.5">{p.remits.map((r) => { const s = remitSays(r); return (
                        <li key={r.id}><button type="button" onClick={() => router.visit(`/centre/matching/${r.id}`)} className="flex min-h-16 w-full flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl border-[1.5px] border-line p-3.5 text-left"><span className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{r.scheme}</b><span className="text-mute">{day(r.on)}, {r.many} {r.many === 1 ? 'claim' : 'claims'}{r.reference && `, ${r.reference}`}</span></span><Pill area={s.area}>{s.words}</Pill><b className="num text-xl">{money(r.cents)}</b></button></li>); })}</ul> : <p>None yet. Most medical aids send a list with each payment. Download it as CSV.</p>}</Card>
                    {p.rest.length > 0 && <Card area="support" title="Paid short: who pays the rest?" note="Each one has three ways. Nobody asks the patient before you decide"><ul className="grid gap-2.5">{p.rest.map((r) => <Rest key={r.id} r={r} />)}</ul></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {p.letGo.length > 0 && <Card area="day" title="Money that we let go" note="Always with a second person, and a credit note"><ul className="grid gap-3">{p.letGo.map((l) => <Gone key={l.id} l={l} />)}</ul></Card>}
                    {some && <ChartCard title="How payments found their place" note="Claims of medical aids and money at the bank, 6 months" first="Month" labels={m.labels} series={series}><ColumnChart label="By itself, by a person, and open, per month" labels={m.labels} series={series} /></ChartCard>}
                    {p.schemes.length > 0 && <Card title="Paid less than we asked" note={`In ${p.reportDays} days, for each medical aid`}><BarList rows={p.schemes} format={money} /></Card>}
                    {p.days.length > 0 && <Card title="Days until the money comes" note="From sending the claim. The middle one"><BarList rows={p.days} format={(v) => `${v} ${v === 1 ? 'day' : 'days'}`} /></Card>}
                    {p.bankDays.length > 0 && <Card title="Does the day fit with the bank?" note="All money that is not cash"><ul className="grid gap-2">{p.bankDays.map((d) => { const s = daySays[d.state]; return <li key={d.day} className="flex flex-wrap items-center gap-2.5 border-b border-line pb-2 last:border-0"><span className="min-w-36 flex-1"><b>{day(d.day)}</b><span className="block text-mute">{d.state === 'closed' ? `By ${d.by}` : `${money(d.seen)} of ${money(d.cents)} seen`}</span></span><Pill area={s.area}>{s.words}</Pill>{d.state === 'fits' && <Button quiet className={small} icon={Check} aria-label={`Close ${day(d.day)}`} onClick={() => router.post('/centre/matching/days', { day: d.day }, { preserveScroll: true })}>Close</Button>}</li>; })}</ul></Card>}
                    {p.may.bank && <Button quiet icon={Landmark} onClick={() => router.visit('/centre/finance/bank')}>All lines of the bank</Button>}
                </div>
            </div>
        </CentreShell>
    );
}
