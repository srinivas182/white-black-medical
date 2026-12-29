import { testKinds, type SheetCode } from '@bwm/domain/ward-scan';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Bars } from '@/kit/lab';
import { Button } from '@/kit/ui';

/** Twelve codes that belong to nobody. */
export default function ScanSheet({ codes }: { codes: SheetCode[] }) {
    return (
        <main className="mx-auto max-w-[56rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="support">
            <Head title="Test sheet" />
            <div className="print:hidden"><h1 className="mb-4 text-3xl">Test sheet</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/scan/setup')}>Scanners and labels</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print</Button></div></div>
            <p className="mb-4 text-lg"><b>TEST. These codes belong to nobody.</b> The page of the test says which number comes next.</p>
            <ol className="grid gap-4 sm:grid-cols-2 print:grid-cols-3 print:gap-2">{codes.map((c) => <li key={c.n} className="grid break-inside-avoid content-between gap-3 rounded-2xl border-2 border-ink p-4 print:p-2"><p className="flex items-baseline justify-between gap-3"><b className="font-head text-4xl print:text-2xl">{c.n}</b><span>{testKinds[c.kind]}</span></p>
                {c.picture ? <span role="img" aria-label={`Square, number ${c.n}`} className="mx-auto block size-32 print:size-24 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: c.picture }} /> : <Bars code={c.code} className="h-16 w-full print:h-12" />}</li>)}</ol>
            <p className="mt-4 text-mute print:hidden">Print one sheet with each printer that prints bands or labels, and test each scanner with it. On real boxes the squares look a little different (Data Matrix). So scan ten boxes of your own shelf too, on the page "Scan".</p>
        </main>
    );
}
