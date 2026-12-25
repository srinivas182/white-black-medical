import { payWays, type PayWayKey } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { Check, Hand, Landmark } from 'lucide-react';
import { useState } from 'react';
import { Button, Card, Field } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Props extends VendorFrame { ways: PayWayKey[]; payDays: number; answerDays: number; account: string | null; coming: { id: string; details: string; asker: string; starts: string | null; mayAgree: boolean } | null }

export default function Money({ ways, payDays, answerDays, account, coming, ...frame }: Props) {
    const form = useForm({ ways, pay_days: String(payDays), answer_days: String(answerDays) });
    const bank = useForm({ details: '' });
    const [busy, setBusy] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const step = (what: 'yes' | 'stop') => router.post(`/vendor/money/account/${coming!.id}/${what}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <VendorShell at="money" title="Getting paid" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{ways.length === 0 ? 'Say how centres pay you' : 'The money goes straight to you'}</h2><p className="mt-1 text-lg">{ways.length === 0 ? 'Before that nobody can buy from you.' : 'We never hold it and take nothing from it.'}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="money" title="Your bank account" note="Centres see it only after you say yes to their order.">
                    {account && <p className="mb-3.5 rounded-2xl bg-k-tint p-3.5"><span className="block text-mute">Now</span><b className="break-words whitespace-pre-line">{account}</b></p>}
                    {coming ? (
                        <div className="rounded-2xl bg-[#fff1cf] p-3.5">
                            <span className="block">{coming.asker} wants to change it to</span><b className="break-words whitespace-pre-line">{coming.details}</b>
                            <p className="mt-2">{coming.starts ? `It starts on ${coming.starts}.` : 'It starts 24 hours after a yes by another admin.'} Until then the old account goes on.{coming.mayAgree && ` Call ${coming.asker} before you say yes.`}</p>
                            <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet icon={Hand} disabled={busy} onClick={() => step('stop')}>Stop it</Button>{coming.mayAgree && <Button icon={Check} disabled={busy} onClick={() => step('yes')}>Yes, I know about it</Button>}</div>
                        </div>
                    ) : (
                        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); bank.post('/vendor/money/account', { onSuccess: () => bank.reset() }); }}>
                            <Field label={account ? 'New account' : 'Bank, name of the account, number'} htmlFor="details" error={bank.errors.details}><textarea id="details" rows={4} maxLength={400} value={bank.data.details} onChange={(e) => { bank.setData('details', e.target.value); bank.clearErrors(); }} placeholder={'Bank\nName of the account\nNumber and branch code'} /></Field>
                            {account && <p className="text-mute">A new account needs a yes by another admin and 24 hours. Alone it takes 72 hours. Centres see a warning for 30 days.</p>}
                            <Button type="submit" quiet={!!account} icon={Landmark} disabled={bank.processing} className="justify-self-start max-sm:w-full">{account ? 'Ask to change it' : 'Save the account'}</Button>
                        </form>
                    )}
                </Card>
                <Card area="store" title="What you take" note="The centre chooses one of these for each order.">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/vendor/money', { preserveScroll: true }); }}>
                        <fieldset><legend className="sr-only">Ways to pay</legend><div className="grid gap-2.5">{payWays.map((w) => <label key={w.key} className="flex min-h-14 cursor-pointer items-start gap-3 rounded-2xl border-2 border-line p-3 font-normal has-checked:border-k has-checked:bg-k-tint"><input type="checkbox" checked={form.data.ways.includes(w.key)} onChange={(e) => { form.setData('ways', e.target.checked ? [...form.data.ways, w.key] : form.data.ways.filter((k) => k !== w.key)); form.clearErrors(); }} className="mt-1 !size-5 shrink-0" /><span><b className="block">{w.title}</b><span className="text-mute">{w.note}</span></span></label>)}</div>{errors.ways && <p role="alert" className="mt-2 font-semibold text-bad">{errors.ways}</p>}</fieldset>
                        {form.data.ways.includes('later') && <Field label="Pay later within" unit="days after it arrives" htmlFor="pay_days" error={form.errors.pay_days}><input id="pay_days" inputMode="numeric" value={form.data.pay_days} onChange={(e) => form.setData('pay_days', e.target.value)} /></Field>}
                        <Field label="We answer an order within" htmlFor="answer_days" error={form.errors.answer_days}><select id="answer_days" value={form.data.answer_days} onChange={(e) => form.setData('answer_days', e.target.value)}><option value="1">1 working day</option><option value="2">2 working days</option><option value="3">3 working days</option></select></Field>
                        <Button type="submit" icon={Check} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>Save</Button>
                    </form>
                </Card>
            </div>
        </VendorShell>
    );
}
