import type { Area } from '@bwm/design';
import { reasonTitle, type ReturnReason } from '@bwm/domain/order';
import { aimShare, firstOrdersHead, vendorTroubles, type FirstOrdersPage, type TrialStep, type VendorStart } from '@bwm/domain/vendor-plan';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleAlert, PackageCheck, Search, Store, Undo2, Warehouse, X } from 'lucide-react';
import { useState } from 'react';
import { Aims } from '@/kit/aims';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const looks: Record<string, [Area, typeof Store]> = { vendors: ['store', Store], branches: ['support', Warehouse], orders: ['money', PackageCheck], returns: ['day', Undo2] };

function Try({ vendor, s, onDone }: { vendor: string; s: TrialStep; onDone: () => void }) {
    const form = useForm<{ step: string; ok: boolean | null; words: string; key: string }>({ step: s.key, ok: null, words: '', key: crypto.randomUUID() });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/first-orders/${vendor}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Did it work?" options={[['yes', 'It works'], ['no', 'Not yet']]} value={form.data.ok === null ? '' : form.data.ok ? 'yes' : 'no'} onPick={(k) => { form.setData('ok', k === 'yes'); form.clearErrors('ok'); }} error={form.errors.ok} />
            <Field label="What did you see?" htmlFor="t-words" error={form.errors.words}><input id="t-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Trial({ v, may }: { v: VendorStart; may: boolean }) {
    const [at, setAt] = useState<string | null>(null);
    return (
        <ol className="mt-3 grid gap-2.5">{v.trial.map((s, i) => (
            <li key={s.key} className="rounded-2xl border-[1.5px] border-line bg-white p-3">
                <div className="flex flex-wrap items-center gap-3">
                    <span className={`grid size-9 shrink-0 place-items-center rounded-xl border-2 ${s.done?.ok ? 'border-[#0b6b45] bg-[#e2f5ec] text-[#0b6b45]' : s.done ? 'border-bad bg-[#fde7ea] text-bad' : 'border-line'}`}>{s.done ? s.done.ok ? <Check size={20} aria-hidden /> : <X size={20} aria-hidden /> : i + 1}</span>
                    <div className="min-w-40 flex-1"><b>{s.title}<span className="sr-only">{s.done ? s.done.ok ? ', works' : ', does not work yet' : ', not tried'}</span></b><span className="block text-mute">{s.what}</span>{s.done && <span className="block break-words">{s.done.words} <span className="text-mute">{s.done.by}, {day(s.done.day)}</span></span>}</div>
                    {may && at !== s.key && <Button quiet className={`${small} max-sm:w-full`} aria-label={`${s.done ? 'Try again' : 'Write down'}: ${s.title}, ${v.name}`} onClick={() => setAt(s.key)}>{s.done ? 'Try again' : 'Write down'}</Button>}
                </div>
                {at === s.key && <Try vendor={v.id} s={s} onDone={() => setAt(null)} />}
            </li>))}</ol>
    );
}

function Row({ v, may }: { v: VendorStart; may: boolean }) {
    const [open, setOpen] = useState(false);
    const bad = v.troubles.length > 0;
    const works = v.trial.filter((s) => s.done?.ok).length;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${bad ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{v.name}</b>{bad ? <Pill area="day" icon={CircleAlert}>Needs a call</Pill> : <Pill area="money" icon={Check}>Goes well</Pill>}</div>
            <p className="text-mute">{v.town}, open since {day(v.opened)}. {v.products} {v.products === 1 ? 'product' : 'products'}, {v.branches} {v.branches === 1 ? 'branch' : 'branches'}, {v.orders} {v.orders === 1 ? 'order' : 'orders'}</p>
            <dl className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-3">{v.aims.map((a) => <div key={a.key} className="flex justify-between gap-2 sm:block"><dt className="text-mute">{a.title}</dt><dd className="font-head text-lg font-bold">{aimShare(a) === null ? 'None yet' : `${aimShare(a)}%`}{a.of > 0 && <span className="font-sans text-base font-normal text-mute"> of {a.of}</span>}</dd></div>)}</dl>
            {bad && <ul className="mt-2 grid gap-1.5">{v.troubles.map((t) => <li key={t}><b>{vendorTroubles[t].title}.</b> {vendorTroubles[t].todo}</li>)}</ul>}
            <Button quiet className={`${small} mt-2.5`} aria-expanded={open} aria-label={`Trial order of ${v.name}`} onClick={() => setOpen(!open)}>{open ? 'Hide the trial order' : `Trial order: ${works} of ${v.trial.length}`}</Button>
            {open && <Trial v={v} may={may} />}
        </li>
    );
}

export default function FirstOrders({ page: p, ...frame }: HqFrame & { page: FirstOrdersPage }) {
    const [only, setOnly] = useState<'bad' | 'all'>(p.vendors.some((v) => v.troubles.length) ? 'bad' : 'all');
    const [all, setAll] = useState(false);
    const [typed, setTyped] = useState(p.find);
    const rows = p.vendors.filter((v) => only === 'all' || v.troubles.length > 0);
    const shown = all ? rows : rows.slice(0, 8);
    const head = firstOrdersHead(p);
    const series = [{ name: 'Ordered', values: p.weeks.ordered }, { name: 'Arrived', values: p.weeks.arrived }];
    return (
        <HqShell at="first" title="First orders" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note} Numbers only: who buys what stays between centre and vendor.</p></section>
            <Tiles tiles={p.goals.map((g) => ({ area: looks[g.key]![0], icon: looks[g.key]![1], value: `${g.now} of ${g.of}`, label: g.title, note: g.now >= g.of ? 'Reached' : `${g.of - g.now} to go` }))} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Vendors" note="Who needs a call stands first. The newest 50 orders of each count">
                    {(p.more > 0 || p.find !== '') && <form className="mb-3 flex items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); router.get('/hq/first-orders', typed ? { find: typed } : {}, { preserveScroll: true }); }}><div className="flex-1"><label htmlFor="find">Name of the vendor</label><input id="find" type="search" value={typed} onChange={(e) => setTyped(e.target.value)} /></div><Button type="submit" quiet icon={Search}>Find</Button></form>}
                    <div role="group" aria-label="Which vendors" className="mb-3 flex flex-wrap gap-2">{([['bad', 'Need a call'], ['all', 'All of them']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k-tint' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{shown.map((v) => <Row key={v.id} v={v} may={p.mayTry} />)}</ul> : <p>{only === 'bad' ? 'Nobody needs a call now.' : p.find ? 'Nobody found.' : 'No shop is open yet.'}</p>}
                    {shown.length < rows.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show {rows.length - shown.length} more</Button>}
                    {all && p.more > 0 && <p className="mt-3 text-mute">And {p.more} older ones. Type a name to find one.</p>}
                </Card>
                <div className="grid gap-4">
                    <Card title={`The first ${p.first} orders`} note="Of all vendors together. The dark line is the aim"><Aims aims={p.aims} /></Card>
                    <ChartCard title="Per week" note="Last 8 weeks" first="Week of" labels={p.weeks.labels} series={series}><LineChart label="Ordered and arrived per week" labels={p.weeks.labels} series={series} /></ChartCard>
                    <Card title="Why goods go back">{p.why.length ? <BarList rows={p.why.map((w) => ({ name: reasonTitle(w.name as ReturnReason), value: w.value }))} /> : <p>Nothing has gone back yet.</p>}</Card>
                </div>
            </div>
        </HqShell>
    );
}
