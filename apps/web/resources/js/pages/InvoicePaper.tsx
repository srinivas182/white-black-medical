import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { units, type InvoiceFile } from '@/kit/invoice';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The invoice of HQ to a centre, for the package and the add-ons. */
export default function InvoicePaper({ invoice: i, back }: { invoice: InvoiceFile; back: string }) {
    const { from, to, lines, vatRate, reason } = i.details;
    const name = i.corrects ? 'Credit note' : from.vat ? 'Tax invoice' : 'Invoice';
    const sign = i.corrects ? -1 : 1;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money">
            <Head title={`${name} ${i.number}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5">
                <div><p className="font-head text-2xl font-bold">{from.name}</p><p className="whitespace-pre-line">{from.address}</p>{from.vat && <p>VAT number {from.vat}</p>}</div>
                <div className="sm:text-right"><h1 className="text-3xl">{name}</h1><p>Number {i.number}</p><p>{day(i.day)}</p>{i.corrects ? <p>For invoice {i.corrects.number}</p> : <p>Pay until {day(i.due)}</p>}</div>
            </header>
            <section className="py-5"><p className="text-mute">For</p><p className="font-semibold">{to.name}</p>{to.address && <p className="whitespace-pre-line">{to.address}</p>}{to.vat && <p>VAT number {to.vat}</p>}</section>
            <ul aria-label="What is billed">{lines.map((l) => <li key={l.title} className="flex justify-between gap-4 border-t border-line py-2.5"><span><b>{l.title}</b><span className="block text-mute">{i.month}, {units(l)} × {money(l.price)}</span></span><span className="tabular-nums">{money(sign * l.amount)}</span></li>)}</ul>
            <dl className="ml-auto grid max-w-80 grid-cols-[1fr_auto] gap-x-6 gap-y-1.5 border-t-2 border-ink pt-3 tabular-nums">
                {from.vat && <><dt>Without VAT</dt><dd className="text-right">{money(i.total - i.vat)}</dd><dt>VAT {vatRate}%</dt><dd className="text-right">{money(i.vat)}</dd></>}
                <dt className="font-head text-xl font-bold">Total</dt><dd className="num text-right text-xl">{money(i.total)}</dd>
                {i.payments.map((p) => <div key={p.id} className="contents"><dt>{p.undoes ? 'Undone' : p.amount < 0 ? 'Given back' : 'Paid'}, {day(p.day)}</dt><dd className="text-right">{money(-p.amount)}</dd></div>)}
                {i.creditNote && <><dt>Credit note {i.creditNote.number}</dt><dd className="text-right">{money(-i.total)}</dd></>}
                {!i.corrects && <><dt className="font-bold">Still to pay</dt><dd className="text-right font-bold">{money(Math.max(0, i.open))}</dd></>}
            </dl>
            {i.corrects && <p className="mt-5">Reason: {reason}</p>}
            {!i.corrects && i.open > 0 && <section className="mt-7 rounded-2xl border border-line p-4"><p className="font-semibold">Pay by bank transfer to</p><p className="whitespace-pre-line">{from.bank}</p><p>Use as reference: invoice {i.number}</p></section>}
        </main>
    );
}
