import { kindWords, type Paper } from '@bwm/domain/employers';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The paper itself. It says what somebody can do at work, never why. */
export default function FitPaper({ paper: p, look, back }: { paper: Paper; look: OwnLook; back: string }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(look.colour)}>
            <Head title={`Paper ${p.number}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><PaperHead look={look} centre={p.centre} address={p.address} /><div className="sm:text-right"><h1 className="text-3xl">Fit for work</h1><p>Number {p.number}</p><p>{day(p.at.slice(0, 10))}</p></div></header>
            <dl className="grid gap-4 py-6 text-lg sm:grid-cols-2"><div><dt className="text-mute">Person</dt><dd className="font-semibold break-words">{p.worker}</dd></div><div><dt className="text-mute">Employer</dt><dd className="font-semibold break-words">{p.employer}</dd></div><div className="sm:col-span-2"><dt className="text-mute">Work</dt><dd className="font-semibold break-words">{p.job}</dd></div></dl>
            <section className="rounded-2xl border-2 border-ink p-5"><h2 className="text-2xl">{kindWords[p.kind].title}</h2><p className="mt-1 text-lg">{kindWords[p.kind].words}</p>{p.limits && <p className="mt-3 text-lg break-words"><b>Must not do:</b> {p.limits}</p>}{p.until && <p className="mt-3 text-lg"><b>{p.kind === 'unfit' ? 'Not fit until and with' : p.kind === 'limits' ? 'The limits count until' : 'Look again on'}</b> {day(p.until)}</p>}</section>
            <p className="mt-6 text-lg"><b>{p.doctor}</b><span className="block">Registration {p.registration}</span></p>
            <p className="mt-6 border-t border-line pt-4 text-mute">Signed on the computer on {day(p.at.slice(0, 10))}, {p.at.slice(11)}. This paper names no illness. The employer gets it only after a yes of the person. Whoever wants to know if it is real can call the centre and say the number.</p>
        </main>
    );
}
