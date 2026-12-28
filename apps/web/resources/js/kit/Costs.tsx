import { costHead, costLook, type CostPage, type CostRow } from '@bwm/domain/hosting';
import { money } from '@bwm/domain/place';
import { useForm } from '@inertiajs/react';
import { Coins, Plus } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from './charts';
import { List } from './List';
import { day } from './money';
import { small, taken, WordsForm } from './special';
import { Button, Card, Field, Pill } from './ui';

function Limit({ r, onDone }: { r: CostRow; onDone: () => void }) {
    const form = useForm({ cell: r.cell, value: r.limit === null ? '' : (r.limit / 100).toFixed(2), source: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/room/limit', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="A month may cost, without VAT" unit="leave empty for no limit" htmlFor="limit-value" error={form.errors.value}><input id="limit-value" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value); form.clearErrors('value'); }} /></Field>
            <Field label="Who decided it, and when?" htmlFor="limit-source" error={form.errors.source}><input id="limit-source" maxLength={200} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Bill({ p, onDone }: { p: CostPage; onDone: () => void }) {
    const form = useForm({ cell: p.rows[1]?.cell ?? '', month: p.choices[0]!.key, value: '', source: '', key: crypto.randomUUID() });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post('/hq/room/charges', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="For which cell?" htmlFor="bill-cell"><select id="bill-cell" value={form.data.cell} onChange={(e) => form.setData('cell', e.target.value)}>{p.rows.map((r) => <option key={r.cell} value={r.cell}>{r.title}</option>)}</select></Field>
            <Field label="For which month?" htmlFor="bill-month" error={form.errors.month}><select id="bill-month" value={form.data.month} onChange={(e) => form.setData('month', e.target.value)}>{p.choices.map((c) => <option key={c.key} value={c.key}>{c.title}</option>)}</select></Field>
            <Field label="Amount without VAT" htmlFor="bill-value" error={form.errors.value}><input id="bill-value" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value); form.clearErrors('value'); }} /></Field>
            <Field label="Which bill is it?" htmlFor="bill-source" error={form.errors.source}><input id="bill-source" maxLength={200} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the bill</Button></div>
        </form>
    );
}

/** What a month may cost, and the bills that people typed in. */
export function Costs({ p }: { p: CostPage }) {
    const [change, setChange] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [back, setBack] = useState(0);
    const wrong = p.lines.find((l) => l.id === back && !l.gone);
    return (
        <>
            <Card area="money" title="What a month may cost" note={costHead(p.rows, p.warn)} className="mt-4">
                <ul className="grid gap-2.5 lg:grid-cols-2">{p.rows.map((r) => (
                    <li key={r.cell} data-area={costLook[r.state].area} className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${r.state === 'near' || r.state === 'over' ? 'border-k bg-k-tint' : 'border-line'}`}>
                        <div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg break-words">{r.title}</b><Pill area={costLook[r.state].area}>{costLook[r.state].words}</Pill></div>
                        <p className="mt-1"><b className="num text-lg">{money(r.charged)}</b>{r.limit === null ? ' in bills' : <> of {money(r.limit)}, {r.share} percent</>}<span className="text-mute"> in {p.month}</span></p>
                        {r.limit !== null && <svg viewBox="0 0 100 6" preserveAspectRatio="none" className="mt-2 h-3 w-full" aria-hidden><rect width="100" height="6" className="fill-[#eceff6]" /><rect width={Math.min(100, r.share ?? 0)} height="6" className="fill-k" /></svg>}
                        <p className="mt-2 text-mute">The month before: {money(r.before)}.{r.counted !== null && ` As we count, a full month costs ${r.complete ? '' : 'at least '}${money(r.counted)}.`}</p>
                        {r.on && <p className="break-words text-mute">{r.source}. {r.by}, {day(r.on)}</p>}
                        {p.maySet && (change === r.cell ? <Limit r={r} onDone={() => setChange(null)} /> : <Button quiet className={`${small} mt-3`} aria-label={`${r.limit === null ? 'Set the limit' : 'Change the limit'}: ${r.title}`} onClick={() => setChange(r.cell)}>{r.limit === null ? 'Set the limit' : 'Change the limit'}</Button>)}
                    </li>))}</ul>
            </Card>
            <div className="mt-4 grid gap-4">
                <ChartCard title="All cells by month" note="Bills without VAT" first="Month" labels={p.months.labels} format={money} series={[{ name: 'Bills', values: p.months.values }]}>{p.months.values.some((v) => v > 0) ? <ColumnChart label="Bills by month" labels={p.months.labels} format={money} axis={(n) => `${Math.round(n / 100_000)}k`} series={[{ name: 'Bills', values: p.months.values }]} /> : <p className="flex items-center gap-2"><Coins aria-hidden size={22} />Nothing written down yet.</p>}</ChartCard>
                <Card title="Bills of the hosting" note="Typed in by a person. No account is connected">
                    {adding ? <Bill p={p} onDone={() => setAdding(false)} /> : <Button quiet icon={Plus} className="mb-4 !min-h-11" onClick={() => setAdding(true)}>Write down a bill</Button>}
                    {wrong && <div className="mb-4"><p className="font-semibold break-words">Take back: {wrong.source}, {money(wrong.cents)}</p><WordsForm key={wrong.id} path={`/hq/room/charges/${wrong.id}/back`} label="What was wrong?" button="Take it back" onDone={() => setBack(0)} /></div>}
                    <List rows={p.lines} id={(l) => String(l.id)} caption="Bills of the hosting" empty="No bill yet." columns={[
                        { title: 'Bill', cell: (l) => <span className="break-words"><b>{l.source}</b><span className="block text-mute">{l.cell}, {l.month}. {l.by}, {day(l.on)}</span></span> },
                        { title: 'Amount', right: true, cell: (l) => <span className="tabular-nums whitespace-nowrap">{money(l.cents)}</span> },
                        { title: '', right: true, cell: (l) => (l.gone ? <Pill area="control">Taken back</Pill> : l.back ? null : <Button quiet className={small} aria-label={`Take back: ${l.source}`} onClick={() => setBack(l.id)}>Take back</Button>) },
                    ]} />
                </Card>
            </div>
        </>
    );
}
