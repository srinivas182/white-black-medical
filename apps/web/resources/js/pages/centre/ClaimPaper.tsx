import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Packet {
    id: string; bill: number; day: string; centre: { name: string; address: string | null; practice: string; vat: string | null; bank: string | null }; person: { name: string; practice: string; registration: string };
    aid: { scheme: string; plan: string; member: string; dependant: string }; member: string; patient: { name: string; file: number }; codes: string[]; lines: { name: string; code: string; quantity: number; cents: number; vat: number }[];
    total: number; vat: number; auth: string; referral: string;
}

/** The claim on paper: what the law asks for, and nothing more. Only the centre stands on it. */
export default function ClaimPaper({ claim: c, look }: { claim: Packet; look: OwnLook }) {
    const facts = (title: string, rows: [string, string | number | null][]) => <section className="min-w-0"><h2 className="mb-1 text-lg">{title}</h2><dl className="grid gap-1">{rows.filter(([, v]) => v !== '' && v !== null).map(([k, v]) => <div key={k} className="flex flex-wrap gap-x-2"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></section>;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="day" style={ownStyle(look.colour)}>
            <Head title={`Claim for bill ${c.bill}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/claims/${c.id}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className={`flex flex-wrap justify-between gap-5 border-b-2 pb-5 ${look.colour ? 'border-k' : 'border-ink'}`}>
                <div><OwnLogo logo={look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold">{c.centre.name}</p>{c.centre.address && <p className="whitespace-pre-line">{c.centre.address}</p>}<p>Practice number {c.centre.practice}</p>{c.centre.vat && <p>VAT number {c.centre.vat}</p>}</div>
                <div className="sm:text-right"><h1 className="text-3xl">Claim</h1><p>Account {c.bill}</p><p>Treated on {day(c.day)}</p></div>
            </header>
            <div className="grid gap-5 py-5 sm:grid-cols-2">
                {facts('Medical aid', [['Name', c.aid.scheme], ['Plan', c.aid.plan], ['Member number', c.aid.member], ['Main member', c.member], ['Dependant code', c.aid.dependant]])}
                {facts('Patient', [['Name', c.patient.name], ['File', c.patient.file]])}
                {facts('Treated by', [['Name', c.person.name], ['Practice number', c.person.practice], ['Registration', c.person.registration]])}
                {facts('Codes', [['Diagnosis', c.codes.join(', ')], ['Number of the yes', c.auth], ['Sent by', c.referral]])}
            </div>
            <ul aria-label="Services">{c.lines.map((l, i) => <li key={i} className="flex justify-between gap-4 border-t border-line py-2.5"><span className="min-w-0 break-words"><b>{l.code}</b> {l.name}<span className="block text-mute">{l.quantity} ×, diagnosis {c.codes.join(', ')}</span></span><span className="tabular-nums">{money(l.cents)}</span></li>)}</ul>
            <p className="flex justify-between border-t-2 border-ink pt-3 font-head text-xl font-bold"><span>Total</span><span className="num">{money(c.total)}</span></p>
            {c.centre.bank && <section className="mt-7 rounded-2xl border border-line p-4"><p className="font-semibold">Please pay straight to</p><p className="whitespace-pre-line">{c.centre.bank}</p><p>Reference: account {c.bill}</p></section>}
        </main>
    );
}
