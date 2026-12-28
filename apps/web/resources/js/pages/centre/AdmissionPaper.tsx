import type { KeptThing, MoneyLine } from '@bwm/domain/admissions';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { at } from '@/kit/admission';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { money } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Paper { id: string; look: OwnLook; centre: string; address: string | null; patient: { name: string; number: number }; made: string; by: string; money: MoneyLine[]; things: KeptThing[] }

/** The patient takes it along: deposits that came, and things that we keep. With room for names. */
export default function AdmissionPaper({ paper: p }: { paper: Paper }) {
    const here = p.money.reduce((n, m) => n + m.cents, 0);
    const sign = (words: string) => <p key={words} className="border-t border-ink pt-1.5">{words}</p>;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(p.look.colour)}>
            <Head title="Paper for the patient" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/admissions/${p.id}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><PaperHead look={p.look} centre={p.centre} address={p.address} /><div className="sm:text-right"><h1 className="text-3xl">What we keep for you</h1><p>{at(p.made)}</p></div></header>
            <p className="py-5"><b className="font-head text-xl break-words">{p.patient.name}</b><span className="block">File {p.patient.number}</span></p>
            {p.money.length > 0 && <section className="border-t border-line py-5"><h2 className="mb-3 text-xl">Deposit</h2><ul>{p.money.map((m) => <li key={m.id} className="flex justify-between gap-4 border-b border-line py-2"><span>D{m.number}, {at(m.at)}<span className="block text-mute">{m.bill ? (m.cents < 0 ? 'Went to a bill' : 'Came back from a bill') : m.cents < 0 ? 'Went back to you' : 'You paid'}, {m.way.toLowerCase()}. Written by {m.by}</span></span><span className="num whitespace-nowrap">{money(m.cents)}</span></li>)}</ul><p className="mt-3 flex justify-between text-xl font-bold"><span>Here now</span><span className="num">{money(here)}</span></p><p className="mt-2">What is left after the bill goes back to you.</p></section>}
            {p.things.length > 0 && <section className="border-t border-line py-5"><h2 className="mb-3 text-xl">Things that we keep</h2><ul>{p.things.map((t) => <li key={t.id} className="break-inside-avoid border-b border-line py-2 break-words"><b>{t.what}</b><span className="block text-mute">{t.back ? `Went back on ${at(t.back.at)} to: ${t.back.to}` : `Taken on ${at(t.at)} by ${t.by} and ${t.witness}`}</span></li>)}</ul></section>}
            <section className="grid gap-10 border-t border-line pt-14 sm:grid-cols-3">{['Patient', 'First person of the hospital', 'Second person of the hospital'].map(sign)}</section>
            <p className="mt-8 text-mute">Made by {p.by}. Keep this paper. Show it when you go home.</p>
        </main>
    );
}
