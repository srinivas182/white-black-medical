import type { CertificateFile } from '@bwm/domain/delivery';
import { kindTitle } from '@bwm/domain/machines';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

const answers = { ok: 'Yes', no: 'No', not: 'Not needed' } as const;

/** One page for the file of the machine. */
export default function Certificate({ c, side }: { c: CertificateFile; side: 'centre' | 'vendor' }) {
    const facts: [string, string][] = [['Machine', c.product], ['Serial number', c.serial], ['Place', `${c.centre}\n${c.address}`], ...(c.order === null ? [] : [['Order', String(c.order)] as [string, string]]), [c.order === null ? 'Done on' : 'Set up on', c.at], ['Next service', c.next ? day(c.next) : 'Not set. Ask the vendor']];
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money">
            <Head title={`${c.kind ? 'Report' : 'Certificate'} ${c.number}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(c.order === null ? (side === 'centre' ? `/centre/machines/${c.machine}` : '/vendor/service') : side === 'centre' ? `/centre/store/orders/${c.orderId}` : `/vendor/orders/${c.orderId}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            {!c.signer && <p className="mb-5 border-2 border-ink p-3 text-center font-bold">The centre has not signed yet</p>}
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-k pb-5">
                <div className="min-w-0"><p className="font-head text-2xl font-bold break-words">{c.vendor}</p><p className="break-words">{c.company}</p><p>{c.phone}</p></div>
                <div className="sm:text-right"><h1 className="text-3xl">{c.kind ? `${kindTitle(c.kind)}: done and tested` : 'Set up and tested'}</h1><p>{c.kind ? 'Report' : 'Certificate'} {c.number}</p></div>
            </header>
            <dl className="grid gap-4 border-b border-line py-5 sm:grid-cols-2 print:grid-cols-2">{facts.map(([k, v]) => <div key={k} className="min-w-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words whitespace-pre-line">{v}</dd></div>)}</dl>
            <table className="my-5 w-full text-left"><caption className="mb-2 text-left font-head text-xl font-bold">What was checked</caption><thead className="sr-only"><tr><th>Check</th><th>Answer</th></tr></thead>
                <tbody>{c.checks.map((k) => <tr key={k.title} className="border-b border-line"><td className="py-2.5 pr-3 break-words">{k.title}</td><td className="py-2.5 text-right font-bold">{answers[k.answer]}</td></tr>)}</tbody></table>
            {c.reading && <p className="mb-3 break-words"><b>Measured:</b> {c.reading}</p>}
            {c.words && <p className="mb-3 break-words"><b>{c.kind ? 'What was done:' : 'Note:'}</b> {c.words}</p>}
            <footer className="mt-6 grid gap-6 break-inside-avoid sm:grid-cols-2 print:grid-cols-2">
                <div><p className="text-mute">Technician</p><p className="text-lg font-bold break-words">{c.worker}</p><p>{c.at}</p></div>
                <div><p className="text-mute">For the centre</p>{c.signer ? <><p className="text-lg font-bold break-words">{c.signer}</p><p>{c.how === 'code' ? 'With the code of the centre' : 'Signed on the page of the centre'}, {c.signed}</p></> : <p>Not signed yet</p>}</div>
            </footer>
            <p className="mt-6 text-mute">Written down by the technician of the vendor. It does not take the place of a licence, a radiation inspection or a calibration that the law or the maker asks for.</p>
        </main>
    );
}
