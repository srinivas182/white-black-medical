import { land } from '@bwm/domain/place';
import { handWays, newKey, payWays, refundStates, type PayWay } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { Ban, Banknote, Check, CreditCard, Copy, Globe, Landmark, Smartphone, Package, Printer, QrCode, Send, ShieldCheck, Undo2, type LucideIcon } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { Area } from '@bwm/design';
import type { BillFile } from '@/kit/bill';
import { BillPill } from '@/kit/BillList';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { PayHere } from '@bwm/domain/local-money';
import type { OwnSide } from '@bwm/domain/patient-money';
import { OwnPartCard } from '@/kit/ownMoney';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

const wayLooks: Record<PayWay, [LucideIcon, Area]> = { cash: [Banknote, 'money'], card: [CreditCard, 'centres'], bank_transfer: [Landmark, 'setup'], medical_aid: [ShieldCheck, 'support'], online: [Globe, 'day'] };
const plain = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;

function Pay({ bill, ways }: { bill: BillFile; ways: PayHere[] }) {
    const form = useForm({ key: newKey(), way: (bill.payer === 'medical_aid' ? 'medical_aid' : '') as string, amount: plain(bill.open), code: '', seen: false });
    const local = ways.find((w) => w.id === form.data.way);
    const errors = form.errors as Record<string, string | undefined>;
    const pick = (way: string) => { form.setData('way', way); form.clearErrors(); };
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`/centre/bills/${bill.id}/${local ? 'local-payments' : 'payments'}`, { preserveState: 'errors' }); };
    return (
        <Card title="Write down a payment" note="After the money is in your drawer or account">
            <form onSubmit={save} noValidate className="grid gap-4">
                <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How is it paid?">{handWays.map((w) => <Choice key={w} on={form.data.way === w} onPick={() => pick(w)} title={payWays[w]} icon={wayLooks[w][0]} area={wayLooks[w][1]} />)}{ways.map((w) => <Choice key={w.id} on={form.data.way === w.id} onPick={() => pick(w.id)} title={w.title} icon={Smartphone} area="day" />)}</div>
                {errors.way && <p role="alert" className="font-semibold text-bad">{errors.way}</p>}
                {local && <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5">
                    <p className="break-words">{local.numberName}: <b>{local.number}</b>, {local.name}. The patient writes: bill {bill.number}.</p>
                    <Field label={local.codeName} htmlFor="code" error={errors.code}><input id="code" maxLength={40} autoComplete="off" autoCapitalize="characters" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors('code'); }} /></Field>
                    <label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={form.data.seen} onChange={(e) => { form.setData('seen', e.target.checked); form.clearErrors('seen'); }} /><span>I see the money on our own phone or list</span></label>
                    {errors.seen && <p role="alert" className="font-semibold text-bad">{errors.seen}</p>}
                </div>}
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Button type="submit" icon={Check} disabled={form.processing}>Save the payment</Button>
            </form>
        </Card>
    );
}

/** Patient at the desk: scan and pay. Patient at home: Send to phone puts the link into the message. */
function PayOnline({ bill, due, link }: { bill: BillFile; /** What the patient pays now. */ due: number; link: { address: string; picture: string } | null }) {
    const [copied, setCopied] = useState(false);
    const [busy, setBusy] = useState(false);
    if (!link) return <Card title="Pay online" note="Straight to the account of your centre"><Button quiet icon={QrCode} className="w-full" disabled={busy} onClick={() => router.post(`/centre/bills/${bill.id}/pay-link`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Show the code to pay</Button>{bill.online.waits && <p className="mt-3 text-mute">Somebody has opened the payment page.</p>}</Card>;
    return (
        <Card title={`Scan to pay ${money(due)}`} note="With the camera of the phone. The bill changes by itself.">
            <img src={link.picture} alt="Code to scan with a phone" className="mx-auto w-full max-w-64" />
            <p className="mt-3 rounded-2xl bg-k-tint p-3 break-all" data-testid="pay-link">{link.address}</p>
            <Button quiet icon={copied ? Check : Copy} className="mt-3 w-full" onClick={() => void navigator.clipboard.writeText(link.address).then(() => setCopied(true), () => setCopied(false))}>{copied ? 'Copied' : 'Copy the link'}</Button>
        </Card>
    );
}

/** The bill was made smaller after it was paid. The money goes back by hand, and stands here. */
function HandBack({ bill }: { bill: BillFile }) {
    const form = useForm({ key: newKey(), way: '' as PayWay | '', amount: plain(-bill.open), why: '' });
    return (
        <Card area="store" title="How did you give it back?" note="First give the money, then write it down.">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bills/${bill.id}/hand-back`, { preserveState: true }); }}>
                <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How do you give it back?">{handWays.filter((w) => w !== 'medical_aid').map((w) => <Choice key={w} on={form.data.way === w} onPick={() => { form.setData('way', w); form.clearErrors('way'); }} title={payWays[w]} icon={wayLooks[w][0]} area={wayLooks[w][1]} />)}</div>
                {form.errors.way && <p role="alert" className="font-semibold text-bad">{form.errors.way}</p>}
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="hand-back" error={form.errors.amount}><input id="hand-back" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                {(form.errors.why || form.data.why) && <Field label="Why another way?" htmlFor="other-way" error={form.errors.why}><input id="other-way" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} placeholder="For example: the card is closed" /></Field>}
                <Button type="submit" icon={Check} disabled={form.processing}>I have given it back</Button>
            </form>
        </Card>
    );
}

function GiveBack({ bill, online, left, mayAgree, onBack }: { bill: BillFile; online: string; left: number; mayAgree: boolean; onBack: () => void }) {
    const form = useForm({ key: newKey(), amount: plain(left), reason: '' });
    return (
        <Card title="Give money back" note="It goes to the card or account it came from." className="mt-4 lg:max-w-3xl">
            <form onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bills/${bill.id}/online/${online}/back`, { onSuccess: onBack }); }} noValidate className="grid gap-4">
                <Field label="How much?" unit={`${land().moneyName}`} htmlFor="back-amount" error={form.errors.amount}><input id="back-amount" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Field label="Reason" htmlFor="reason" error={form.errors.reason}><input id="reason" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="For example: paid twice" /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Keep it</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{mayAgree ? 'Yes, give it back' : 'Ask for a yes'}</Button></div>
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

export default function Bill({ ways, own, claim, bill: b, payLink, mayGiveBack, mayReceive, mayCorrect, ...frame }: CentreFrame & { ways: PayHere[]; /** Null: not here. */ own: OwnSide | null; claim: string | null; bill: BillFile; payLink: { address: string; picture: string } | null; mayGiveBack: boolean; mayReceive: boolean; mayCorrect: boolean }) {
    const [asking, setAsking] = useState<string | null>(null);
    const payment = b.payments.find((p) => p.id === asking);
    const back = payment && b.online.back[payment.id];
    const [link] = useState(payLink);
    const shown = payLink ?? link;
    // While a patient is paying, look now and then. The code stays on the screen.
    const watching = b.open > 0 && (b.online.waits || !!shown);
    useEffect(() => {
        if (!watching) return;
        const timer = setInterval(() => router.reload({ only: ['bill'] }), 6000);
        return () => clearInterval(timer);
    }, [watching]);
    const headline = b.corrects ? `Takes back bill ${b.corrects.number}` : b.open > 0 ? (own && own.due < b.open ? (own.due > 0 ? `${money(b.open)} open, ${money(own.due)} from the patient` : `${money(b.open)} open`) : `${money(b.open)} to pay`) : b.open < 0 ? `Give ${money(-b.open)} back` : b.creditNote?.whole ? 'Cancelled' : b.creditNote ? 'Settled' : 'Paid in full';
    return (
        <CentreShell at="bills" title={`${b.corrects ? 'Credit note' : 'Bill'} ${b.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{headline}</h2><p className="mt-1 text-lg">{b.patient}, {day(b.day)}</p>{!b.corrects && <p className="mt-2"><BillPill state={b.state} /></p>}</div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                    <Button quiet onClick={() => router.visit(`/centre/patients/${b.patientId}`)}>File of the patient</Button>
                    {claim && <Button quiet onClick={() => router.visit(`/centre/claims/${claim}`)}>Claim</Button>}
                    {mayReceive && !b.corrects && !b.creditNote && <Button quiet icon={Send} onClick={() => router.post(`/centre/bills/${b.id}/send`, {}, { preserveScroll: true })}>Send to phone</Button>}
                    <Button quiet={b.open > 0} icon={Printer} onClick={() => router.visit(`/centre/bills/${b.id}/paper`)}>Print or save</Button>
                </div>
            </section>
            {asking === 'bill' && <Why title={`Cancel bill ${b.number}?`} note="A credit note takes the whole bill back. This cannot be undone. You can make a new bill." button="Yes, cancel the bill" url={`/centre/bills/${b.id}/cancel`} onBack={() => setAsking(null)} />}
            {back && <GiveBack bill={b} online={back.id} left={back.left} mayAgree={mayGiveBack} onBack={() => setAsking(null)} />}
            {payment && !back && <Why title={`Undo the payment of ${money(payment.amount)}?`} note="For a typing mistake, or when you gave the money back. Both lines stay." button="Yes, undo it" url={`/centre/bills/${b.id}/payments/${payment.id}/undo`} onBack={() => setAsking(null)} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    {own && !b.corrects && <OwnPartCard key={`${own.part?.amount}${own.state}`} id={b.id} open={b.open} s={own} may={mayReceive} />}
                    {mayReceive && !b.corrects && b.open > 0 && <Pay key={b.open} bill={b} ways={ways} />}
                    {mayReceive && !b.corrects && b.open < 0 && Object.values(b.online.back).every((o) => o.left === 0) && <HandBack key={b.open} bill={b} />}
                    {mayReceive && b.online.possible && <PayOnline bill={b} due={own?.due ?? b.open} link={shown} />}
                    <Card title="Payments">
                        {b.payments.length === 0 ? <p>None yet.</p> : (
                            <ul className="grid gap-3">
                                {b.payments.map((p) => (
                                    <li key={p.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line pb-3 last:border-0 last:pb-0">
                                        <span className="min-w-40 flex-1"><b>{p.local?.title ?? payWays[p.way]}</b>{p.undoes && ', undone'}<span className="block text-mute">Receipt {p.number}, {day(p.day)}, {p.by}</span>{p.local && <span className="block break-words">Code {p.local.code}</span>}{p.note && <span className="block">{p.note}</span>}</span>
                                        <b className="num text-xl">{money(p.amount)}</b>
                                        {mayReceive && (b.online.back[p.id]?.left ?? 0) > 0 && <Button quiet icon={Undo2} className="!min-h-11 !px-3 !text-base" onClick={() => { setAsking(p.id); window.scrollTo(0, 0); }} aria-label={`Give back the payment of ${money(p.amount)}`}>Give back</Button>}
                                        {mayCorrect && p.way !== 'online' && !p.undone && !p.undoes && <Button quiet icon={Undo2} className="!min-h-11 !px-3 !text-base" onClick={() => { setAsking(p.id); window.scrollTo(0, 0); }} aria-label={`Undo the payment of ${money(p.amount)}`}>Undo</Button>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    {b.online.refunds.length > 0 && <Card title="Money given back online"><ul className="grid gap-3">{b.online.refunds.map((r) => <li key={r.id} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-3 last:border-0 last:pb-0"><span className="flex-1"><b>{refundStates[r.state]}</b><span className="block text-mute">{r.reason}</span>{r.note && <span className="block">{r.note}</span>}</span><b className="num text-xl">{money(r.amount)}</b></li>)}</ul></Card>}
                </div>
                <Card title="What is on it" note={[b.details.doctor && `Treated by ${b.details.doctor}`, `made by ${b.details.madeBy}`].filter(Boolean).join(', ')}>
                    <ul className="grid gap-3">
                        {b.lines.map((l) => <li key={l.id} className="flex justify-between gap-3 border-b border-line pb-3"><span>{l.name}{Math.abs(l.quantity) > 1 && <span className="block text-mute">{Math.abs(l.quantity)} times {money(l.price)}</span>}</span><span className="tabular-nums">{money(l.price * l.quantity)}</span></li>)}
                    </ul>
                    {b.discount !== 0 && <p className="mt-3 flex justify-between gap-3"><span>Discount<span className="block text-mute">{b.details.discountReason}{b.details.approvedBy && `, agreed by ${b.details.approvedBy}`}</span></span><span>{money(-b.discount)}</span></p>}
                    <p className="mt-3 flex items-baseline justify-between"><b className="text-lg">Total</b><b className="num text-2xl">{money(b.total)}</b></p>
                    {b.vat !== 0 && <p className="flex justify-between text-mute"><span>VAT inside</span><span>{money(b.vat)}</span></p>}
                    {b.creditNote && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">{b.creditNote.whole ? 'Cancelled by' : `${money(b.creditNote.amount)} taken off by`} credit note {b.creditNote.number}: {b.creditNote.reason}</p>}
                    {b.creditNote && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/bills/${b.creditNote!.id}`)}>Open the credit note</Button>}
                    {b.corrects && <Button quiet className="mt-3 w-full" onClick={() => router.visit(`/centre/bills/${b.corrects!.id}`)}>Open bill {b.corrects.number}</Button>}
                    {b.package && !b.corrects && <Button quiet icon={Package} className="mt-4 w-full" onClick={() => router.visit('/centre/visit-packages')}>Visits paid ahead</Button>}
                    {mayCorrect && !b.package && !b.corrects && !b.creditNote && asking !== 'bill' && <Button quiet icon={Ban} className="mt-4 w-full" onClick={() => { setAsking('bill'); window.scrollTo(0, 0); }}>Cancel this bill</Button>}
                </Card>
            </div>
        </CentreShell>
    );
}
