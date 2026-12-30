import type { NextReport } from '@bwm/domain/after-home';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { ReportWords } from '@/kit/afterhome';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** For the hand of the patient. Whoever gets the paper decides who reads it. */
export default function NextPaper({ back, report: r, patient: p, from, gone, paper }: { back: string; report: NextReport; patient: { name: string; birthDate: string; number: number }; from: string | null; gone: string | null; paper: { centre: string; look: OwnLook; address: string | null } }) {
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" style={ownStyle(paper.look.colour)}><Head title="Report for the next doctor" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button icon={Printer} onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="mb-5 border-b-2 border-ink pb-4"><PaperHead look={paper.look} centre={paper.centre} address={paper.address} /><h1 className="mt-4 text-3xl break-words">Report for the next doctor</h1><p className="mt-1 text-lg"><b>{p.name}</b>, born {day(p.birthDate)}, file {p.number}</p>{from && <p>In hospital from {day(from)}{gone && ` until ${day(gone)}`}</p>}</header>
            <ReportWords r={r} />
            <p className="mt-6 border-t-2 border-ink pt-3">Signed by {r.signed!.by}, {day(r.signed!.at.slice(0, 10))}. Give this paper to the patient, or to a doctor whom the patient has named.</p>
        </main>
    );
}
