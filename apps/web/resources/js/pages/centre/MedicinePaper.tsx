import { allergyText } from '@bwm/domain/hospital-day';
import { forms, schedules } from '@bwm/domain/script';
import { orderWords, type MedicineSheet } from '@bwm/domain/stay-medicines';
import { cssText } from '@bwm/domain/ward-paper';
import { router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { at } from '@/kit/calls';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { usePageCss } from '@/kit/wardpaper';

/** The medicine list to sign by hand, and to lie in the file when there is no network. */
export default function MedicinePaper({ sheet: s, ...frame }: CentreFrame & { sheet: MedicineSheet }) {
    usePageCss(`@page { size: A4; margin: 14mm 12mm 16mm; @bottom-left { content: ${cssText(`${s.patient.name}, born ${day(s.patient.birthDate)}, file ${s.patient.number}. As it was on ${at(s.at)}`)}; font: 9pt sans-serif; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }`);
    return (
        <CentreShell at="beds" title="Medicine list to print" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${s.id}/medicines`)}>Medicines</Button><Button icon={Printer} onClick={() => window.print()}>Print</Button></div>
            <article aria-label="Medicine list" className="rounded-3xl border border-line bg-white p-5 print:border-0 print:p-0">
                <header className="flex flex-wrap items-end justify-between gap-4 border-b-2 border-ink pb-3"><div className="min-w-0"><p className="break-words">{frame.centre.name}</p><h2 className="text-3xl break-words">{s.patient.name}</h2><p>Born {day(s.patient.birthDate)}, file {s.patient.number}. {s.place}</p></div><p className="font-head text-lg font-bold">As it was on {at(s.at)}</p></header>
                <p className="border-b border-line py-2.5 break-words"><b>Allergies:</b> {allergyText(s.allergies)}</p>
                <p className="border-b border-line py-2.5">A line without a signature by hand or an electronic one does not count. This is not the paper for giving medicines.</p>
                {s.medicines.length === 0 && <p className="py-6 text-lg">No medicine stands here.</p>}
                <ol>{s.medicines.map((m, i) => <li key={m.id} className="grid break-inside-avoid gap-2 border-b-2 border-ink py-3 sm:grid-cols-[2fr_1fr] print:grid-cols-[2fr_1fr]">
                    <div className="min-w-0"><h3 className="text-xl break-words">{i + 1}. {m.name} {m.strength}</h3><p className="text-lg break-words">{orderWords(m)}{m.spelled && ` (${m.spelled})`}</p><p className="break-words">{forms[m.form].title}, {schedules[m.schedule].title}. From {day(m.from)}{m.until ? ` to ${day(m.until)}` : ''}. {m.words}</p>{m.same.length > 0 && <p className="font-bold">SAME WORD IN THE ALLERGIES: {m.same.join(', ')}</p>}</div>
                    <div><p>{m.by}, {at(m.at)}</p>{m.signed.way === 'service' ? <p>Signed electronically{m.signed.by && `, ${m.signed.by}`}</p> : <><p className="mt-7 border-t border-ink">Signature of the doctor</p>{m.signed.way === 'practice' && <p>Electronic signature for practice only</p>}</>}</div></li>)}</ol>
            </article>
        </CentreShell>
    );
}
