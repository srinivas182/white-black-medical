import { newKey, payWays, type PayWay } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { Ban, Banknote, Check, CreditCard, Landmark, Printer, Send, ShieldCheck, Undo2, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { Area } from '@bwm/design';
import type { BillFile } from '@/kit/bill';
import { BillPill } from '@/kit/BillList';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

const wayLooks: Record<PayWay, [LucideIcon, Area]> = { cash: [Banknote, 'money'], card: [CreditCard, 'centres'], bank_transfer: [Landmark, 'setup'], medical_aid: [ShieldCheck, 'support'] };
const plain = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;

function Pay({ bill }: { bill: BillFile }) {
    const form = useForm({ key: newKey(), way: (bill.payer === 'medical_aid' ? 'medical_aid' : '') as PayWay | '', amount: plain(bill.open) });
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`/centre/bills/${bill.id}/payments`, { preserveState: 'errors' }); };
    return (
        <Card title="Write down a payment" note="After the money is in your drawer or account">
            <form onSubmit={save} noValidate className="grid gap-4">
                <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How is it paid?">{(Object.keys(payWays) as PayWay[]).map((w) => <Choice key={w} on={form.data.way === w} onPick={() => { form.setData('way', w); form.clearErrors('way'); }} title={payWays[w]} icon={wayLooks[w][0]} area={wayLooks[w][1]} />)}</div>
                {form.errors.way && <p role="alert" className="font-semibold text-bad">{form.errors.way}</p>}
                <Field label="Amount" unit="rand" htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Button type="submit" icon={Check} disabled={form.processing}>Save the payment</Button>
            </form>
        </Card>
    );
}

/** A step that takes something back always asks why. */
function Why({ title, note, button, url, onBack }: { title: string; note: string; button: string; url: string; onBack: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <Card title={title} note={note} className="mt-4 lg:max-w-3xl">
            <form onSubmit={(e) => { e.preventDefault(); form.post(url, { onSuccess: onBack }); }} noValidate className="grid gap-4">
                <Field label="Reason" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="For example: wrong patient" /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Keep it</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{button}</Button></div>
            </form>
        </Card>
    );
}

export default function Bill({ bill: b, mayReceive, mayCorrect, ...frame }: CentreFrame & { bill: BillFile; mayReceive: boolean; mayCorrect: boolean }) {
    const [asking, setAsking] = useState<string | null>(null);
    const payment = b.payments.find((p) => p.id === asking);
    const headline = b.corrects ? `Takes back bill ${b.corrects.number}` : b.open > 0 ? `${money(b.open)} to pay` : b.open < 0 ? `Give ${money(-b.open)} back` : b.creditNote ? 'Cancelled' : 'Paid in full';
    return (
        <CentreShell at="bills" title={`${b.corrects ? 'Credit note' : 'Bill'} ${b.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{headline}</h2><p className="mt-1 text-lg">{b.patient}, {day(b.day)}</p>{!b.corrects && <p className="mt-2"><BillPill state={b.state} /></p>}</div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                    <Button quiet onClick={() => router.visit(`/centre/patients/${b.patientId}`)}>File of the patient</Button>
                    {mayReceive && !b.corrects && !b.creditNote && <Button quiet icon={Send} onClick={() => router.post(`/centre/bills/${b.id}/send`, {}, { preserveScroll: true })}>Send to phone</Button>}
                    <Button quiet={b.open > 0} icon={Printer} onClick={() => router.visit(`/centre/bills/${b.id}/paper`)}>Print or save</Button>
                </div>
            </section>
            {asking === 'bill' && <Why title={`Cancel bill ${b.number}?`} note="A credit note takes the whole bill back. This cannot be undone. You can make a new bill." button="Yes, cancel the bill" url={`/centre/bills/${b.id}/cancel`} onBack={() => setAsking(null)} />}
            {payment && <Why title={`Undo the payment of ${money(payment.amount)}?`} note="For a typing mistake, or when you gave the money back. Both lines stay." button="Yes, undo it" url={`/centre/bills/${b.id}/payments/${payment.id}/undo`} onBack={() => setAsking(null)} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    {mayReceive && !b.corrects && b.open > 0 && <Pay key={b.open} bill={b} />}
                    <Card title="Payments">
                        {b.payments.length === 0 ? <p>None yet.</p> : (
                            <ul className="grid gap-3">
                                {b.payments.map((p) => (
                                    <li key={p.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line pb-3 last:border-0 last:pb-0">
                                        <span className="min-w-40 flex-1"><b>{payWays[p.way]}</b>{p.undoes && ', undone'}<span className="block text-mute">Receipt {p.number}, {day(p.day)}, {p.by}</span>{p.note && <span className="block">{p.note}</span>}</span>
                                        <b className="num text-xl">{money(p.amount)}</b>
                                        {mayCorrect && !p.undone && !p.undoes && <Button quiet icon={Undo2} className="!min-h-11 !px-3 !text-base" onClick={() => { setAsking(p.id); window.scrollTo(0, 0); }} aria-label={`Undo the payment of ${money(p.amount)}`}>Undo</Button>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
                <Card title="What is on it" note={[b.details.doctor && `Treated by ${b.details.doctor}`, `made by ${b.details.madeBy}`].filter(Boolean).join(', ')}>
                    <ul className="grid gap-3">
                        {b.lines.map((l) => <li key={l.id} className="flex justify-between gap-3 border-b border-line pb-3"><span>{l.name}{Math.abs(l.quantity) > 1 && <span className="block text-mute">{Math.abs(l.quantity)} times {money(l.price)}</span>}</span><span className="tabular-nums">{money(l.price * l.quantity)}</span></li>)}
                    </ul>
                    {b.discount !== 0 && <p className="mt-3 flex justify-between gap-3"><span>Discount<span className="block text-mute">{b.details.discountReason}{b.details.approvedBy && `, agreed by ${b.details.approvedBy}`}</span></span><span>{money(-b.discount)}</span></p>}
                    <p className="mt-3 flex items-baseline justify-between"><b className="text-lg">Total</b><b className="num text-2xl">{money(b.total)}</b></p>
                    {b.vat !== 0 && <p className="flex justify-between text-mute"><span>VAT inside</span><span>{money(b.vat)}</span></p>}
                    {b.creditNote && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">Cancelled by credit note {b.creditNote.number}: {b.creditNote.reason}</p>}
                    {b.creditNote && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/bills/${b.creditNote!.id}`)}>Open the credit note</Button>}
                    {b.corrects && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/bills/${b.corrects!.id}`)}>Open bill {b.corrects.number}</Button>}
                    {mayCorrect && !b.corrects && !b.creditNote && asking !== 'bill' && <Button quiet icon={Ban} className="mt-4 w-full" onClick={() => { setAsking('bill'); window.scrollTo(0, 0); }}>Cancel this bill</Button>}
                </Card>
            </div>
        </CentreShell>
    );
}
