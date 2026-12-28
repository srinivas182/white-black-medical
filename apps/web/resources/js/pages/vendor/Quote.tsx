import { cents, needsHead, quoteWords, under, type VendorQuote } from '@bwm/domain/quotes';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardList, Plus, Send, Trash2, UserRound, X } from 'lucide-react';
import { useState } from 'react';
import { Pairs, Warn } from '@/kit/machines';
import { day, money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import { todayHere } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

function Write({ q, until, onNo }: { q: VendorQuote; until: string; onNo: () => void }) {
    const store = (id: string) => q.store.find((p) => p.id === id);
    const start = q.lines.filter((l) => store(l.product)).map((l) => ({ product: l.product, amount: String(l.amount), price: (Math.min(l.price, store(l.product)!.price) / 100).toString() }));
    const form = useForm({ lines: start, days: String(q.days ?? Math.max(0, ...start.map((l) => store(l.product)!.days))), until: q.until && q.until > todayHere() ? q.until : until, words: q.words ?? '' });
    const errors = form.errors as Record<string, string | undefined>;
    const lines = form.data.lines.map((l) => ({ ...l, p: store(l.product), cents: cents(l.price), n: Number(l.amount) || 0 }));
    const total = lines.reduce((sum, l) => sum + l.n * (l.cents ?? 0), 0);
    const ask = !q.head && needsHead(lines.filter((l) => l.p && l.cents !== null).map((l) => ({ store: l.p!.price, price: l.cents! })), q.discount);
    const change = (i: number, key: 'product' | 'amount' | 'price', value: string) => { form.setData('lines', form.data.lines.map((l, n) => (n !== i ? l : key === 'product' ? { ...l, product: value, price: store(value) ? String(store(value)!.price / 100) : '' } : { ...l, [key]: value }))); form.clearErrors(); };
    return (
        <Card area="store" title="Your price" note="All prices with VAT, like in the store. Never higher than there" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/quotes/${q.id}/answer`); }}>
                <ul className="grid gap-3">{lines.map((l, i) => (
                    <li key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5 lg:grid-cols-[2fr_7rem_10rem_auto] lg:items-end">
                        <Field label="Product" htmlFor={`product-${i}`} error={errors[`lines.${i}.product`]}><select id={`product-${i}`} value={l.product} onChange={(e) => change(i, 'product', e.target.value)}><option value="">Choose</option>{q.store.map((p) => <option key={p.id} value={p.id}>{p.name}, {money(p.price)}</option>)}</select></Field>
                        <Field label="How many" htmlFor={`amount-${i}`} error={errors[`lines.${i}.amount`]}><input id={`amount-${i}`} inputMode="numeric" value={l.amount} onChange={(e) => change(i, 'amount', e.target.value.replace(/\D/g, '').slice(0, 3))} /></Field>
                        <Field label="Price of one" unit="R" htmlFor={`price-${i}`} error={errors[`lines.${i}.price`]}><input id={`price-${i}`} inputMode="decimal" value={l.price} onChange={(e) => change(i, 'price', e.target.value)} /></Field>
                        <Button quiet icon={Trash2} aria-label={`Take ${l.p?.name ?? 'this line'} out`} onClick={() => form.setData('lines', form.data.lines.filter((_, n) => n !== i))}>Take out</Button>
                        {l.p && l.cents !== null && <p className="text-mute lg:col-span-4">{l.cents > l.p.price ? <b className="text-bad">It costs {money(l.p.price)} in the store</b> : `${under(l.p.price, l.cents)}% under the store. ${money(l.n * l.cents)} together`}</p>}
                    </li>
                ))}</ul>
                {errors.lines && <p role="alert" className="font-semibold text-bad">{errors.lines}</p>}
                <Button quiet icon={Plus} className="justify-self-start max-sm:w-full" onClick={() => form.setData('lines', [...form.data.lines, { product: '', amount: '1', price: '' }])}>Add a product</Button>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="There in" unit="days after the yes" htmlFor="days" error={errors.days}><input id="days" inputMode="numeric" value={form.data.days} onChange={(e) => form.setData('days', e.target.value.replace(/\D/g, '').slice(0, 3))} /></Field>
                    <Field label="Good until" htmlFor="until" error={errors.until}><input id="until" type="date" value={form.data.until} onChange={(e) => form.setData('until', e.target.value)} /></Field>
                </div>
                <Field label="What else is in it?" unit="the centre reads it" htmlFor="words" error={errors.words}><textarea id="words" rows={2} maxLength={500} placeholder="For example: with the way there, and one hour of training" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <p className="hero num rounded-2xl p-4 text-3xl font-bold">{money(total)}</p>
                {ask && <Warn>One product is more than {q.discount}% under the store. <b>Head office has to say yes first.</b></Warn>}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>{ask ? 'Send it to head office' : q.version > 0 ? 'Send the new price' : 'Send the price'}</Button><Button quiet icon={X} className="min-h-14" onClick={onNo}>We cannot</Button></div>
            </form>
        </Card>
    );
}

export default function Quote({ quote: q, until, ...frame }: VendorFrame & { quote: VendorQuote; until: string }) {
    const [open, setOpen] = useState<'' | 'no' | 'write'>('');
    const [to, setTo] = useState('');
    const w = quoteWords[q.stage];
    const post = (path: string, data: Record<string, string | number> = {}) => router.post(`/vendor/quotes/${q.id}/${path}`, data, { preserveScroll: true, onSuccess: () => setOpen('') });
    const writes = q.may.answer && open !== 'no' && (q.stage === 'asked' || open === 'write');
    return (
        <VendorShell at="quotes" title={`Price ${q.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/vendor/quotes')}>All prices</Button></div>
            <section className="hero grid gap-3 rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap gap-2"><Pill area={w.area}>{w.vendor}</Pill>{q.late && <Pill area="support">Late</Pill>}</div><h2 className="text-3xl break-words">{q.centre}</h2><p className="text-lg break-words">“{q.need}”</p>{q.stage === 'asked' && <p>Please answer until {q.answerBy}.</p>}
                {q.may.release && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} className="min-h-14" onClick={() => post('release', { version: q.version })}>Yes, send it for {money(q.total!)}</Button></div>}
                {q.orderId && <Button icon={ClipboardList} className="justify-self-start max-sm:w-full" onClick={() => router.visit(`/vendor/orders/${q.orderId}`)}>Open the order</Button>}</section>
            {q.version > 0 && <Card title={q.stage === 'check' ? 'What was written' : 'What the centre reads'} note={`Version ${q.version}${q.owner ? `, by ${q.owner.name}` : ''}`} className="mt-4">
                <ul className="mb-4 grid gap-2">{q.lines.map((l) => <li key={l.product} className="flex flex-wrap justify-between gap-x-4 rounded-2xl bg-k-tint px-3.5 py-2.5"><span className="min-w-0 break-words"><b>{l.amount} × {l.name}</b><span className="block text-mute">{money(l.price)}, {under(l.store, l.price)}% under the store</span></span><b className="num">{money(l.amount * l.price)}</b></li>)}</ul>
                <Pairs rows={[['Together', money(q.total!)], ['VAT inside', q.vat === null ? null : money(q.vat)], ['There in', `${q.days} days`], ['Good until', q.until && day(q.until)], ['Your words', q.words], ['Why not', q.reason]]} />
                {q.may.answer && open === '' && <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet onClick={() => setOpen('write')}>Write a new price</Button><Button quiet icon={X} onClick={() => setOpen('no')}>We cannot any more</Button></div>}
            </Card>}
            {writes && <Write key={q.version} q={q} until={until} onNo={() => setOpen('no')} />}
            {open === 'no' && <div className="mt-4"><SayWhy label="Why can you not?" hint="The centre can read it" button="Say no" icon={X} busy={false} onSend={(reason) => post('decline', { reason })} onBack={() => setOpen('')} /></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Where it goes"><p className="break-words whitespace-pre-line">{q.delivery.address}</p>{q.delivery.person ? <p>{q.delivery.person}, {q.delivery.phone}</p> : <p className="text-mute">The name and phone come with the order.</p>}</Card>
                {q.head && q.may.answer && <Card area="support" title={q.owner ? `${q.owner.name} has it` : 'Nobody has it yet'}><div className="flex flex-wrap items-end gap-3"><div className="min-w-48 flex-1"><Field label="Give it to" htmlFor="to"><select id="to" value={to} onChange={(e) => setTo(e.target.value)}><option value="">Choose</option>{q.people.filter((p) => p.id !== q.owner?.id).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field></div><Button quiet icon={UserRound} disabled={!to} onClick={() => post('give', { to })}>Give it</Button></div></Card>}
            </div>
        </VendorShell>
    );
}
