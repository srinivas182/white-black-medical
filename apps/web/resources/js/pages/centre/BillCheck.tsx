import { newKey } from '@bwm/domain/bill';
import { between, checkHead, checkLook, checksShown, compared, type CheckBoard, type CheckFilter, type CheckRow, type PriceFixRow, type PriceSign } from '@bwm/domain/bill-check';
import { stayUnits } from '@bwm/domain/stay-prices';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleCheck, Scale, Tag, TriangleAlert, Trophy } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day, daysIn, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** Asks for the right price. The number of the old system is not filled in: it can be the wrong one. */
function Repair({ s, onDone }: { s: PriceSign; onDone: () => void }) {
    const form = useForm({ list: s.list, item: s.item, cents: '', words: '', key: newKey() });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/bill-check/prices', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="The right price" unit="as it stands in the agreement, with VAT" htmlFor="fix-cents" error={form.errors.cents}><input id="fix-cents" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.cents} onChange={(e) => { form.setData('cents', e.target.value); form.clearErrors('cents'); }} /></Field>
            <Field label="Where does it stand?" unit="paper, day and page" htmlFor="fix-words" error={form.errors.words}><input id="fix-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Ask a second person</Button></div>
        </form>
    );
}

/** The second person types the price from the paper. Whoever only taps yes has not looked. */
function Yes({ f, onDone }: { f: PriceFixRow; onDone: () => void }) {
    const form = useForm({ cents: '' });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bill-check/prices/${f.id}/yes`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Type the price from the paper" unit="the page compares it with what was asked for" htmlFor={`yes-${f.id}`} error={form.errors.cents}><input id={`yes-${f.id}`} inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.cents} onChange={(e) => { form.setData('cents', e.target.value); form.clearErrors('cents'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Yes, it is right</Button></div>
        </form>
    );
}

function Fix({ f, may }: { f: PriceFixRow; may: boolean }) {
    const [does, setDoes] = useState<'' | 'yes' | 'no'>('');
    const look = { asks: ['day', 'Waits for a second person'], yes: ['money', 'Repaired'], no: ['control', 'Stays as it was'] }[f.state] as ['day', string];
    return (
        <li className="grid content-start gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{f.name}</h3><Pill area={look[0]}>{look[1]}</Pill></div>
            <p>{daysIn(f.list)}</p>
            <p className="num text-2xl">{money(f.before)} <span className="font-body text-base font-normal text-mute">{stayUnits[f.unit].toLowerCase()}, before</span></p>
            {f.state !== 'no' && (f.cents === null ? <p>The new price is not shown to you. You type it from the paper.</p> : <p className="num text-2xl">{money(f.cents)} <span className="font-body text-base font-normal text-mute">{f.state === 'yes' ? 'counts now' : 'asked for'}</span></p>)}
            <p className="break-words"><b>{f.by}:</b> {f.words} <span className="text-mute">({day(f.at.slice(0, 10))})</span></p>
            {f.answer && <p className="break-words"><b>{f.answer.by}:</b> {f.answer.words ?? 'Yes'} <span className="text-mute">({day(f.answer.at.slice(0, 10))})</span></p>}
            {f.also.length > 0 && f.state !== 'no' && <p className="rounded-2xl bg-[#fff1cf] p-3 break-words"><b>The old number stands in other lists too:</b> {f.also.map(daysIn).join('; ')}. Look at each one.</p>}
            {f.state === 'asks' && (f.mine ? <p className="font-semibold">Somebody else has to say yes to your own repair.</p> : !may ? <p>Finance or a manager says yes.</p> : does === 'yes' ? <Yes f={f} onDone={() => setDoes('')} /> : does === 'no' ? <WordsForm path={`/centre/bill-check/prices/${f.id}/no`} name="words" label="Why not?" button="The price stays" onDone={() => setDoes('')} />
                : <div className="flex flex-wrap gap-2.5"><Button className={small} aria-label={`Look at the paper: ${f.name}`} onClick={() => setDoes('yes')}>Look at the paper</Button><Button quiet className={small} aria-label={`No: ${f.name}`} onClick={() => setDoes('no')}>No</Button></div>)}
        </li>
    );
}

const columns = [
    { title: 'Patient', cell: (r: CheckRow) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Stay {r.number}, until {day(r.gone)}</span></span> },
    { title: 'Now', cell: (r: CheckRow) => <span className="grid justify-items-start gap-1 max-sm:justify-items-end"><Pill area={checkLook[r.state].area}>{checkLook[r.state].words}</Pill>{r.old && <span className="font-semibold">{r.made ? 'Made with the old price' : 'Write it again'}</span>}</span> },
    { title: 'Ours', right: true, cell: (r: CheckRow) => (r.ours === null ? <span className="text-mute">{r.state === 'todo' ? 'Shown later' : 'None'}</span> : money(r.ours)) },
    { title: 'Old system', right: true, cell: (r: CheckRow) => (r.theirs === null ? <span className="text-mute">None</span> : money(r.theirs)) },
    { title: 'Difference', right: true, cell: (r: CheckRow) => (r.ours === null || r.theirs === null ? '' : <b className={`num ${r.state === 'open' ? 'text-bad' : ''}`}>{r.theirs === r.ours ? money(0) : `${r.theirs > r.ours ? '+' : '−'} ${money(Math.abs(r.theirs - r.ours))}`}</b>) },
    { title: '', right: true, cell: (r: CheckRow) => <Button quiet={r.state === 'same' || r.state === 'clear'} className={small} aria-label={`${r.state === 'bill' ? 'Write our bill' : r.state === 'todo' ? 'Type the old bill' : 'Open both bills'}: ${r.name}, stay ${r.number}`} onClick={() => router.visit(r.state === 'bill' ? `/centre/stay-bills/${r.id}` : `/centre/bill-check/${r.id}`)}>{r.state === 'bill' ? 'Write our bill' : r.state === 'todo' ? 'Type the old bill' : 'Open both bills'}</Button> },
];

/** Every bill of a stay beside the one of the system of before. */
export default function BillCheck({ board: b, ...frame }: CentreFrame & { board: CheckBoard }) {
    const [only, setOnly] = useState<CheckFilter>('work');
    const [fix, setFix] = useState('');
    const head = checkHead(b);
    const done = compared(b.rows);
    const same = b.rows.filter((r) => r.state === 'same').length;
    const series = [{ name: 'The same to the cent', values: b.chart.same }, { name: 'Different, and open', values: b.chart.open }, { name: 'Different, and clear why', values: b.chart.clear }];
    const n = (f: CheckFilter) => checksShown(b.rows, f).length;
    return (
        <CentreShell at="stayBills" title="Compare the bills" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/stay-bills')}>Bills of stays</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Scale, value: `${done.length} of ${b.rows.length}`, label: 'Bills compared', note: 'Stays of 90 days' }, { area: 'money', icon: CircleCheck, value: String(same), label: 'The same to the cent' }, { area: 'store', icon: TriangleAlert, value: money(between(b.rows)), label: 'Not explained yet', note: `${n('open')} ${n('open') === 1 ? 'bill' : 'bills'}` }, { area: 'day', icon: Trophy, value: String(b.row), label: 'The same in a row', note: 'From the newest stay back' }]} />
            {b.signs.length > 0 && <Card area="store" title="The price behind it" note="The same other price, on one bill or on many. The page does not know who is right" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{b.signs.map((s) => { const k = `${s.list}${s.item}${s.theirs}`; return (
                <li key={k} className="grid content-start gap-2.5 rounded-2xl border-2 border-line p-3.5">
                    <h3 className="text-xl break-words">{s.name}</h3><p>{daysIn(s.listName)}</p>
                    <dl className="grid grid-cols-2 gap-3"><div><dt className="text-mute">Ours</dt><dd className="num text-2xl">{money(s.ours)}</dd></div><div><dt className="text-mute">Old system</dt><dd className="num text-2xl">{money(s.theirs)}</dd></div></dl>
                    <p>{s.bills === 1 ? 'On one bill' : `On ${s.bills} bills`}, together <b>{money(Math.abs(s.off))}</b> {s.off > 0 ? 'more there' : 'less there'}.</p>
                    {fix === k ? <Repair s={s} onDone={() => setFix('')} /> : <Button icon={Tag} className={`${small} justify-self-start max-sm:w-full`} aria-label={`The price here is wrong: ${s.name}`} onClick={() => setFix(k)}>The price here is wrong</Button>}
                    <p className="text-mute">Is the old system wrong? Open the bill, and write it at the line.</p>
                </li>); })}</ul></Card>}
            {b.fixes.length > 0 && <Card area="control" title="Repaired prices" note="Two people for each one. The old list stays readable" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{b.fixes.map((f) => <Fix key={f.id} f={f} may={b.can.yes} />)}</ul></Card>}
            <Card area="money" title="Stays of the last 90 days" note="The largest difference stands first" className="mt-4">
                <div className="mb-3"><Chips label="Which ones?" options={[['work', `To do (${n('work')})`], ['open', `Different (${n('open')})`], ['done', `Done (${n('done')})`], ['all', `All (${b.rows.length})`]] as [CheckFilter, string][]} value={only} onPick={setOnly} /></div>
                <List rows={checksShown(b.rows, only)} id={(r) => r.id} caption="Bills of stays, ours and the old ones" empty="Nothing here." columns={columns} />
            </Card>
            <ChartCard className="mt-4" title="Compared each week" note="By the day when the old bill was typed. The blue part should grow" first="Week from" labels={b.chart.labels} series={series}><ColumnChart label="Bills compared each week" labels={b.chart.labels} series={series} /></ChartCard>
            <p className="mt-4 text-mute">Until your finance says something else, the bill of the old system is the one that counts. This page sends nothing to anybody.</p>
        </CentreShell>
    );
}
