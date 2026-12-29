import type { StayNews } from '@bwm/domain/family-news';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** Empty boxes, and room for a signature. Nothing is ticked before the patient does it. */
export default function FamilyPaper({ news: n, paper }: { news: StayNews; paper: { centre: string; look: OwnLook; address: string | null } }) {
    const box = (words: string) => <span key={words} className="flex items-center gap-2.5"><span aria-hidden className="inline-block size-5 shrink-0 border-2 border-ink" />{words}</span>;
    const line = (words: string) => <p key={words} className="border-t border-ink pt-1.5">{words}</p>;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(paper.look.colour)}>
            <Head title="Who may be told" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${n.id}/family`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="border-b-2 border-ink pb-5"><PaperHead look={paper.look} centre={paper.centre} address={paper.address} /><h1 className="mt-5 text-3xl">Who may be told while I am here?</h1><p className="mt-1"><b>{n.patient.name}</b>, born {day(n.patient.birthDate)}, file {n.patient.number}</p></header>
            <p className="py-4">I decide. Without my yes the hospital tells nobody, not even that I am here. It never writes about my illness or my results. I can take this back at any time, and it counts at once.</p>
            {[1, 2].map((i) => <section key={i} className="grid break-inside-avoid gap-8 border-t border-line py-6 pt-12"><div className="grid gap-6 sm:grid-cols-3">{['Name', 'Phone', 'Who is it?'].map(line)}</div><div className="grid gap-2">{['May know that I am here, and when to visit', 'May know when I go home', 'May read a short word from the ward'].map(box)}</div></section>)}
            <section className="grid gap-10 border-t border-line pt-16 sm:grid-cols-3">{['Signature of the patient', 'Day', 'Who was there from the hospital'].map(line)}</section>
            <p className="mt-8 text-mute">These words are a draft. A lawyer of the hospital has to read them before they are used with real patients.</p>
        </main>
    );
}
