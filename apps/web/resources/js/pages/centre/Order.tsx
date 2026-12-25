import { reasons, type OrderFile, type ReturnReason } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { Ban, Banknote, Check, ClipboardList, Copy, Gavel, PackageCheck, Repeat2, RotateCcw, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { MachineCards, TripCard } from '@/kit/delivery';
import { day, money } from '@/kit/money';
import { Amount, OrderEvents, OrderGoods, OrderHead, OrderPlace, ReturnCard, SayWhy } from '@/kit/order';
import { OfferCard } from '@/kit/offer';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

function words(o: OrderFile): [string, string] {
    if (o.stage === 'cancelled') return ['Cancelled', o.reason ?? ''];
    if (o.stage === 'refused') return ['The vendor said no', o.reason ?? ''];
    if (o.stage === 'sent') return [o.late ? 'No answer yet' : 'The vendor reads it now', o.late ? 'The time is over. Wait a bit more, call them, or cancel free.' : `The answer comes until ${o.answerBy}.`];
    if (o.stage === 'accepted') return o.way === 'first' && o.pay === 'open' ? ['Now pay the vendor', 'They send it when the money is there.'] : ['The vendor said yes', `It is there at the latest on ${day(o.deliverBy!)}.${o.laterThanStore ? ' That is later than the store said.' : ''}`];
    if (o.stage === 'on_way') return ['It is on the way', `At the latest on ${day(o.deliverBy!)}.${o.carrier ? ` With ${o.carrier}.` : ''}`];
    return ['It is here', o.pay === 'open' && o.toPay > 0 ? (o.payBy ? `Pay ${money(o.toPay)} until ${day(o.payBy)}.` : `${money(o.toPay)} is to pay.`) : 'Everything is done.'];
}

function PayCard({ o, busy, onPaid }: { o: OrderFile; busy: boolean; onPaid: () => void }) {
    const [copied, setCopied] = useState('');
    const copy = (what: string, text: string) => void navigator.clipboard?.writeText(text).then(() => setCopied(what)).catch(() => setCopied(''));
    if (o.toPay === 0 || !['accepted', 'on_way', 'received'].includes(o.stage) || o.pay === 'paid') return null;
    return (
        <Card area="money" title={`Pay ${money(o.toPay)} to ${o.vendor}`} note={o.way === 'delivery' ? 'Card or cash when it arrives. Ask for a receipt.' : 'From your bank to theirs. We never see the money.'} className="mt-4">
            {o.account?.changed && <p className="mb-3 flex items-start gap-2.5 rounded-2xl bg-[#fff1cf] p-3.5"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>This account is new since {day(o.account.changed)}.</b> Call {o.contact.name} on {o.contact.phone} before you pay. Do not use a number from an email.</span></p>}
            {o.account && <div className="grid gap-2.5 sm:grid-cols-2">
                <div className="rounded-2xl bg-k-tint p-3.5"><span className="block text-mute">Account</span><b className="break-words whitespace-pre-line">{o.account.details}</b><Button quiet icon={Copy} className="mt-2.5 !min-h-11" onClick={() => copy('account', o.account!.details)}>{copied === 'account' ? 'Copied' : 'Copy the account'}</Button></div>
                <div className="rounded-2xl bg-k-tint p-3.5"><span className="block text-mute">Write this as reference</span><b className="num text-xl">BW{o.number}</b><br /><Button quiet icon={Copy} className="mt-2.5 !min-h-11" onClick={() => copy('reference', `BW${o.number}`)}>{copied === 'reference' ? 'Copied' : 'Copy the reference'}</Button></div>
            </div>}
            {!o.account && o.way !== 'delivery' && <p>The vendor has no account here now. Call {o.contact.phone}.</p>}
            {o.pay === 'said' ? <p className="mt-3">You wrote down that it is paid. The vendor looks at its bank.</p> : o.may.pay && <Button icon={Banknote} className="mt-3.5 min-h-14 max-sm:w-full" disabled={busy} onClick={onPaid}>We have paid</Button>}
        </Card>
    );
}

function BackForm({ o, onBack }: { o: OrderFile; onBack: () => void }) {
    const lines = o.lines.filter((l) => l.left > 0);
    const form = useForm({ reason: '' as ReturnReason | '', words: '', wants: 'money', amounts: Object.fromEntries(lines.map((l) => [l.id, lines.length === 1 ? 1 : 0])) as Record<string, number> });
    const errors = form.errors as Record<string, string | undefined>;
    const free = reasons.find((r) => r.key === form.data.reason)?.vendorPays;
    return (
        <Card area="support" title="Something is not right" note="The vendor has 3 working days to answer. After that you can ask us to decide." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/store/orders/${o.id}/back`, { onSuccess: onBack }); }}>
                <fieldset><legend className="mb-2 font-semibold">What is it?</legend><div className="grid gap-2.5 sm:grid-cols-2">{reasons.map((r) => <Choice key={r.key} on={form.data.reason === r.key} title={r.title} note={r.key === 'unopened' ? (o.returnUntil ? `Possible until ${day(o.returnUntil)}. You pay the way.` : 'This vendor does not take it back') : 'The vendor pays the way'} onPick={() => { form.setData('reason', r.key); form.clearErrors(); }} />)}</div>{errors.reason && <p role="alert" className="mt-2 font-semibold text-bad">{errors.reason}</p>}</fieldset>
                <fieldset><legend className="mb-2 font-semibold">How many?</legend><ul className="grid gap-2.5">{lines.map((l) => <li key={l.id} className="flex flex-wrap items-center justify-between gap-3"><span className="min-w-40 flex-1 break-words">{l.name}<span className="block text-mute">{l.left} can go back{l.sterile && '. Sterile: once opened only when it is faulty'}</span></span><Amount value={form.data.amounts[l.id] ?? 0} least={0} most={l.left} name={l.name} onChange={(n) => form.setData('amounts', { ...form.data.amounts, [l.id]: n })} /></li>)}</ul></fieldset>
                <Field label="What do you see?" unit={form.data.reason === 'unopened' ? 'if you want' : undefined} htmlFor="words" error={errors.words}><textarea id="words" rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} placeholder="Never write about a patient here" /></Field>
                <fieldset><legend className="mb-2 font-semibold">What do you want?</legend><div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.wants === 'money'} title={o.pay === 'open' ? 'Pay less' : 'Money back'} onPick={() => form.setData('wants', 'money')} /><Choice on={form.data.wants === 'new'} title="New goods" onPick={() => form.setData('wants', 'new')} /></div></fieldset>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>Tell the vendor</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
                {free === false && <p className="text-mute">Keep it closed and clean until the vendor answers.</p>}
            </form>
        </Card>
    );
}

export default function Order({ order: o, ...frame }: CentreFrame & { order: OrderFile }) {
    const [open, setOpen] = useState<'cancel' | 'back' | string>('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const post = (path: string, data: Record<string, string> = {}) => router.post(`/centre/store/orders/${o.id}/${path}`, data, { onStart: () => { setBusy(true); setError(undefined); }, onSuccess: () => setOpen(''), onError: (e) => setError(e.reason), onFinish: () => setBusy(false) });
    const [title, text] = words(o);
    return (
        <CentreShell at="store" title={`Order ${o.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ClipboardList} onClick={() => router.visit('/centre/store/orders')}>All orders</Button></div>
            <OrderHead o={o} title={title} text={text}>
                {o.may.receive && o.trip?.proof !== 'wait' && <Button quiet={o.stage !== 'on_way' || !!o.trip?.code} icon={PackageCheck} className="min-h-14" disabled={busy} onClick={() => post('received')}>It is here</Button>}
                {o.may.back && open !== 'back' && <Button quiet icon={RotateCcw} className="min-h-14" onClick={() => setOpen('back')}>Something is not right</Button>}
                {o.may.cancel && open !== 'cancel' && <Button quiet icon={Ban} className="min-h-14" onClick={() => setOpen('cancel')}>Cancel free</Button>}
            </OrderHead>
            <TripCard o={o} side="centre" busy={busy} onHere={() => post('received')} onNotHere={() => post('not-here')} />
            <MachineCards o={o} side="centre" busy={busy} onSign={(id) => post(`machines/${id}/sign`)} />
            {o.instead && <Button quiet icon={Repeat2} className="mt-4 max-sm:w-full" onClick={() => router.visit(`/centre/store/orders/${o.instead!.id}`)}>{o.instead.of === 'next' ? `Now order ${o.instead.number} brings it` : `In place of order ${o.instead.number}`}</Button>}
            {o.offer && !o.instead && <OfferCard f={o.offer} path={`/centre/store/orders/${o.id}/offers`} late={{ vendor: o.vendor, total: o.total }} />}
            {open === 'cancel' && <div className="mt-4"><SayWhy label={`Why do you cancel? ${o.may.cancelWhy ?? ''}`} hint="The vendor can read it" button="Cancel the order" icon={Ban} busy={busy} error={error} onSend={(reason) => post('cancel', { reason })} onBack={() => setOpen('')} /></div>}
            {open === 'back' && <BackForm o={o} onBack={() => setOpen('')} />}
            {o.returns.map((r) => <ReturnCard key={r.id} r={r} photo={`/centre/store/orders/${o.id}/back/${r.id}/photo`}>{(r.may.close || r.may.withdraw || r.may.referee) && (open === r.id
                ? <SayWhy label="What happened?" hint="We read the whole order and both sides" button="Ask HQ to decide" icon={Gavel} busy={busy} error={error} onSend={(reason) => post(`back/${r.id}/hq`, { reason })} onBack={() => setOpen('')} />
                : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{r.may.close && <Button icon={Check} disabled={busy} onClick={() => post(`back/${r.id}/solved`)}>It is solved</Button>}{r.may.withdraw && <Button quiet disabled={busy} onClick={() => post(`back/${r.id}/keep`)}>We keep it</Button>}{r.may.referee && <Button quiet icon={Gavel} onClick={() => setOpen(r.id)}>Ask HQ to decide</Button>}</div>)}</ReturnCard>)}
            <PayCard o={o} busy={busy} onPaid={() => post('paid')} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]"><OrderGoods o={o} /><OrderPlace o={o} side="centre" /></div>
            <OrderEvents o={o} />
        </CentreShell>
    );
}
