import type { PayHere } from '@bwm/domain/local-money';
import { payWays } from '@bwm/domain/bill';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { BillFile } from '@/kit/bill';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The paper the patient gets. Only the centre stands on it, never the platform. */
export default function BillPaper({ bill: b, look, ways }: { bill: BillFile; look: OwnLook; ways: PayHere[] }) {
    const d = b.details;
    const name = b.corrects ? 'Credit note' : d.vatNumber ? 'Tax invoice' : 'Invoice';
    const vatWord = (l: BillFile['lines'][number]) => (l.vatKind === 'exempt' ? 'Exempt' : `${l.vatRate}%`);
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="day" style={ownStyle(look.colour)}>
            <Head title={`${name} ${b.number}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/bills/${b.id}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className={`flex flex-wrap justify-between gap-5 border-b-2 pb-5 ${look.colour ? 'border-k' : 'border-ink'}`}>
                <div><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold">{d.centre}</p>{d.address && <p className="whitespace-pre-line">{d.address}</p>}{d.vatNumber && <p>VAT number {d.vatNumber}</p>}</div>
                <div className="sm:text-right"><h1 className="text-3xl">{name}</h1><p>Number {b.number}</p><p>{day(b.day)}</p>{b.corrects && <p>For bill {b.corrects.number}</p>}</div>
            </header>
            <section className="flex flex-wrap justify-between gap-5 py-5">
                <div><p className="text-mute">For</p><p className="font-semibold">{d.patient}</p><p>File {d.file}</p>{d.billTo && <p className="whitespace-pre-line">{d.billTo}</p>}</div>
                {d.medicalAid && <div><p className="text-mute">Medical aid</p><p className="font-semibold">{d.medicalAid.scheme}</p><p>Member {d.medicalAid.member}{d.medicalAid.dependant && `, code ${d.medicalAid.dependant}`}</p></div>}
                {d.doctor && <div><p className="text-mute">Treated by</p><p className="font-semibold">{d.doctor}</p></div>}
            </section>
            <ul aria-label="Services">
                {b.lines.map((l) => (
                    <li key={l.id} className="flex justify-between gap-4 border-t border-line py-2.5">
                        <span><span className="font-semibold">{l.name}</span><span className="block text-mute">{Math.abs(l.quantity)} × {money(l.price)}{l.discount !== 0 && `, discount ${money(Math.abs(l.discount))}`}{d.vatNumber && `, VAT ${vatWord(l)}: ${money(l.vat)}`}</span></span>
                        <span className="tabular-nums">{money(l.amount)}</span>
                    </li>
                ))}
            </ul>
            <dl className="ml-auto grid max-w-80 grid-cols-[1fr_auto] gap-x-6 gap-y-1.5 border-t-2 border-ink pt-3 tabular-nums">
                {d.vatNumber && <><dt>Without VAT</dt><dd className="text-right">{money(b.total - b.vat)}</dd><dt>VAT</dt><dd className="text-right">{money(b.vat)}</dd></>}
                <dt className="font-head text-xl font-bold">Total</dt><dd className="num text-right text-xl">{money(b.total)}</dd>
                {!b.corrects && b.payments.map((p) => <div key={p.id} className="contents"><dt>{p.undoes ? 'Undone, ' : ''}{p.local?.title ?? payWays[p.way]}, {day(p.day)}<span className="block text-mute">Receipt {p.number}{p.local && `, code ${p.local.code}`}</span></dt><dd className="text-right">{money(-p.amount)}</dd></div>)}
                {b.creditNote && <><dt>Credit note {b.creditNote.number}</dt><dd className="text-right">{money(-b.creditNote.amount)}</dd></>}
                {!b.corrects && <><dt className="font-bold">{b.open < 0 ? 'To give back' : 'Still to pay'}</dt><dd className="text-right font-bold">{money(Math.abs(b.open))}</dd></>}
            </dl>
            {b.corrects && <p className="mt-5">Reason: {d.reason}</p>}
            {!b.corrects && b.open > 0 && d.bank && <section className="mt-7 rounded-2xl border border-line p-4"><p className="font-semibold">Pay by bank transfer to</p><p className="whitespace-pre-line">{d.bank}</p><p>Use as reference: bill {b.number}</p></section>}
            {!b.corrects && b.open > 0 && ways.map((w) => <section key={w.id} className="mt-4 rounded-2xl border border-line p-4"><p className="font-semibold">Pay with {w.title}</p><p className="break-words">{w.numberName}: <b>{w.number}</b>, {w.name}</p><p>Write: bill {b.number}</p></section>)}
        </main>
    );
}
