import { payTitle, type OrderFile, type ReturnFile } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { Ban, Banknote, Check, ClipboardList, Search, Send, X } from 'lucide-react';
import { useState } from 'react';
import { day, money } from '@/kit/money';
import { OrderEvents, OrderGoods, OrderHead, OrderPlace, ReturnCard, SayWhy } from '@/kit/order';
import { Button, Card, Field } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

function words(o: OrderFile): [string, string] {
    if (o.stage === 'cancelled') return ['Cancelled', o.reason ?? ''];
    if (o.stage === 'refused') return ['You said no', o.reason ?? ''];
    if (o.stage === 'sent') return [`${o.centre} orders for ${money(o.total)}`, `${o.late ? 'You are late. The time was' : 'Please answer until'} ${o.answerBy}.`];
    if (o.stage === 'accepted') return o.way === 'first' && o.pay !== 'paid' ? ['Wait for the money', 'You asked for payment before sending.'] : ['Now send it', `It has to be there on ${day(o.deliverBy!)}.`];
    if (o.stage === 'on_way') return ['It is on the way', `It has to be there on ${day(o.deliverBy!)}.`];
    return ['It has arrived', o.pay === 'paid' ? 'It is paid. Everything is done.' : o.payBy ? `The centre pays until ${day(o.payBy)}.` : 'It is not paid yet.'];
}

function Accept({ o, onNo }: { o: OrderFile; onNo: () => void }) {
    const form = useForm({ deliver_by: o.promise, invoice: '' });
    return (
        <Card area="centres" title="Can you deliver it?" note={`The store says until ${day(o.promise)}. With a later day the centre can still cancel free.`} className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/orders/${o.id}/accept`); }}>
                <Field label="There at the latest on" htmlFor="deliver_by" error={form.errors.deliver_by}><input id="deliver_by" type="date" value={form.data.deliver_by} onChange={(e) => form.setData('deliver_by', e.target.value)} /></Field>
                <Field label="Number of your invoice" unit="if you have it" htmlFor="invoice" error={form.errors.invoice}><input id="invoice" autoComplete="off" maxLength={40} value={form.data.invoice} onChange={(e) => form.setData('invoice', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>Yes, we deliver</Button><Button quiet icon={X} className="min-h-14" onClick={onNo}>We cannot</Button></div>
            </form>
        </Card>
    );
}

function SendForm({ o }: { o: OrderFile }) {
    const form = useForm({ carrier: '', batches: Object.fromEntries(o.lines.map((l) => [l.id, ''])) as Record<string, string> });
    return (
        <Card area="store" title="Send it" note="With the batch number we find every buyer if a batch has to be called back." className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/orders/${o.id}/send`); }}>
                {o.lines.map((l) => <Field key={l.id} label={`Batch of ${l.name}`} unit="if it has one" htmlFor={`batch-${l.id}`}><input id={`batch-${l.id}`} autoComplete="off" maxLength={60} value={form.data.batches[l.id] ?? ''} onChange={(e) => form.setData('batches', { ...form.data.batches, [l.id]: e.target.value })} /></Field>)}
                <Field label="Who brings it?" unit="and the number to follow it" htmlFor="carrier" error={form.errors.carrier}><input id="carrier" autoComplete="off" maxLength={160} value={form.data.carrier} onChange={(e) => form.setData('carrier', e.target.value)} placeholder="For example: own driver" /></Field>
                <Button type="submit" icon={Send} className="min-h-14 self-end max-sm:w-full" disabled={form.processing}>It is on the way</Button>
            </form>
        </Card>
    );
}

export default function Order({ order: o, ...frame }: VendorFrame & { order: OrderFile }) {
    const [open, setOpen] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const post = (path: string, data: Record<string, string | boolean> = {}) => router.post(`/vendor/orders/${o.id}/${path}`, data, { onStart: () => { setBusy(true); setError(undefined); }, onSuccess: () => setOpen(''), onError: (e) => setError(e.reason ?? e.words), onFinish: () => setBusy(false) });
    const [title, text] = words(o);
    const back = (r: ReturnFile) => (open === `yes-${r.id}` ? <SayWhy label="How does it come back?" hint="For example: we collect it on Tuesday" button="We take it back" icon={Check} busy={busy} error={error} onSend={(w) => post(`back/${r.id}/answer`, { yes: true, words: w })} onBack={() => setOpen('')} />
        : open === `no-${r.id}` ? <SayWhy label="Why not?" hint="The centre can ask us to decide" button="Say no" icon={X} busy={busy} error={error} onSend={(w) => post(`back/${r.id}/answer`, { yes: false, words: w })} onBack={() => setOpen('')} />
            : (r.may.answer || r.may.settle || r.may.noMoney) && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                {r.may.answer && <Button icon={Check} onClick={() => setOpen(`yes-${r.id}`)}>We take it back</Button>}
                {r.may.settle && <Button icon={Check} disabled={busy} onClick={() => post(`back/${r.id}/settle`)}>{r.off ? 'We took it off the invoice' : r.wants === 'new' ? 'New goods are out' : 'We sent the money back'}</Button>}
                {(r.may.answer || r.may.noMoney) && <Button quiet icon={X} onClick={() => setOpen(`no-${r.id}`)}>{r.may.noMoney ? 'No money came' : 'We say no'}</Button>}
            </div>);
    return (
        <VendorShell at="orders" title={`Order ${o.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ClipboardList} onClick={() => router.visit('/vendor/orders')}>All orders</Button></div>
            <OrderHead o={o} title={title} text={text}>{o.may.stop && open !== 'stop' && <Button quiet icon={Ban} className="min-h-14" onClick={() => setOpen('stop')}>We cannot deliver</Button>}</OrderHead>
            {open === 'stop' && <div className="mt-4"><SayWhy label="Why not?" hint="The centre can read it" button="Cancel the order" icon={Ban} busy={busy} error={error} onSend={(reason) => post('stop', { reason })} onBack={() => setOpen('')} /></div>}
            {o.may.accept && (open === 'no' ? <div className="mt-4"><SayWhy label="Why can you not deliver?" hint="For example: sold out until May" button="Say no" icon={X} busy={busy} error={error} onSend={(reason) => post('refuse', { reason })} onBack={() => setOpen('')} /></div> : <Accept o={o} onNo={() => setOpen('no')} />)}
            {o.returns.map((r) => <ReturnCard key={r.id} r={r}>{back(r)}</ReturnCard>)}
            {o.may.money && <Card area="money" title={o.pay === 'said' ? 'The centre says it has paid' : `${money(o.toPay)} to come`} note={o.way === 'delivery' ? payTitle(o.way) : `Look at your bank for BW${o.number}, ${money(o.toPay)}. Do not trust a photo of a payment.`} className="mt-4"><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Banknote} quiet={o.pay !== 'said'} disabled={busy} onClick={() => post('money', { there: true })}>The money is there</Button>{o.pay === 'said' && <Button quiet icon={Search} disabled={busy} onClick={() => post('money', { there: false })}>We do not find it</Button>}</div></Card>}
            {o.may.send && <SendForm o={o} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]"><OrderGoods o={o} /><OrderPlace o={o} side="vendor" /></div>
            <OrderEvents o={o} />
        </VendorShell>
    );
}
