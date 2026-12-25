import type { BranchChoice, OrderFile, OrderPlaces } from '@bwm/domain/order';
import type { ShopLine } from '@bwm/domain/shop';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, PencilLine, Phone, Repeat2, Send, Warehouse } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { money } from '@/kit/money';
import { Amount, OrderEvents, OrderGoods, OrderHead } from '@/kit/order';
import { OfferCard } from '@/kit/offer';
import { Button, Card, Choice, Field } from '@/kit/ui';

interface Other { id: string; name: string; days: number; total: number; lines: { line: string; options: ShopLine[] }[] }
interface Props extends HqFrame { order: OrderFile & OrderPlaces; late: boolean; days: number; branches: BranchChoice[]; others: Other[]; mayOffer: boolean }

function OfferForm({ o, other, onBack }: { o: OrderFile; other: Other; onBack: () => void }) {
    const form = useForm({ vendor: other.id, why: '', lines: Object.fromEntries(other.lines.map((l) => [l.line, { product: l.options[0]!.id, amount: o.lines.find((x) => x.id === l.line)!.amount }])) as Record<string, { product: string; amount: number }> });
    const chosen = (line: string) => other.lines.find((l) => l.line === line)!.options.find((p) => p.id === form.data.lines[line]!.product)!;
    const total = other.lines.reduce((sum, l) => sum + chosen(l.line).price * form.data.lines[l.line]!.amount, 0);
    const set = (line: string, change: Partial<{ product: string; amount: number }>) => form.setData('lines', { ...form.data.lines, [line]: { ...form.data.lines[line]!, ...change } });
    return (
        <form noValidate className="mt-4 grid gap-5 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/late/${o.id}/offer`); }}>
            {other.lines.map((l) => { const was = o.lines.find((x) => x.id === l.line)!; return (
                <fieldset key={l.line} className="min-w-0"><legend className="mb-2 font-semibold break-words">In place of {was.amount} × {was.name} ({was.unit}, {money(was.price)})</legend>
                    <div className="grid gap-2.5 lg:grid-cols-2">{l.options.map((p) => <Choice key={p.id} on={form.data.lines[l.line]!.product === p.id} title={p.name} note={`${money(p.price)}, ${p.unit}, there in ${p.days} days`} onPick={() => set(l.line, { product: p.id })} />)}</div>
                    <div className="mt-3 flex flex-wrap items-center gap-3"><span>How many ({chosen(l.line).unit})</span><Amount value={form.data.lines[l.line]!.amount} name={chosen(l.line).name} onChange={(amount) => set(l.line, { amount })} /></div>
                </fieldset>
            ); })}
            <Field label="Why does this fit?" unit="the centre reads it" htmlFor="why" error={form.errors.why}><input id="why" autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} placeholder="The same gloves, there in two days" /></Field>
            <p className="font-head text-xl font-bold">{money(total)} <span className="font-sans text-base font-normal">in place of {money(o.total)}</span></p>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Send} disabled={form.processing}>Send the offer to the centre</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

export default function LateOrder({ order: o, late, days, branches, others, mayOffer, ...frame }: Props) {
    const [other, setOther] = useState('');
    const note = useForm({ words: '' });
    const [busy, setBusy] = useState(false);
    const give = (branch: string) => router.post(`/hq/late/${o.id}/branch`, { branch }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <HqShell at="late" title={`Order ${o.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/late')}>Late orders</Button></div>
            <OrderHead o={o} title={`${o.vendor} for ${o.centre}`} text={late ? `${days === 0 ? 'Late since today' : `Late for ${days} ${days === 1 ? 'day' : 'days'}`}. ${o.stage === 'sent' ? 'The vendor has not answered.' : 'The goods are not there.'}${o.branch ? ` It is with ${o.branch}.` : ''}` : 'This order is not late any more.'}>
                {late && <a href={`tel:${o.contact.phone}`} className="inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-lg font-bold text-white"><Phone size={20} aria-hidden />Call {o.contact.phone}</a>}
            </OrderHead>
            {o.offer && <OfferCard f={o.offer} />}
            {late && branches.length > 0 && <Card area="support" title="Another branch of the same vendor" note="Same price, same account. The branch gets its time to answer again." className="mt-4">
                <ul className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">{branches.map((b) => <li key={b.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-36 flex-1"><b className="block font-head text-lg break-words">{b.name}</b><span className="text-mute">{b.here ? 'Has it now. ' : ''}{b.able ? 'Has all of it' : 'Does not have all of it'}</span></span>{!b.here && <Button quiet icon={Warehouse} className="!min-h-11" disabled={busy || !b.able} aria-label={`Give it to ${b.name}`} onClick={() => give(b.id)}>Give it</Button>}</li>)}</ul>
                {o.tried.length > 0 && <p className="mt-3 text-mute break-words">Tried: {o.tried.map((t) => `${t.name} (${t.why.toLowerCase()})`).join(', ')}</p>}
            </Card>}
            {mayOffer && <Card area="centres" title="Another vendor" note="Another contract, another price, another account. So you only offer it, and the centre decides. The cheapest stands first. We earn nothing from it." className="mt-4">
                {others.length === 0 ? <p>No other vendor has something like all of this.</p> : <ul className="grid gap-3">{others.map((v) => <li key={v.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-3"><span className="min-w-44 flex-1"><b className="block font-head text-lg break-words">{v.name}</b><span className="text-mute">{v.lines.map((l) => l.options[0]!.name).join(', ')}. In {v.days} days</span></span><b className="num text-xl">{money(v.total)}</b>{other !== v.id && <Button quiet icon={Repeat2} className="!min-h-11 max-sm:w-full" aria-label={`Offer ${v.name}`} onClick={() => setOther(v.id)}>Offer this</Button>}</div>{other === v.id && <OfferForm o={o} other={v} onBack={() => setOther('')} />}</li>)}</ul>}
            </Card>}
            {late && <Card area="day" title="Write to both sides" note="For example what you heard on the phone. Never about a patient." className="mt-4"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); note.post(`/hq/late/${o.id}/note`, { onSuccess: () => note.reset() }); }}><Field label="Your words" htmlFor="words" error={note.errors.words}><textarea id="words" rows={2} maxLength={500} value={note.data.words} onChange={(e) => { note.setData('words', e.target.value); note.clearErrors(); }} /></Field><Button type="submit" quiet icon={PencilLine} className="justify-self-start max-sm:w-full" disabled={note.processing}>Send to both</Button></form></Card>}
            {!late && <p className="mt-4 flex items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><Check aria-hidden className="shrink-0" />Nothing to do here now.</p>}
            <div className="mt-4"><OrderGoods o={o} /></div>
            <OrderEvents o={o} />
        </HqShell>
    );
}
