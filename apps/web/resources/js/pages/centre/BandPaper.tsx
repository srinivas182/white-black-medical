import { shownBand, type BandPaper as Band } from '@bwm/domain/admissions';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Bars } from '@/kit/lab';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { usePaperSize } from '@/kit/papersize';
import { Button, Notice } from '@/kit/ui';

/** The strip for the wrist, for any printer. Name, birth date, file and a chance code. Nothing about an illness, an allergy or a ward. */
export default function BandPaper({ band: b }: { band: Band }) {
    const s = b.size;
    const sized = usePaperSize('/centre/beds/bands/size.css');
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Band"><link head-key="band-size" rel="stylesheet" href="/centre/beds/bands/size.css" /></Head>
            <div className="print:hidden"><Notice message={useMessage()} /><h1 className="mb-4 text-3xl">{b.id ? 'The band' : 'Test band'}</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(b.id ? `/centre/admissions/${b.id}` : '/centre/beds/bands/setup')}>Back</Button><Button icon={Printer} className="max-sm:w-full" disabled={!sized} onClick={() => window.print()}>{sized ? 'Print' : 'The size comes'}</Button></div></div>
            <section aria-label="Band" id="band" className={`grid items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-ink bg-white p-4 print:rounded-none ${s.code === 'square' ? 'sm:grid-cols-[1fr_9rem]' : 'sm:grid-cols-[1fr_16rem]'}`}>
                <div className="band-words min-w-0">{b.known ? <><p className="band-name font-head text-2xl leading-tight font-bold break-words">{b.name}</p><p className="band-born text-lg"><b>Born {day(b.born)}</b>, file {b.file}</p></> : <><p className="band-name font-head text-2xl leading-tight font-bold">NOT KNOWN YET</p><p className="band-born text-lg">File {b.file}. Ask who this is</p></>}<p className="band-small text-mute print:text-black">{b.centre}</p></div>
                <div className="band-code">{s.code === 'square' ? <span role="img" aria-label={`Square code of ${b.code}`} className="band-square mx-auto block size-32 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: b.picture }} /> : <Bars code={b.code} className="band-bars h-14 w-full" />}<p className="band-small num text-center text-lg font-bold">{shownBand(b.code)}</p></div>
            </section>
            <div className="mt-6 grid gap-2 print:hidden"><p><b>1.</b> {s.kind === 'roll' ? `Choose the printer for bands, 100 percent, without "fit to page". The paper is ${s.length} × ${s.width} millimetres.` : 'Print it lying down (landscape), without "fit to page". Cut along the line.'}</p><p><b>2.</b> Read name and birth date aloud, and let the person say yes.</p><p><b>3.</b> Put it on at once. Never lay it on a table for later.</p><p className="text-mute">{s.kind === 'sheet' && 'A strip of normal paper needs a clear sleeve against water. '}Look for allergies in the file: they are never on the band.</p></div>
        </main>
    );
}
