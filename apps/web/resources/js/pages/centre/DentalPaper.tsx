import { toothWords, type DentalPlan } from '@bwm/domain/specialists';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { day, money } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The plan on paper, in words that a patient understands. */
export default function DentalPaper({ plan: p, patient, centre }: { plan: DentalPlan; patient: { id: string; name: string; number: number }; centre: string }) {
    const items = p.items.filter((i) => i.state !== 'dropped');
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="centres">
            <Head title="Plan for your teeth" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/teeth/patients/${patient.id}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-4 border-b-2 border-ink pb-4"><div className="min-w-0"><p className="font-head text-2xl font-bold break-words">{centre}</p><p>{p.by}</p></div><div className="sm:text-right"><h1 className="text-3xl">Plan and price</h1><p>{p.offered && day(p.offered)}</p></div></header>
            <p className="py-4 text-lg">For <b>{patient.name}</b>, file {patient.number}. {p.title}.</p>
            <ul aria-label="What we plan">{items.map((i) => <li key={i.id} className="flex justify-between gap-4 border-t border-line py-2.5 break-inside-avoid"><span className="min-w-0 break-words"><b>Visit {i.step}: {i.title}</b>{i.tooth !== null && <span className="block">Tooth {i.tooth}, {toothWords(i.tooth)}</span>}{i.words && <span className="block">{i.words}</span>}</span><span className="tabular-nums">{money(i.price ?? 0)}</span></li>)}</ul>
            <p className="flex justify-between gap-4 border-t-2 border-ink pt-3 text-xl"><b>Together</b><b className="tabular-nums">{money(p.total)}</b></p>
            {p.until && <p className="mt-1">This price holds until {day(p.until)}. If something else is found on the way, we ask you first.</p>}
            <section className="mt-5 break-inside-avoid"><h2 className="text-xl">What else is possible</h2><p className="whitespace-pre-line">{p.other}</p></section>
            <section className="mt-4 break-inside-avoid"><h2 className="text-xl">What can go wrong</h2><p className="whitespace-pre-line">{p.risks}</p></section>
            <p className="mt-5">You can say no, or stop at any time. Ask as much as you like.</p>
            <div className="mt-12 grid gap-10 sm:grid-cols-2 print:grid-cols-2 break-inside-avoid"><p className="border-t-2 border-ink pt-2">Signature of the patient, or of who decides</p><p className="border-t-2 border-ink pt-2">Date</p></div>
        </main>
    );
}
