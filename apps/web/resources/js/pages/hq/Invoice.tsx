import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { Ban, Check, Printer, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { InvoicePill, units, type InvoiceFile } from '@/kit/invoice';
import { day, money } from '@/kit/money';
import { Button, Card, Field } from '@/kit/ui';

function Pay({ i, today }: { i: InvoiceFile; today: string }) {
    const extra = i.open <= 0;
    const form = useForm({ key: newKey(), amount: String(Math.max(0, i.open) / 100).replace('.', ','), day: today, note: '', more: extra });
    return (
        <Card title={extra ? 'They paid again?' : 'Write down a payment'} note={extra ? 'Write it down too. Then this page says what to give back.' : 'After it stands on our bank statement'}>
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/hq/invoices/${i.id}/payments`); }} className="grid gap-4">
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Field label="Day on the statement" htmlFor="day" error={form.errors.day}><input id="day" type="date" max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                <Field label="Note" unit="if you want" htmlFor="note" error={form.errors.note}><input id="note" autoComplete="off" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                {!extra && <label className="flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={form.data.more} onChange={(e) => form.setData('more', e.target.checked)} /><span>They paid more than is open</span></label>}
                <Button type="submit" icon={Check} disabled={form.processing}>{extra ? 'Save this payment too' : 'Save the payment'}</Button>
            </form>
        </Card>
    );
}

/** Money that is not ours goes back at the bank first, then it is written here. */
function GiveBack({ i, today }: { i: InvoiceFile; today: string }) {
    const form = useForm({ key: newKey(), amount: String(-i.open / 100).replace('.', ','), day: today });
    return (
        <Card area="store" title="Write down what we gave back" note="First send it at the bank">
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/hq/invoices/${i.id}/back`); }} className="grid gap-4">
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="back" error={form.errors.amount}><input id="back" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Field label="Day on the statement" htmlFor="back-day" error={form.errors.day}><input id="back-day" type="date" max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                <Button type="submit" icon={Check} disabled={form.processing}>We gave it back</Button>
            </form>
        </Card>
    );
}

function Why({ title, note, button, url, onBack }: { title: string; note: string; button: string; url: string; onBack: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <Card title={title} note={note} className="mt-4 lg:max-w-3xl">
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(url, { onSuccess: onBack }); }} className="grid gap-4">
                <Field label="Reason" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Keep it</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{button}</Button></div>
            </form>
        </Card>
    );
}

export default function Invoice({ invoice: i, today, ...frame }: HqFrame & { invoice: InvoiceFile; today: string }) {
    const [asking, setAsking] = useState<string | null>(null);
    const [again, setAgain] = useState(false);
    const ask = (what: string) => { setAsking(what); window.scrollTo(0, 0); };
    const payment = i.payments.find((p) => p.id === asking);
    return (
        <HqShell at="invoices" title={`${i.corrects ? 'Credit note' : 'Invoice'} ${i.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{i.corrects ? `Takes back invoice ${i.corrects.number}` : i.open > 0 ? `${money(i.open)} to pay` : i.open < 0 ? `Give ${money(-i.open)} back` : i.creditNote ? 'Taken back' : 'Paid in full'}</h2><p className="mt-1 text-lg">{i.details.to.name}, {i.month}</p><p className="mt-2"><InvoicePill state={i.state} /></p></div>
                <Button quiet icon={Printer} className="max-sm:w-full" onClick={() => router.visit(`/hq/invoices/${i.id}/paper`)}>Print or save</Button>
            </section>
            {asking === 'credit' && <Why title={`Take back invoice ${i.number}?`} note="A credit note takes all of it back. After that you can make a new one." button="Yes, take it back" url={`/hq/invoices/${i.id}/credit`} onBack={() => setAsking(null)} />}
            {payment && <Why title={`Undo the payment of ${money(payment.amount)}?`} note="Both lines stay." button="Yes, undo it" url={`/hq/invoices/${i.id}/payments/${payment.id}/undo`} onBack={() => setAsking(null)} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    {!i.corrects && i.open > 0 && <Pay key={i.open} i={i} today={today} />}
                    {!i.corrects && i.open < 0 && <GiveBack key={i.open} i={i} today={today} />}
                    <Card title="Payments">{i.payments.length === 0 ? <p>None yet.</p> : <ul className="grid gap-3">{i.payments.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-3 border-b border-line pb-3 last:border-0 last:pb-0"><span className="min-w-40 flex-1"><b>{p.undoes ? 'Undone' : p.amount < 0 ? 'Given back' : 'Paid'}</b><span className="block text-mute">{day(p.day)}, {p.by}</span>{p.note && <span className="block">{p.note}</span>}</span><b className="num text-xl">{money(p.amount)}</b>{!p.undoes && !p.undone && <Button quiet icon={Undo2} className="!min-h-11 !px-3 !text-base" onClick={() => ask(p.id)} aria-label={`Undo the payment of ${money(p.amount)}`}>Undo</Button>}</li>)}</ul>}</Card>
                    {!i.corrects && i.open === 0 && (again ? <Pay key="again" i={i} today={today} /> : <Button quiet onClick={() => setAgain(true)}>They paid again</Button>)}
                </div>
                <Card title="What is on it" note={`Pay until ${day(i.due)}`}>
                    <ul className="grid gap-3">{i.details.lines.map((l) => <li key={l.title} className="flex justify-between gap-4 border-b border-line pb-3"><span><b>{l.title}</b><span className="block text-mute">{units(l)} × {money(l.price)}</span></span><span className="tabular-nums">{money(l.amount)}</span></li>)}</ul>
                    <p className="mt-3 flex items-baseline justify-between"><b className="text-lg">Total</b><b className="num text-2xl">{money(i.total)}</b></p>
                    {i.vat !== 0 && <p className="flex justify-between text-mute"><span>VAT inside</span><span>{money(i.vat)}</span></p>}
                    {i.creditNote && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">Taken back by credit note {i.creditNote.number}: {i.creditNote.reason}</p>}
                    {!i.corrects && !i.creditNote && asking !== 'credit' && <Button quiet icon={Ban} className="mt-4 w-full" onClick={() => ask('credit')}>Take this invoice back</Button>}
                </Card>
            </div>
        </HqShell>
    );
}
