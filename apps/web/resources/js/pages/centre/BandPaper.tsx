import { shownBand, type BandPaper as Band } from '@bwm/domain/admissions';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Bars } from '@/kit/lab';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { Button, Notice } from '@/kit/ui';

/** The strip for the wrist, for any printer. Name, birth date, file and a chance code. Nothing about an illness, an allergy or a ward. */
export default function BandPaper({ band: b }: { band: Band }) {
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Band" />
            <div className="print:hidden"><Notice message={useMessage()} /><h1 className="mb-4 text-3xl">The band</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/admissions/${b.id}`)}>Back</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print</Button></div></div>
            <section aria-label="Band" className="grid items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-ink bg-white p-4 sm:grid-cols-[1fr_16rem] print:h-[25mm] print:w-[250mm] print:grid-cols-[1fr_80mm] print:rounded-none print:border print:border-dashed print:px-[4mm] print:py-[2mm]">
                <div className="min-w-0">{b.known ? <><p className="font-head text-2xl leading-tight font-bold break-words print:text-[16pt]">{b.name}</p><p className="text-lg print:text-[11pt]"><b>Born {day(b.born)}</b>, file {b.file}</p></> : <><p className="font-head text-2xl leading-tight font-bold print:text-[16pt]">NOT KNOWN YET</p><p className="text-lg print:text-[11pt]">File {b.file}. Ask who this is</p></>}<p className="text-mute print:text-[8pt] print:text-black">{b.centre}</p></div>
                <div><Bars code={b.code} className="h-14 w-full print:h-[13mm]" /><p className="num text-center text-lg font-bold print:text-[10pt]">{shownBand(b.code)}</p></div>
            </section>
            <div className="mt-6 grid gap-2 print:hidden"><p><b>1.</b> Print it lying down (landscape), without "fit to page". Cut along the line.</p><p><b>2.</b> Read name and birth date aloud, and let the person say yes.</p><p><b>3.</b> Put it on at once. Never lay it on a table for later.</p><p className="text-mute">A strip of normal paper needs a clear sleeve against water. Printers for real bands come later. Look for allergies in the file: they are never on the band.</p></div>
        </main>
    );
}
