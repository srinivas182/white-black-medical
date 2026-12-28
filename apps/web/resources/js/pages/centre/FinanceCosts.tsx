import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { costKinds, costStates, type Cost, type CostKind, type CostPage, type CostState } from '@bwm/domain/finance';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Camera, Check, Hourglass, Plus, Repeat2, Store, Undo2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { BarList } from '@/kit/charts';
import { Closed, FinanceShell, MonthPick } from '@/kit/finance';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { shrink } from '@/kit/photo';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Props extends CentreFrame { page: CostPage; today: string }
const looks: Record<CostState, Area> = { asked: 'day', open: 'centres', late: 'store', paid: 'money', refused: 'control', cancelled: 'control' };
const post = (path: string, data: Record<string, string | boolean> = {}) => router.post(`/centre/finance${path}`, data, { preserveScroll: true });

function NewCost({ today, vat, onDone }: { today: string; vat: boolean; onDone: () => void }) {
    const form = useForm<{ key: string; kind: CostKind | ''; name: string; from: string; words: string; amount: string; vat: string; day: string; due: string; back: boolean; repeats: boolean; photo: File | null }>({ key: newKey(), kind: '', name: '', from: '', words: '', amount: '', vat: '', day: today, due: today, back: false, repeats: false, photo: null });
    const { data: d, errors: e } = form;
    const [look, setLook] = useState<string | null>(null);
    const [bad, setBad] = useState(false);
    const file = useRef<HTMLInputElement>(null);
    const text = (k: 'name' | 'from' | 'words' | 'amount' | 'vat', label: string, more: { unit?: string; money?: boolean; hint?: string } = {}) => <Field label={label} unit={more.unit} htmlFor={k} error={e[k]}><input id={k} autoComplete="off" inputMode={more.money ? 'decimal' : undefined} maxLength={k === 'words' ? 200 : 80} placeholder={more.hint} value={d[k]} onChange={(x) => { form.setData(k, x.target.value); form.clearErrors(k); }} /></Field>;
    const pick = async (file: File | undefined) => {
        if (!file) return;
        const done = await shrink(file);
        setBad(!done);
        setLook(done?.look ?? null);
        form.setData('photo', done?.file ?? null);
    };
    return (
        <Card title="Write down a cost" note="A bill that the centre has to pay, or has paid" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/finance/costs', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <fieldset><legend className="mb-1.5 font-semibold">What is it for?</legend><div className="flex flex-wrap gap-2">{(Object.entries(costKinds) as [CostKind, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={d.kind === k} className={chip(d.kind === k)} onClick={() => { form.setData((x) => ({ ...x, kind: k, name: x.name || t })); form.clearErrors('kind', 'name'); }}>{t}</button>)}</div>{wrong(e.kind)}</fieldset>
                {d.kind === 'wages' && <p className="rounded-2xl bg-k-tint p-3.5"><b>One sum for everybody.</b> Do not write names or the pay of one person here.</p>}
                <div className="grid gap-4 sm:grid-cols-2">
                    {text('name', 'What is it?')}
                    {text('from', 'From whom?', { unit: 'not needed' })}
                    {text('amount', 'Amount', { unit: `${land().moneyName}, with VAT`, money: true })}
                    {vat && text('vat', 'VAT on the bill', { unit: `${land().moneyName}, empty when none`, money: true })}
                    <Field label="Day on the bill" htmlFor="day" error={e.day}><input id="day" type="date" max={today} value={d.day} onChange={(x) => form.setData((y) => ({ ...y, day: x.target.value, due: y.due < x.target.value ? x.target.value : y.due }))} /></Field>
                    <Field label="Pay until" htmlFor="due" error={e.due}><input id="due" type="date" min={d.day} value={d.due} onChange={(x) => form.setData('due', x.target.value)} /></Field>
                    {text('words', 'A few words', { unit: 'not needed' })}
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <Button quiet icon={Camera} onClick={() => file.current?.click()}>{look ? 'Another photo' : 'Photo of the bill'}</Button><input ref={file} type="file" accept="image/*" className="hidden" aria-label="Choose the photo of the bill" onChange={(x) => void pick(x.target.files?.[0])} />
                    {look && <img src={look} alt="The photo of the bill" className="h-20 rounded-xl border border-line" />}
                    {wrong(bad ? 'We cannot open this picture. Take a new photo.' : e.photo)}
                </div>
                {!d.back && <label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={d.repeats} onChange={(x) => form.setData('repeats', x.target.checked)} /><span>It comes back every month with the same amount</span></label>}
                <label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={d.back} onChange={(x) => form.setData((y) => ({ ...y, back: x.target.checked, repeats: false }))} /><span>This is money back, such as a credit note of a supplier</span></label>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="max-sm:flex-1" disabled={form.processing}>Save the cost</Button></div>
            </form>
        </Card>
    );
}

export default function FinanceCosts({ page: p, today, ...frame }: Props) {
    const [adding, setAdding] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('new'));
    const [only, setOnly] = useState<'all' | 'asked' | 'topay' | 'paid'>('all');
    const [open, setOpen] = useState<string | null>(null);
    const [say, setSay] = useState<'no' | 'out' | null>(null);
    const rows = p.costs.filter((c) => only === 'all' || (only === 'asked' ? c.state === 'asked' : only === 'paid' ? c.state === 'paid' : c.state === 'open' || c.state === 'late'));
    const one = p.costs.find((c) => c.id === open);
    const title = p.months.find((m) => m.month === p.month)?.title ?? p.month.slice(0, 7);
    const show = (c: Cost | null) => { setOpen(c?.id ?? null); setSay(null); };
    return (
        <FinanceShell at="costs" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="text-lg">Costs, {title}</p><h2 className="num text-5xl">{money(p.total)}</h2><p className="mt-1">Only what has a yes. It counts in the month of the bill.</p></div>
                <div className="grid gap-2.5 max-sm:w-full"><Button icon={Plus} className="min-h-14" onClick={() => setAdding(true)}>Write down a cost</Button><MonthPick month={p.month} months={p.months} path="/centre/finance/costs" /></div>
            </section>
            {adding && <NewCost today={today} vat={p.vat} onDone={() => setAdding(false)} />}
            <Tiles tiles={[
                { area: 'store', icon: Banknote, value: money(p.toPay), label: 'To pay', note: 'Of all months' },
                { area: 'day', icon: Hourglass, value: String(p.late), label: 'Late', note: 'The last day is over' },
                { area: 'support', icon: Check, value: String(p.asks), label: 'Wait for a yes', note: p.mayApprove ? 'You can answer' : 'The owner answers' },
                { area: 'money', icon: Repeat2, value: String(p.repeats.length), label: 'Come back every month', note: money(p.repeats.reduce((a, r) => a + r.cents, 0)) },
            ]} />
            {one && (
                <Card title={one.name} note={[costKinds[one.kind], one.from].filter(Boolean).join(', ')} className="mt-4" action={<Button quiet icon={X} className="!px-3" aria-label="Close this cost" onClick={() => show(null)} />}>
                    <div className="grid gap-4 sm:grid-cols-[1fr_auto]">
                        <div>
                            <p className="num text-4xl">{money(one.cents)}</p>
                            {one.part !== 0 && <p className="font-semibold">{money(one.part)} is paid, {money(one.cents - one.part)} is open</p>}
                            <p className="mt-2 flex flex-wrap items-center gap-2"><Pill area={looks[one.state]}>{costStates[one.state]}</Pill>{one.locked && <Closed />}</p>
                            <p className="mt-2">Bill of {day(one.day)}, pay until {day(one.due)}.{one.paid && ` Paid on ${day(one.paid)}.`}{one.vat !== 0 && ` VAT in it: ${money(one.vat)}.`}</p>
                            <p className="text-mute">Written by {one.by}.{one.yes ? ` Yes of ${one.yes}.` : ''}{one.store ? ` Order ${one.store} from the store.` : ''}{one.repeats ? ' Comes back every month.' : ''}</p>
                            {one.words && <p className="mt-1 break-words">{one.words}</p>}
                        </div>
                        {one.photo && <a href={`/centre/finance/costs/${one.id}/photo`} target="_blank" rel="noreferrer"><img src={`/centre/finance/costs/${one.id}/photo`} alt={`Bill for ${one.name}, open it large`} className="max-h-52 rounded-2xl border border-line" /></a>}
                    </div>
                    {say === null && <div className="mt-4 flex flex-wrap gap-2.5">
                        {one.mine && <><Button icon={Check} onClick={() => post(`/costs/${one.id}/answer`, { yes: true })}>Yes, this is right</Button><Button quiet onClick={() => setSay('no')}>No</Button></>}
                        {(one.state === 'open' || one.state === 'late') && <Button icon={Banknote} onClick={() => post(`/costs/${one.id}/paid`, { paid: true })}>We paid it</Button>}
                        {one.state === 'paid' && <Button quiet onClick={() => post(`/costs/${one.id}/paid`, { paid: false })}>Not paid yet</Button>}
                        {!one.locked && !['refused', 'cancelled'].includes(one.state) && <Button quiet onClick={() => setSay('out')}>Take it out</Button>}
                    </div>}
                    {say === 'no' && <WordsForm path={`/centre/finance/costs/${one.id}/answer`} label="Why not?" button="Say no" more={{ yes: false }} onDone={() => setSay(null)} />}
                    {say === 'out' && <WordsForm path={`/centre/finance/costs/${one.id}/out`} label="Why does it go out?" button="Take it out now" onDone={() => setSay(null)} />}
                </Card>
            )}
            <div className="mt-4 grid items-start gap-4 2xl:grid-cols-[1.7fr_1fr]">
                <Card title="Costs" note={`${title}, and everything that is still open`}>
                    <div role="group" aria-label="Which costs" className="mb-3 flex flex-wrap gap-2">{([['all', 'All'], ['asked', 'Need a yes'], ['topay', 'To pay'], ['paid', 'Paid']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{t}</button>)}</div>
                    <List rows={rows} id={(c) => c.id} caption="Costs" empty={p.costs.length ? 'Nothing here. Good.' : 'No costs yet. Write down the first one, such as the rent.'} columns={[
                        { title: 'What', cell: (c) => <span className={c.state === 'cancelled' || c.state === 'refused' ? 'line-through' : ''}><b className="font-head text-lg break-words">{c.name}</b><span className="block break-words text-mute">{[c.from, day(c.day)].filter(Boolean).join(', ')}</span></span> },
                        { title: 'State', cell: (c) => <Pill area={looks[c.state]}>{costStates[c.state]}</Pill> },
                        { title: 'Amount', right: true, cell: (c) => <><b className="whitespace-nowrap">{money(c.cents)}</b>{c.part !== 0 && <span className="block text-mute">{money(c.cents - c.part)} open</span>}</> },
                        { title: '', right: true, cell: (c) => <Button quiet className={small} aria-label={`Open ${c.name}, ${money(c.cents)}`} onClick={() => { show(c); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>Open</Button> },
                    ]} />
                </Card>
                <div className="grid items-start gap-4 lg:max-2xl:grid-cols-2">
                    <Card title="What it was for" note={title}>{p.kinds.length ? <BarList rows={p.kinds} format={money} /> : <p>No costs with a yes in this month.</p>}</Card>
                    {p.back.length > 0 && <Card title="Money back from vendors" note="Goods went back. One tap makes the costs lower"><ul className="grid gap-2.5">{p.back.map((o) => <li key={o.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-line p-3"><Undo2 size={22} aria-hidden /><span className="min-w-0 flex-1"><b className="block break-words">{o.vendor}</b><span className="text-mute">Order {o.number}, {money(o.cents)}</span></span><Button quiet className={small} aria-label={`Put the money back of order ${o.number} in the costs`} onClick={() => post(`/returns/${o.id}`)}>Put in</Button></li>)}</ul></Card>}
                    {p.store.length > 0 && <Card title="From the store" note="These goods came. One tap puts them in the costs"><ul className="grid gap-2.5">{p.store.map((o) => <li key={o.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-line p-3"><Store size={22} aria-hidden /><span className="min-w-0 flex-1"><b className="block break-words">{o.vendor}</b><span className="text-mute">Order {o.number}, {money(o.cents)}</span></span><Button quiet className={small} aria-label={`Put order ${o.number} in the costs`} onClick={() => post(`/store/${o.id}`)}>Put in</Button></li>)}</ul></Card>}
                    {p.repeats.length > 0 && <Card title="Every month" note="Written down by itself on its day"><ul className="grid gap-2.5">{p.repeats.map((r) => <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl border border-line p-3"><Repeat2 size={22} aria-hidden /><span className="min-w-0 flex-1"><b className="block break-words">{r.name}</b><span className="text-mute">{money(r.cents)}, on day {r.dayOfMonth}</span></span><Button quiet className={small} aria-label={`Stop ${r.name}`} onClick={() => post(`/repeats/${r.id}/stop`)}>Stop</Button></li>)}</ul></Card>}
                </div>
            </div>
        </FinanceShell>
    );
}
