import { findingWords, subjectTitle, type About, type Finding } from '@bwm/domain/inspect';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Paper { about: About; number: number; from: string; until: string; reportOn: string | null; today: string; centre: string; address: string | null; look: OwnLook; findings: Finding[] }

/** The written answer to the office. Printed and signed by hand. */
export default function InspectionAnswer({ paper: p, back }: { paper: Paper; back: string }) {
    return (
        <main className="mx-auto max-w-[50rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="control" style={ownStyle(p.look.colour)}>
            <Head title="Answer to the inspection" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <p className="mb-5 rounded-3xl bg-[#fff1cf] p-4 print:hidden"><b>Read it before you send it.</b> The words of the findings and of the repairs stand here as they were typed.</p>
            <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-5"><OwnLogo logo={p.look.logo} /><p className="min-w-0 break-words"><b>{p.centre}</b><span className="block whitespace-pre-line">{p.address}</span></p></header>
            <div className="mt-6 grid gap-4 text-lg break-words"><p>{day(p.today)}</p><p><b>{p.about.office}</b><span className="block">{p.about.name}</span></p>
                <h1 className="text-2xl">Our answer to the inspection of {day(p.from)}</h1>
                <p>{p.about.letter && `Your letter ${p.about.letter}. `}{p.about.law}. {p.reportOn ? `Your findings came on ${day(p.reportOn)}.` : ''} Here is what we have done about each finding.</p></div>
            {p.findings.length === 0 ? <p className="mt-5 text-lg">No findings are written down.</p> : <ol className="mt-5 grid gap-4">{p.findings.map((f) => <li key={f.id} className="break-inside-avoid border-b border-line pb-4"><p className="font-head text-lg font-bold">{f.number}. {subjectTitle(f.subject)}</p><p className="break-words whitespace-pre-line">{f.words}</p><p className="mt-1.5 break-words">{f.state === 'open' ? <b>Not finished. We repair it until {day(f.due)}.</b> : <><b>{findingWords[f.state].title === 'Closed' ? 'Closed' : 'Repaired'}{f.doneOn && `, ${day(f.doneOn)}`}.</b> {f.proof}</>}</p></li>)}</ol>}
            <p className="mt-12 border-t border-ink pt-2 sm:w-1/2">Name and signature of the person in charge</p>
        </main>
    );
}
