import { money } from '@bwm/domain/place';
import type { CaseTold } from '@bwm/domain/stay-cases';
import { unitWords, type EstimateLine } from '@bwm/domain/stay-prices';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { at } from '@/kit/calls';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Paper { stay: string; look: OwnLook; centre: string; address: string | null; patient: { name: string; number: number }; by: string; made: string; cost: CaseTold }
const Lines = ({ title, lines, sum }: { title: string; lines: EstimateLine[]; sum: number }) => <section className="break-inside-avoid border-t border-line py-5"><h2 className="mb-2 text-xl">{title}</h2><ul>{lines.map((l) => <li key={l.name} className="flex justify-between gap-4 border-b border-line py-2"><span className="min-w-0 break-words">{l.name}<span className="block text-mute">{unitWords(l.unit, l.count)}, {money(l.cents)} each</span></span><span className="num whitespace-nowrap">{money(l.count * l.cents)}</span></li>)}</ul><p className="flex justify-between gap-4 py-2 text-lg font-bold"><span>Together</span><span className="num">{money(sum)}</span></p></section>;

/** The same numbers that the patient sees in the app, for somebody who wants paper. */
export default function CaseCosts({ paper: p }: { paper: Paper }) {
    const c = p.cost;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(p.look.colour)}>
            <Head title="What your stay costs" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${p.stay}/case`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><PaperHead look={p.look} centre={p.centre} address={p.address} /><div className="sm:text-right"><h1 className="text-3xl">What your stay costs</h1><p>An estimate of {at(p.made)}</p></div></header>
            <p className="py-5"><b className="font-head text-xl break-words">{p.patient.name}</b><span className="block">File {p.patient.number}</span></p>
            <div className="rounded-2xl bg-k-tint p-4 print:border print:border-ink"><p>You pay most likely</p><p className="num text-3xl font-bold">{c.least === c.most ? money(c.most) : `${money(c.least)} to ${money(c.most)}`}</p>{c.paid > 0 && <p>Your deposit of {money(c.paid)} is here already.</p>}</div>
            <div className="mt-5"><Lines title={`Until ${day(c.day)}`} lines={c.nowLines} sum={c.now} />{c.endLines && c.whole !== null && <Lines title={`Until ${day(c.end!)}, when you go home most likely`} lines={c.endLines} sum={c.whole} />}</div>
            {c.words && <p className="break-words"><b>Not in it:</b> {c.words}</p>}
            <p className="mt-5"><b>This is an estimate, not a bill and not a promise.</b> It changes when you stay longer or need something else. You stay as long as your doctors say. Please ask us when something is not clear.</p>
            <p className="mt-5 text-mute">Made by {p.by}.</p>
        </main>
    );
}
