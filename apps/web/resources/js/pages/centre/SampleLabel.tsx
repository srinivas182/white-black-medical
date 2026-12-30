import { theatreSides } from '@bwm/domain/theatre';
import type { Sample } from '@bwm/domain/theatre-count';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { clock } from '@/kit/count';
import { Bars } from '@/kit/lab';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** One label. The side stands there in full words, never as one letter. */
export default function SampleLabel({ sample: s }: { sample: Sample & { born: string | null; operation: string; all: number } }) {
    return (
        <main className="mx-auto max-w-[40rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Label of a sample" />
            <div className="print:hidden"><h1 className="mb-4 text-3xl">Label for sample {s.number}</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/theatre/${s.case}/count`)}>Count and samples</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print</Button></div></div>
            <section aria-label="Label" className="rounded-2xl border-2 border-ink p-4 print:rounded-none print:border-0 print:p-1">
                <p className="font-head text-2xl font-bold break-words">{s.patient}</p>
                <p className="text-xl font-bold">{s.born ? `Born ${day(s.born)}` : 'Birth date not known'}{s.file !== null && `, file ${s.file}`}</p>
                <Bars code={s.code} className="my-2 h-16 w-full" />
                <p className="text-lg">{s.code}</p>
                <p className="mt-1 flex flex-wrap items-baseline justify-between gap-x-4"><b className="font-head text-xl">Sample {s.number} of {s.all}</b><b className="font-head text-2xl uppercase">{theatreSides[s.side]}</b></p>
                <p className="text-lg break-words">{s.what}{s.keep && `. ${s.keep}`}</p>
                <p>{clock(s.at)}. {s.by} with {s.second}</p>
            </section>
            <p className="mt-4 text-mute print:hidden">Read name, birth date, what it is and the side aloud before you stick it on the pot, not on the lid. In the printer, choose the size of your label paper and no margins.</p>
        </main>
    );
}
