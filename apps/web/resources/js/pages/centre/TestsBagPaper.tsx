import { keeps, shownSample, tubes, type BagPage, type SampleRow } from '@bwm/domain/lab';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

type Line = SampleRow & { born: string; reason: string; order: number; registration: string; practice: string };
type Paper = Omit<BagPage, 'samples'> & { samples: Line[]; centre: { name: string; address: string; phone: string }; packedBy: string };

export default function TestsBagPaper({ paper: p, picture, address }: { paper: Paper; picture: string; address: string }) {
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="setup">
            <Head title="Paper for the bag" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/tests/bags/${p.id}`)}>Back</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print</Button></div>
            <article className="rounded-3xl border-[1.5px] border-line bg-white p-5 sm:p-8 print:rounded-none print:border-0 print:p-0">
                <header className="flex flex-wrap items-start justify-between gap-5 border-b-2 border-ink pb-4">
                    <div className="min-w-60 flex-1"><h1 className="text-3xl break-words">{p.samples.length} {p.samples.length === 1 ? 'sample' : 'samples'} for {p.lab.name}</h1><p className="mt-2 text-xl font-bold">{keeps[p.keep]}</p><p className="mt-2 break-words whitespace-pre-line">{p.centre.name}{p.centre.address && `\n${p.centre.address}`}{p.centre.phone && `\n${p.centre.phone}`}</p><p className="mt-2 break-words">Packed by {p.packedBy}, {when(p.sent)}. Taken along by {p.carrier}.</p></div>
                    {picture && <div className="max-w-64"><div aria-hidden className="size-36 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: picture }} /><p className="mt-1 font-bold">Tell us what came</p><p className="break-words">Scan this, or open {address.replace(/^https?:\/\//, '')} and type <b className="whitespace-nowrap">{shownSample(p.code)}</b></p></div>}
                </header>
                <ol className="mt-4 grid gap-3">{p.samples.map((s) => (
                    <li key={s.id} className="border-b border-line pb-3 break-inside-avoid">
                        <p className="flex flex-wrap justify-between gap-x-4 text-lg"><b className="break-words">{s.patient}, born {day(s.born)}</b><b>{shownSample(s.code, s.sticker)}</b></p>
                        <p className="break-words"><b>{s.tests.join(', ')}</b>{s.urgent && <b>. URGENT</b>}</p>
                        <p className="break-words">{tubes[s.tube]}, taken {s.taken && when(s.taken)} by {s.takenBy}.{s.due && ` Needed before ${when(s.due)}.`}</p>
                        <p className="break-words">Asked by {s.by}{s.registration && `, ${s.registration}`}{s.practice && `, practice ${s.practice}`}. {s.reason}</p>
                    </li>
                ))}</ol>
                <p className="mt-4">Health information. Only for the laboratory. Found this bag? Call {p.centre.phone || p.centre.name}.</p>
            </article>
        </main>
    );
}
