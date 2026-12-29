import { findItems, scheduleWords, toOrder, type ShelfBoard, type ShelfItem } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { Archive, BookLock, CalendarClock, ClipboardCheck, HandHelping, PackageMinus, PackagePlus, ShieldBan, ShoppingCart, Signature, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { EndPill, RowWords, SecondName, when } from '@/kit/shelf';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

/** Stops a batch. From then on nobody can give it, and everybody who got it is on one list. */
function PullForm({ items, onBack }: { items: ShelfItem[]; onBack: () => void }) {
    const form = useForm({ item: '', batch: '', all: false as boolean, why: '' });
    const set = (k: 'item' | 'batch' | 'why', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <Card area="store" title="Pull back a batch" note="Nobody can give it from this moment on. This cannot be undone." className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post('/centre/shelf/pulls', { preserveScroll: true }); }}>
                <Field label="What is it?" htmlFor="pull-item" error={form.errors.item}><select id="pull-item" value={form.data.item} onChange={(e) => set('item', e.target.value)}><option value="">Choose</option>{items.map((i) => <option key={i.id} value={i.id}>{i.title}</option>)}</select></Field>
                <Field label="Batch number" htmlFor="pull-batch" error={form.errors.batch}><input id="pull-batch" autoComplete="off" maxLength={40} disabled={form.data.all} value={form.data.batch} onChange={(e) => set('batch', e.target.value)} /></Field>
                <div className="grid gap-2.5 sm:col-span-2 sm:grid-cols-2"><Choice on={!form.data.all} title="Only this batch" onPick={() => form.setData('all', false)} /><Choice on={form.data.all} title="All batches of it" onPick={() => { form.setData('all', true); form.clearErrors('batch'); }} /></div>
                <div className="sm:col-span-2"><Field label="Why?" htmlFor="pull-why" error={form.errors.why}><input id="pull-why" autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => set('why', e.target.value)} placeholder="For example: letter of the maker, glass in the bottle" /></Field></div>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={ShieldBan} disabled={form.processing}>Pull it back now</Button><Button quiet onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

export default function Shelf({ board: b, ...frame }: CentreFrame & { board: ShelfBoard }) {
    const [find, setFind] = useState('');
    const [only, setOnly] = useState<'all' | 'low' | 'book'>('all');
    const [pulling, setPulling] = useState(false);
    const n = b.numbers;
    const low = b.items.filter((i) => i.low && !i.off);
    const rows = findItems(b.items.filter((i) => !i.off && (only === 'all' || (only === 'low' ? i.low : i.book))), find);
    const jobs = b.names.length + b.gives.length + b.arrived.length + b.pulls.filter((p) => p.reached < p.people).length;
    return (
        <CentreShell at="shelf" title="Shelf" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{b.items.length === 0 ? 'Your shelf is empty' : jobs > 0 ? `${jobs} ${jobs === 1 ? 'thing waits' : 'things wait'} for you` : low.length > 0 ? `${low.length} ${low.length === 1 ? 'thing runs' : 'things run'} out` : 'Everything is in order'}</h2><p className="mt-1 text-lg">{b.items.length === 0 ? 'Put the first box on it. Begin with what you use each day.' : 'What ends first goes out first. What has ended never does.'}</p></div>
                {b.can.keep && <Button icon={PackagePlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/shelf/in')}>Goods in</Button>}
            </section>
            <nav aria-label="Shelf" className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full">
                {b.can.give && <Button quiet icon={HandHelping} onClick={() => router.visit('/centre/shelf/give')}>Give out medicine</Button>}
                {b.can.keep && <Button quiet icon={ClipboardCheck} onClick={() => router.visit('/centre/shelf/count')}>Count</Button>}
                {b.can.give && <Button quiet icon={BookLock} onClick={() => router.visit('/centre/shelf/book')}>Controlled medicines</Button>}
                {frame.can.cupboards && frame.new.includes('ward-stock') && <Button quiet icon={Archive} onClick={() => router.visit('/centre/beds/cupboards')}>Cupboards of the wards</Button>}
                {b.can.keep && b.items.length > 0 && !pulling && <Button quiet icon={ShieldBan} onClick={() => setPulling(true)}>Pull back a batch</Button>}
            </nav>
            {pulling && <PullForm items={b.items} onBack={() => setPulling(false)} />}
            <Tiles tiles={[
                { area: 'support', icon: HandHelping, value: String(n.ready), label: 'Ready to hand out', note: n.waits === null ? undefined : `${n.waits} open prescriptions` }, { area: 'day', icon: PackageMinus, value: String(n.low), label: 'Too little' },
                { area: 'store', icon: CalendarClock, value: String(n.soon), label: 'End in 60 days' }, { area: 'control', icon: Signature, value: String(b.names.length), label: 'Wait for a second name' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {b.pulls.length > 0 && <Card area="store" title="Pulled back" note="These batches stay closed."><ul className="grid gap-2.5">{b.pulls.map((p) => <li key={p.id}><button type="button" onClick={() => router.visit(`/centre/shelf/pulls/${p.id}`)} className="flex w-full flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:border-k-light"><span className="min-w-40 flex-1"><b className="block break-words">{p.item}</b><span className="text-mute break-words">{p.batch ? `Batch ${p.batch}` : 'All batches'}, {when(p.at)}{p.vendor && ', by the vendor'}</span></span><Pill area={p.reached < p.people ? 'store' : 'money'}>{p.people === 0 ? 'Nobody got it' : `${p.reached} of ${p.people} reached`}</Pill></button></li>)}</ul></Card>}
                {b.aside.length > 0 && <Card area="store" title="Put aside" note="Pulled back, and still in the building."><ul className="grid gap-2.5">{b.aside.map((r) => <li key={r.id}><button type="button" onClick={() => router.visit(`/centre/shelf/items/${r.itemId}`)} className="flex min-h-14 w-full items-center rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><RowWords r={r} /></button></li>)}</ul></Card>}
                {b.gives.length > 0 && <Card area="support" title="Ready to hand out"><ul className="grid gap-2.5">{b.gives.map((g) => <li key={g.id}><button type="button" onClick={() => router.visit(`/centre/shelf/give/${g.scriptId}`)} className="min-h-14 w-full rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><b className="block break-words">{g.patient}</b><span className="text-mute break-words">{g.amount} {g.unit} of {g.item}, by {g.by}</span></button></li>)}</ul></Card>}
                {b.names.length > 0 && <Card area="control" title="Second name" note="Controlled medicines need two people for each line."><ul className="grid gap-2.5">{b.names.map((m) => <SecondName key={m.id} m={m} />)}</ul></Card>}
                {b.arrived.length > 0 && <Card area="money" title="Arrived from the store" note="It is not on the shelf yet."><ul className="grid gap-2.5">{b.arrived.map((a) => <li key={a.id}><button type="button" onClick={() => router.visit(`/centre/shelf/in?line=${a.id}`)} className="min-h-14 w-full rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light"><b className="block break-words">{a.name}</b><span className="text-mute break-words">{a.amount} from {a.vendor}, order {a.order}</span></button></li>)}</ul></Card>}
                {low.length > 0 && <Card area="day" title="Too little"><ul className="grid gap-2.5">{low.slice(0, 8).map((i) => <li key={i.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1"><b className="block break-words">{i.title}</b><span className="text-mute">{i.left} of at least {i.least} {i.unit}. Order {toOrder(i)}</span></span>{frame.can.store && <Button quiet icon={ShoppingCart} className="max-sm:w-full" aria-label={`Find ${i.title} in the store`} onClick={() => router.visit(i.store ? `/centre/store/${i.store}` : `/centre/store?find=${encodeURIComponent(i.name)}`)}>Store</Button>}</li>)}</ul></Card>}
                {b.ends.length > 0 && <Card area="store" title="Ends soon, or has ended"><ul className="grid gap-2.5">{b.ends.slice(0, 8).map((r) => <li key={r.id}><button type="button" onClick={() => router.visit(`/centre/shelf/items/${r.itemId}`)} className="flex w-full flex-wrap items-center justify-between gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:border-k-light"><RowWords r={r} /><EndPill days={r.days} pulled={r.pulled} /></button></li>)}</ul></Card>}
            </div>
            {b.items.length > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="When it ends" note="Batches per month" first="Month" labels={b.months.labels} series={[{ name: 'Batches', values: b.months.values }]}><ColumnChart label="Batches that end, per month" labels={b.months.labels} series={[{ name: 'Batches', values: b.months.values }]} /></ChartCard>
                <ChartCard title="Where it went" note="Last 30 days, how often" first="What" labels={b.out.map((o) => o.name)} series={[{ name: 'Times', values: b.out.map((o) => o.value) }]}><BarList rows={b.out} /></ChartCard>
            </div>}
            {b.items.length > 0 && <Card title="All that you keep" className="mt-4">
                <div className="mb-4 grid gap-2.5 sm:grid-cols-[1fr_auto]"><input aria-label="Search the shelf" type="search" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Name or strength" /><select aria-label="Show" value={only} onChange={(e) => setOnly(e.target.value as typeof only)}><option value="all">All</option><option value="low">Too little</option><option value="book">Controlled</option></select></div>
                <List rows={rows} id={(i) => i.id} caption="All that you keep" empty="Nothing fits. Use fewer letters." columns={[
                    { title: 'Name', cell: (i) => <button type="button" onClick={() => router.visit(`/centre/shelf/items/${i.id}`)} className="min-h-11 text-left font-head font-bold break-words underline underline-offset-4">{i.title}</button> },
                    { title: 'Here', cell: (i) => `${i.left} ${i.unit}` }, { title: 'Ends first', cell: (i) => (i.ends ? day(i.ends) : 'No date') }, { title: 'Kind', cell: (i) => scheduleWords(i.schedule) },
                    { title: 'State', right: true, cell: (i) => <Pill area={i.low ? 'day' : 'money'}>{i.low ? 'Too little' : 'Enough'}</Pill> },
                ]} />
                {b.items.some((i) => i.off) && <details className="mt-3"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Not used any more</summary><ul>{b.items.filter((i) => i.off).map((i) => <li key={i.id}><Button quiet icon={Undo2} onClick={() => router.visit(`/centre/shelf/items/${i.id}`)}>{i.title}</Button></li>)}</ul></details>}
            </Card>}
        </CentreShell>
    );
}
