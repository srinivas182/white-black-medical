import type { AfterPaper } from '@bwm/domain/after-care';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { at } from '@/kit/calls';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** For whoever pays. When, and what stands on the price list. Never why somebody came. */
export default function AfterCarePaper({ paper: p }: { paper: AfterPaper }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="day">
            <Head title={`Emergency number ${p.number}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/after-care/${p.id}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save</Button></div>
            <p className="mb-6 rounded-2xl bg-[#fff1cf] p-3.5 print:hidden"><b>Whom do you give it to?</b> What was done can tell something about the illness. Give it only to somebody for whom the patient has said yes, or whom a law names. An employer often needs only the times.</p>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><p className="font-head text-2xl font-bold break-words">{p.centre}</p><div className="sm:text-right"><h1 className="text-3xl">Times of an emergency</h1><p>Number {p.number}</p><p>Printed {at(p.printed)}</p></div></header>
            <section className="py-5"><p className="text-mute">Patient</p><p className="text-xl font-semibold break-words">{p.name}</p>{p.patient ? <p>Born {day(p.patient.born)}, file {p.patient.file}</p> : <p>Nobody knows yet who this is.</p>}</section>
            <dl className="grid gap-2 border-t border-line py-4">{p.times.map((t) => <div key={t.what} className="flex flex-wrap justify-between gap-x-6 border-b border-line pb-2"><dt>{t.what}</dt><dd className="font-semibold tabular-nums">{at(t.at)}</dd></div>)}</dl>
            <section className="py-4"><h2 className="text-xl">What was done</h2>{p.done.length ? <ul className="mt-2">{p.done.map((d) => <li key={d.name} className="flex justify-between gap-4 border-b border-line py-2"><span className="break-words">{d.name}</span><span className="tabular-nums">{d.many}</span></li>)}</ul> : <p className="mt-2">Nothing is written down.</p>}</section>
            <section className="rounded-2xl border border-line p-4"><p className="font-semibold">{p.by === null ? 'Nobody has written yet if it was an emergency.' : p.emergency ? 'Written by the care team: it was an emergency.' : 'Written by the care team: it was no emergency.'}</p>{p.by && <p>{p.by.name}, {p.by.job}, {at(p.by.at)}</p>}<p className="mt-8 border-t border-ink pt-1 text-mute">Signature, if somebody asks for it</p></section>
            <p className="mt-5 text-mute">The illness does not stand here. Whoever needs it asks the patient for a yes, and then the doctor.</p>
        </main>
    );
}
