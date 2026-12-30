import { plain } from '@bwm/domain/place';
import { lastsWords, type ShelfState } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Boxes, CalendarClock, Check, ClipboardList, Hourglass, Pencil, Plus, Power, Target, Timer, Truck } from 'lucide-react';
import { useState } from 'react';
import { BranchForm, ShelfPill, type BranchLine } from '@/kit/branches';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Batch { id: string; batch: string; ends: string | null; count: number; state: ShelfState }
interface Goods { id: string; name: string; unit: string; count: number; sold: number; lasts: number | null; batches: Batch[] }
interface Move { id: number; kind: 'in' | 'count' | 'there' | 'here' | 'sold' | 'back'; amount: number; note: string; actor: string; batch: string; product: string; at: string }
interface Props extends VendorFrame { branch: BranchLine; may: { change: boolean }; numbers: { pieces: number; soon: number; waiting: number; send: number; took: number; missed: number }; goods: Goods[]; products: { id: string; name: string }[]; others: { id: string; name: string }[]; weeks: { labels: string[]; values: number[] }; moves: Move[] }

const moved = (m: Move): string => ({ in: 'came in', count: 'counted', there: `to ${m.note}`, here: `from ${m.note}`, sold: `for ${m.note.toLowerCase()}`, back: `back from ${m.note.toLowerCase()}` })[m.kind];

function Add({ branch, products, onBack }: { branch: string; products: Props['products']; onBack: () => void }) {
    const form = useForm({ product: '', batch: '', ends_on: '', amount: '', note: '' });
    const field = (k: 'batch' | 'ends_on' | 'amount' | 'note') => ({ id: k, autoComplete: 'off', value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <Card area="centres" title="Goods came in" note="Batch and end date stand on the box. With them we find every buyer again." className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/branches/${branch}/stock`, { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onBack(); } }); }}>
                <Field label="Product" htmlFor="product" error={form.errors.product}><select id="product" value={form.data.product} onChange={(e) => { form.setData('product', e.target.value); form.clearErrors('product'); }}><option value="" disabled>Choose</option>{products.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                <Field label="How many?" htmlFor="amount" error={form.errors.amount}><input {...field('amount')} inputMode="numeric" maxLength={6} /></Field>
                <Field label="Batch" unit="if it has one" htmlFor="batch" error={form.errors.batch}><input {...field('batch')} maxLength={60} /></Field>
                <Field label="Ends on" unit="if it stands on the box" htmlFor="ends_on" error={form.errors.ends_on}><input {...field('ends_on')} type="date" /></Field>
                <div className="sm:col-span-2"><Field label="Remark" unit="if you want" htmlFor="note" error={form.errors.note}><input {...field('note')} maxLength={160} placeholder="Truck of Monday" /></Field></div>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Put it on the shelf</Button><Button quiet onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Shelf({ b, name, branch, others }: { b: Batch; name: string; branch: string; others: Props['others'] }) {
    const [open, setOpen] = useState<'' | 'count' | 'bring'>('');
    const count = useForm({ found: String(b.count), why: '' });
    const bring = useForm({ to: others[0]?.id ?? '', amount: '' });
    const base = `/vendor/branches/${branch}/stock/${b.id}`;
    const title = b.batch ? `batch ${b.batch} of ${name}` : name;
    const done = { preserveScroll: true, onSuccess: () => setOpen('') };
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2"><span className="min-w-36 flex-1"><b className="block break-words">{b.batch ? `Batch ${b.batch}` : 'Without a batch'}</b><span className="text-mute">{b.ends ? `Ends ${day(b.ends)}` : 'No end date'}</span></span><ShelfPill state={b.state} /><b className="num text-xl">{b.count}</b>
                <span className="flex flex-wrap gap-2 max-sm:w-full max-sm:*:flex-auto"><Button quiet className="!min-h-11 !px-3.5 !text-base" aria-label={`Count ${title}`} aria-expanded={open === 'count'} onClick={() => setOpen(open === 'count' ? '' : 'count')}>Count</Button>{others.length > 0 && <Button quiet className="!min-h-11 !px-3.5 !text-base" aria-label={`Move ${title}`} aria-expanded={open === 'bring'} onClick={() => setOpen(open === 'bring' ? '' : 'bring')}>Move</Button>}</span></div>
            {open === 'count' && <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-[9rem_1fr_auto] sm:items-start" onSubmit={(e) => { e.preventDefault(); count.post(`${base}/count`, done); }}>
                <Field label="I counted" htmlFor={`found-${b.id}`} error={count.errors.found}><input id={`found-${b.id}`} inputMode="numeric" maxLength={6} value={count.data.found} onChange={(e) => { count.setData('found', e.target.value); count.clearErrors(); }} /></Field>
                <Field label="Why is it different?" htmlFor={`why-${b.id}`} error={count.errors.why}><input id={`why-${b.id}`} autoComplete="off" maxLength={160} value={count.data.why} onChange={(e) => { count.setData('why', e.target.value); count.clearErrors(); }} placeholder="3 boxes are wet" /></Field>
                <Button type="submit" className="sm:mt-7" disabled={count.processing}>Save the count</Button></form>}
            {open === 'bring' && <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-[1fr_9rem_auto] sm:items-start" onSubmit={(e) => { e.preventDefault(); bring.post(`${base}/bring`, done); }}>
                <Field label="To which branch?" htmlFor={`to-${b.id}`} error={bring.errors.to}><select id={`to-${b.id}`} value={bring.data.to} onChange={(e) => bring.setData('to', e.target.value)}>{others.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</select></Field>
                <Field label="How many?" htmlFor={`many-${b.id}`} error={bring.errors.amount}><input id={`many-${b.id}`} inputMode="numeric" maxLength={6} value={bring.data.amount} onChange={(e) => { bring.setData('amount', e.target.value); bring.clearErrors(); }} /></Field>
                <Button type="submit" icon={Truck} className="sm:mt-7" disabled={bring.processing}>Move them</Button></form>}
        </li>
    );
}

export default function Branch({ branch: b, may, numbers: n, goods, products, others, weeks, moves, ...frame }: Props) {
    const [open, setOpen] = useState<'' | 'add' | 'change'>('');
    const [sure, setSure] = useState(false);
    const all = n.took + n.missed;
    return (
        <VendorShell at="branches" title={b.name} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 empty:hidden">{!frame.me.branch && <Button quiet icon={ArrowLeft} onClick={() => router.visit('/vendor/branches')}>All branches</Button>}{frame.new.includes('branch-aims') && <Button quiet icon={Target} onClick={() => router.visit(`/vendor/branches/${b.id}/aims`)}>Target and earnings</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{!b.open ? 'This branch is closed' : n.waiting > 0 ? `${n.waiting} ${n.waiting === 1 ? 'order needs' : 'orders need'} your yes` : n.send > 0 ? `${n.send} to send` : goods.length === 0 ? 'What lies here?' : 'Everything is done'}</h2><p className="mt-1 text-lg break-words">{!b.open ? 'It gets no orders.' : n.waiting > 0 ? 'Answer soon, or it goes to another branch.' : goods.length === 0 ? 'Write down the first goods. Then orders find this branch.' : `Delivers to ${[b.town, ...b.places].join(', ')}.`}</p></div>
                {b.open && n.waiting + n.send > 0 ? <Button icon={ClipboardList} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/vendor/orders')}>Open the orders</Button> : open !== 'add' && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setOpen('add')}>Goods came in</Button>}
            </section>
            {open === 'add' && <Add branch={b.id} products={products} onBack={() => setOpen('')} />}
            {open === 'change' && <Card title="Change the branch" className="mt-4 max-w-4xl"><BranchForm branch={b} onBack={() => setOpen('')} /></Card>}
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Need your yes', note: `${n.send} to send` }, { area: 'centres', icon: Boxes, value: plain(n.pieces), label: 'Pieces here', note: `${goods.length} products` },
                { area: 'money', icon: Timer, value: all === 0 ? 'None' : `${Math.round((100 * n.took) / all)}%`, label: 'Answered in time', note: 'Last 90 days' }, { area: 'support', icon: CalendarClock, value: String(n.soon), label: 'Batches to look at', note: 'Ended, end soon, called back' },
            ]} />
            <Card title="On the shelf" note="What ends first goes out first" className="mt-4" action={open !== 'add' && n.waiting + n.send > 0 ? <Button quiet icon={Plus} className="!min-h-11" aria-label="Add goods" onClick={() => { setOpen('add'); window.scrollTo(0, 0); }}>Add</Button> : undefined}>
                {goods.length === 0 ? <p>Nothing is written down yet.</p> : <ul className="grid gap-6">{goods.map((g) => <li key={g.id}><div className="mb-2 flex flex-wrap items-baseline justify-between gap-x-4"><h3 className="text-lg break-words">{g.name}</h3><span className="text-mute">{g.count} ({g.unit}). {lastsWords(g.lasts)}</span></div><ul className="grid gap-2.5">{g.batches.map((s) => <Shelf key={`${s.id}-${s.count}`} b={s} name={g.name} branch={b.id} others={others} />)}</ul></li>)}</ul>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {weeks.values.every((v) => v === 0) ? <Card title="Went out per week"><p>Nothing has gone out yet. The chart starts with the first order.</p></Card> : <ChartCard title="Went out per week" note="Pieces for orders, last 8 weeks" first="Week of" labels={weeks.labels} series={[{ name: 'Pieces', values: weeks.values }]}><ColumnChart label="Pieces per week" labels={weeks.labels} series={[{ name: 'Pieces', values: weeks.values }]} /></ChartCard>}
                <Card title="The book of the shelf" note="Nobody can change a line">{moves.length === 0 ? <p>It starts with the first goods.</p> : <ul className="grid gap-2.5">{moves.map((m) => <li key={m.id} className="flex gap-3 border-b border-line pb-2.5 last:border-0"><b className={`num w-14 shrink-0 text-right ${m.amount < 0 ? 'text-mute' : 'text-good'}`}>{m.amount > 0 ? '+' : ''}{m.amount}</b><span className="min-w-0 break-words">{m.product}{m.batch && `, batch ${m.batch}`}, {moved(m)}{['in', 'count'].includes(m.kind) && m.note && ` (${m.note})`}<span className="block text-mute">{m.actor}, {m.at}</span></span></li>)}</ul>}</Card>
            </div>
            {may.change && <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet icon={Pencil} onClick={() => { setOpen('change'); window.scrollTo(0, 0); }}>Change the branch</Button>{sure ? <><Button icon={Power} onClick={() => router.post(`/vendor/branches/${b.id}/turn`, { open: !b.open }, { onFinish: () => setSure(false) })}>{b.open ? 'Yes, close it' : 'Yes, open it'}</Button><Button quiet onClick={() => setSure(false)}>Back</Button></> : <Button quiet icon={Power} onClick={() => setSure(true)}>{b.open ? 'Close the branch' : 'Open the branch'}</Button>}</div>}
        </VendorShell>
    );
}
