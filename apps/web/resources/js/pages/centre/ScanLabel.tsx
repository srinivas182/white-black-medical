import type { OwnLabel } from '@bwm/domain/ward-scan';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Bars } from '@/kit/lab';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { usePaperSize } from '@/kit/papersize';
import { Button, Notice } from '@/kit/ui';

/** Own labels in the size that the hospital wrote. */
export default function ScanLabel({ label: l, many, from }: { label: OwnLabel; many: number; from: string | null }) {
    const shown = `${l.code[0]} ${l.code.slice(1, 5)} ${l.code.slice(5, 9)} ${l.code.slice(9)}`;
    const sized = usePaperSize('/centre/beds/scan/labels/size.css');
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Labels"><link head-key="label-size" rel="stylesheet" href="/centre/beds/scan/labels/size.css" /></Head>
            <div className="print:hidden"><Notice message={useMessage()} /><h1 className="mb-4 text-3xl break-words">{many === 1 ? 'Label' : `${many} labels`} for {l.name}</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(from ? `/centre/beds/cupboards/${from}` : '/centre/beds/cupboards')}>Back</Button><Button icon={Printer} className="max-sm:w-full" disabled={!sized} onClick={() => window.print()}>{sized ? 'Print' : 'The size comes'}</Button></div></div>
            <div className="grid gap-4 sm:grid-cols-2 print:block">{Array.from({ length: many }, (_, i) => (
                <section key={i} aria-label={`Label ${i + 1}`} className="own-label grid content-between gap-2 rounded-2xl border-2 border-ink bg-white p-4 print:rounded-none">
                    <div><p className="label-name font-head text-2xl leading-tight font-bold break-words">{l.name}</p>{l.cupboard ? <p className="label-words text-lg">Cupboard</p> : <p className="label-words text-lg break-words">{l.batch ? `Batch ${l.batch}` : 'No batch'}{l.ends && <>, ends <b>{day(l.ends)}</b></>}</p>}</div>
                    {l.size.code === 'square' ? <div className="flex items-end gap-3"><span role="img" aria-label="Square code" className="label-square block size-24 shrink-0 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: l.picture }} /><b className="label-words num">{shown}</b></div> : <div><Bars code={l.code} className="label-bars h-14 w-full" /><p className="label-words num text-center font-bold">{shown}</p></div>}
                </section>
            ))}</div>
            <div className="mt-6 grid gap-2 print:hidden"><p><b>1.</b> {l.size.kind === 'roll' ? `Choose the label printer, 100 percent, no edges. The paper is ${l.size.width} × ${l.size.height} millimetres.` : 'Print at 100 percent, without "fit to page", and cut along the lines.'}</p>{!l.cupboard && <p><b>2.</b> Put it only on things of this batch. Read name, strength and end date on the box beside the label.</p>}<p><b>{l.cupboard ? 2 : 3}.</b> Never cover the code of the maker. That one says more than ours.</p></div>
        </main>
    );
}
