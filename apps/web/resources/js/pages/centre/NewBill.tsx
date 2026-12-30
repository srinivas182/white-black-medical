import { land } from '@bwm/domain/place';
import { newKey, readDiscount } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { Banknote, CreditCard, Minus, Plus, ReceiptText } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

type Payer = 'cash' | 'medical_aid';
interface Props extends CentreFrame {
    visit: { id: string; service: string; person: string; /** Written down by the care team in this visit. */ done: Record<string, number>; /** From a plan the patient said yes to, one price for each time. */ agreed: Record<string, number[]> } | null;
    /** People in the emergency department now whom nobody has put into a file. */ unnamed: number;
    /** After an emergency: what the care team wrote. */ after: { id: string; number: number; done: Record<string, number>; payer: Payer } | null;
    patient: { id: string; name: string; number: number; payer: Payer; medicalAid: string | null };
    doctors: { id: string; name: string }[];
    services: { id: string; name: string; prices: Record<Payer, Record<string, number | null>> }[];
    freeDiscount: number; addressAbove: number | null;
}

export default function NewBill({ visit, after, unnamed, patient, doctors, services, freeDiscount, addressAbove, ...frame }: Props) {
    const [count, setCount] = useState<Record<string, number>>(visit ? { [visit.service]: 1, ...visit.done } : after?.done ?? {});
    const form = useForm({ key: newKey(), payer: after ? (after.payer === 'medical_aid' && patient.medicalAid ? 'medical_aid' : 'cash') : patient.payer, doctor: visit?.person ?? doctors.find((d) => d.id === frame.me.id)?.id ?? (doctors.length === 1 ? doctors[0]!.id : ''), discount: '', reason: '', bill_to: '' });
    const { data, errors } = form;
    const price = (s: Props['services'][number]) => s.prices[data.payer][data.doctor] ?? s.prices[data.payer][''] ?? null;
    const chosen = services.filter((s) => (count[s.id] ?? 0) > 0);
    // The server does the same: see app/Teeth/AgreedPrices.php.
    const agreed = (s: Props['services'][number]) => (data.payer === patient.payer ? visit?.agreed[s.id] ?? [] : []);
    const sum = (s: Props['services'][number]) => { const plan = agreed(s).slice(0, count[s.id] ?? 0); return plan.reduce((a, b) => a + b, 0) + ((count[s.id] ?? 0) - plan.length) * (price(s) ?? 0); };
    const before = chosen.reduce((all, s) => all + sum(s), 0);
    const discount = readDiscount(data.discount, before);
    const total = before - (discount ?? 0);
    const must = (discount ?? 0) > 0 && (discount! * 100) / before > freeDiscount;
    const change = (id: string, by: number) => { setCount((c) => ({ ...c, [id]: Math.min(99, Math.max(0, (c[id] ?? 0) + by)) })); form.clearErrors(); };
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, visit: visit?.id, after: after?.id, lines: chosen.map((s) => ({ service: s.id, quantity: count[s.id] })), expected: total }));
        form.post(`/centre/patients/${patient.id}/bill`, { preserveState: true });
    };
    const noLines = (errors as Record<string, string>).lines;

    return (
        <CentreShell at="bills" title="Bills" frame={frame}>
            {unnamed > 0 && !after && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>{unnamed === 1 ? 'Somebody without a file is' : `${unnamed} people without a file are`} in the emergency department now.</b> Could it be {patient.name}? Then care comes first: make no bill.</p>}
            <form onSubmit={save} noValidate className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title={`Bill for ${patient.name}`} note={`File ${patient.number}. ${after ? `Emergency number ${after.number}. What the care team wrote down is filled in. Check it.` : visit && Object.keys(visit.done).length ? 'What the care team wrote down is filled in. Check it.' : 'Tap what was done today.'}`} className="lg:p-7">
                    <ul className="grid gap-2.5" aria-label="Services">
                        {services.map((s) => {
                            const p = price(s);
                            const n = count[s.id] ?? 0;
                            return (
                                <li key={s.id} className={`flex items-center gap-3 rounded-2xl border-2 p-3 ${n ? 'border-k bg-k-tint' : 'border-line'}`}>
                                    <span className="min-w-0 flex-1"><b className="font-head text-lg">{s.name}</b><span className="block text-mute">{p === null ? 'No price yet' : money(p)}</span>{agreed(s).length > 0 && n > 0 && <span className="block font-semibold">{agreed(s).slice(0, n).every((a) => a === p) ? 'As in the plan' : `Agreed in the plan: ${[...new Set(agreed(s).slice(0, n))].map(money).join(', ')}`}</span>}</span>
                                    {p !== null && (n === 0
                                        ? <Button quiet icon={Plus} className="!px-3.5" onClick={() => change(s.id, 1)} aria-label={`Add ${s.name}`} />
                                        : <span className="flex items-center gap-1.5"><Button quiet icon={Minus} className="!px-3" onClick={() => change(s.id, -1)} aria-label={`One ${s.name} less`} /><b className="num min-w-6 text-center text-xl" aria-live="polite">{n}</b><Button quiet icon={Plus} className="!px-3" onClick={() => change(s.id, 1)} aria-label={`One ${s.name} more`} /></span>)}
                                </li>
                            );
                        })}
                    </ul>
                    {services.length === 0 && <p>No services yet. The owner adds them under Prices.</p>}
                    {noLines && <p role="alert" className="mt-2 font-semibold text-bad">{noLines}</p>}
                </Card>
                <div className="grid gap-4 lg:sticky lg:top-4">
                    <Card title="Who and how">
                        <div className="grid gap-4">
                            <div className="grid gap-2.5" role="group" aria-label="Who pays?">
                                <Choice on={data.payer === 'cash'} onPick={() => form.setData('payer', 'cash')} title="The patient" icon={Banknote} area="money" />
                                {patient.medicalAid && <Choice on={data.payer === 'medical_aid'} onPick={() => form.setData('payer', 'medical_aid')} title="Medical aid" note={patient.medicalAid} icon={CreditCard} area="support" />}
                            </div>
                            <Field label="Treated by" htmlFor="doctor" error={errors.doctor}><select id="doctor" value={data.doctor} onChange={(e) => form.setData('doctor', e.target.value)}><option value="">Not on the bill</option>{doctors.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</select></Field>
                            <Field label="Discount" unit={`${land().moneyName} or %`} htmlFor="discount" error={discount === null ? 'Type it like 50 or 10%, not more than the bill.' : undefined}><input id="discount" autoComplete="off" value={data.discount} onChange={(e) => form.setData('discount', e.target.value)} placeholder="None" /></Field>
                            {!!discount && <Field label="Reason for the discount" htmlFor="reason" error={errors.reason}><input id="reason" autoComplete="off" value={data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="For example: pensioner" /></Field>}
                            {addressAbove !== null && total > addressAbove && <Field label="Address of the patient" htmlFor="bill_to" error={errors.bill_to}><textarea id="bill_to" rows={2} value={data.bill_to} onChange={(e) => form.setData('bill_to', e.target.value)} /><p className="mt-1.5 text-mute">The law asks for it on a bill above {money(addressAbove)} with VAT.</p></Field>}
                        </div>
                    </Card>
                    <section className="hero rounded-3xl p-5" aria-live="polite">
                        {!!discount && <p className="flex justify-between"><span>Discount</span><b>{money(-discount)}</b></p>}
                        <p className="flex items-baseline justify-between"><span className="text-lg">To pay</span><b className="num text-4xl">{money(total)}</b></p>
                        {must && !frame.can.team && <p className="mt-2">The owner or practice manager must agree to this discount first.</p>}
                        <Button type="submit" icon={ReceiptText} className="mt-3 w-full" disabled={form.processing || chosen.length === 0 || discount === null}>{must && !frame.can.team ? 'Ask for the discount' : 'Make the bill'}</Button>
                        <Button quiet className="mt-2.5 w-full" onClick={() => router.visit(after ? `/centre/after-care/${after.id}` : `/centre/patients/${patient.id}`)}>Back</Button>
                    </section>
                </div>
            </form>
        </CentreShell>
    );
}
