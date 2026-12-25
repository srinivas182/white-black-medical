import type { BasketPage } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ClipboardList, Hand, Send, ShieldCheck, ShoppingBasket, Trash2 } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { setAmount, VendorGoods } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field } from '@/kit/ui';

export default function Basket({ basket: b, ...frame }: CentreFrame & { basket: BasketPage }) {
    const form = useForm({ ...b.delivery, why: '' });
    const text = (key: keyof typeof form.data) => ({ id: key, autoComplete: 'off', value: form.data[key], onChange: (e: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    const who = b.approvers[0] ?? 'the owner';
    return (
        <CentreShell at="store" title="Basket" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/store')}>Go on looking</Button><Button quiet icon={ClipboardList} onClick={() => router.visit('/centre/store/orders')}>Orders</Button></div>
            {b.count === 0 ? (
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Your basket is empty</h2><p className="mt-1 text-lg">Open a product and put it in. Only you see your basket.</p><Button icon={ShoppingBasket} className="mt-4 min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/store')}>Open the store</Button></section>
            ) : (
                <div className="grid items-start gap-4 xl:grid-cols-[1.5fr_1fr]">
                    <div className="grid min-w-0 gap-4">
                        {b.gone.length > 0 && <Card area="support" title="Not in the store any more" note="Take it out, then you can go on."><ul className="grid gap-2.5">{b.gone.map((g) => <li key={g.id} className="flex flex-wrap items-center justify-between gap-3"><b className="min-w-0 break-words">{g.name}</b><Button quiet icon={Trash2} aria-label={`Take ${g.name} out`} onClick={() => setAmount(g.id, 0)}>Take out</Button></li>)}</ul></Card>}
                        {b.vendors.map((v) => <VendorGoods key={v.vendor.id} v={v} least={1} onAmount={(product, n) => setAmount(product, n)} />)}
                    </div>
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/store/basket'); }}>
                        <Card title={money(b.total)} note={b.vendors.length > 1 ? `${b.vendors.length} vendors: ${b.vendors.length} orders, and you pay each vendor` : 'You pay the vendor, not us'}>
                            <div className="grid gap-4">
                                <Field label="Where does it go?" htmlFor="address" error={form.errors.address}><textarea {...text('address')} rows={2} maxLength={300} placeholder="Street, number, town" /></Field>
                                <Field label="Who takes it in?" htmlFor="person" error={form.errors.person}><input {...text('person')} maxLength={120} /></Field>
                                <Field label="Phone for the driver" htmlFor="phone" error={form.errors.phone}><input {...text('phone')} type="tel" maxLength={30} /></Field>
                                <Field label="Note for the driver" unit="if needed" htmlFor="note" error={form.errors.note}><input {...text('note')} maxLength={200} placeholder="For example: gate at the back, until 16:00" /></Field>
                                <Field label="Why do we need it?" unit={b.mayBuy ? 'if you want' : 'helps to get a yes'} htmlFor="why" error={form.errors.why}><input {...text('why')} maxLength={300} placeholder="Stays in your centre" /></Field>
                                <p className="flex items-start gap-2.5 rounded-2xl bg-k-tint p-3.5">{b.mayBuy ? <ShieldCheck size={21} aria-hidden className="mt-0.5 shrink-0" /> : <Hand size={21} aria-hidden className="mt-0.5 shrink-0" />}<span>{b.mayBuy ? 'Next you choose how to pay. Nothing is ordered before that.' : `${who} has to say yes. The vendor hears nothing before that.${b.limit ? ` Up to ${money(b.limit)} you can buy alone.` : ''}`}</span></p>
                                <Button type="submit" icon={b.mayBuy ? ArrowRight : Send} className="min-h-14 w-full" disabled={form.processing || b.gone.length > 0}>{b.mayBuy ? 'Go on to pay' : `Ask ${who}`}</Button>
                            </div>
                        </Card>
                    </form>
                </div>
            )}
        </CentreShell>
    );
}
