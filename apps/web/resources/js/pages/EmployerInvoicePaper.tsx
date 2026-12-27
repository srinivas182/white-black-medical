import type { GroupInvoice } from '@bwm/domain/employers';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Printer, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { WordsForm } from '@/kit/special';
import { Button, Card, Field, Notice } from '@/kit/ui';

function Paid({ id, first, today }: { id: string; first: string; today: string }) {
    const form = useForm({ day: today, seen: false });
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/employers/invoices/${id}/paid`); }}>
            <Field label="Day on which the money came" htmlFor="paid-day" error={form.errors.day}><input id="paid-day" type="date" min={first} max={today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.seen} onChange={(e) => { form.setData('seen', e.target.checked); form.clearErrors('seen'); }} /><span>I saw the whole amount in the account</span></label>
            {form.errors.seen && <p role="alert" className="font-semibold text-bad">{form.errors.seen}</p>}
            <Button type="submit" icon={BadgeCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing}>It is paid</Button>
        </form>
    );
}

/** One invoice for a month. How many, never who. */
export default function EmployerInvoicePaper({ invoice: i, look, back, may }: { invoice: GroupInvoice; look: OwnLook; back: string; may: { today: string } | null }) {
    const [undo, setUndo] = useState(false);
    const d = i.details;
    const name = i.credit ? 'Credit note' : d.vatNumber ? 'Tax invoice' : 'Invoice';
    const sign = i.credit ? -1 : 1;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(look.colour)}>
            <Head title={`${name} E${i.credit?.number ?? i.number}`} />
            <div className="print:hidden"><Notice message={useMessage()} /><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
                {may && !i.credit && !i.paidOn && <Card title="Has the money come?" className="mb-6">{undo ? <WordsForm path={`/centre/employers/invoices/${i.id}/credit`} name="words" label="Why do you take it back?" button="Take it back" onDone={() => setUndo(false)} /> : <><Paid id={i.id} first={i.day} today={may.today} /><Button quiet icon={Undo2} className="mt-3" onClick={() => setUndo(true)}>The invoice is wrong</Button></>}</Card>}</div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><div><PaperHead look={look} centre={d.centre} address={d.address} />{d.vatNumber && <p>VAT number {d.vatNumber}</p>}</div>
                <div className="sm:text-right"><h1 className="text-3xl">{name}</h1><p>Number E{i.credit?.number ?? i.number}</p><p>{day(i.credit?.day ?? i.day)}</p>{i.credit ? <p>For invoice E{i.number} of {day(i.day)}</p> : <p>Pay until {day(i.due)}</p>}</div></header>
            <section className="py-5"><p className="text-mute">For</p><p className="font-semibold">{d.employer}</p>{d.employerAddress && <p className="whitespace-pre-line">{d.employerAddress}</p>}{d.employerVat && <p>VAT number {d.employerVat}</p>}</section>
            <ul aria-label="What is billed">{i.lines.map((l) => <li key={`${l.day}${l.name}${l.cents}`} className="flex justify-between gap-4 border-t border-line py-2.5"><span className="min-w-0 break-words"><b>{l.name}</b><span className="block text-mute">{day(l.day)}, {l.many} {l.many === 1 ? 'person' : 'people'} × {money(l.cents)}{d.vatNumber && `, VAT ${l.vat_rate / 100}%`}</span></span><span className="tabular-nums">{money(sign * l.amount)}</span></li>)}</ul>
            <dl className="ml-auto grid max-w-80 grid-cols-[1fr_auto] gap-x-6 gap-y-1.5 border-t-2 border-ink pt-3 tabular-nums">{d.vatNumber && <><dt>Without VAT</dt><dd className="text-right">{money(sign * (i.total - i.vat))}</dd><dt>VAT</dt><dd className="text-right">{money(sign * i.vat)}</dd></>}<dt className="font-head text-xl font-bold">Total</dt><dd className="num text-right text-xl">{money(sign * i.total)}</dd>{i.paidOn && <><dt>Paid</dt><dd className="text-right">{day(i.paidOn)}</dd></>}</dl>
            {i.credit && <p className="mt-5 break-words">Reason: {i.credit.why}</p>}
            {!i.credit && !i.paidOn && <section className="mt-7 rounded-2xl border border-line p-4"><p className="font-semibold">Pay by bank transfer to</p><p className="whitespace-pre-line">{d.bank}</p><p>Use as reference: E{i.number}</p></section>}
            <p className="mt-5 text-mute">Names of people do not stand on this paper.</p>
        </main>
    );
}
