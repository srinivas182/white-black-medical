import { keeps, shownSample, tubes, type TakePage } from '@bwm/domain/lab';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Bars } from '@/kit/lab';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { Button, Notice } from '@/kit/ui';

/** One label on each page of a label printer. Name, birth date, code: never the test, because many hands hold a tube. */
export default function TestsLabels({ page: p, only }: { page: TakePage; only: string }) {
    const rows = p.open.filter((o) => !only || o.id === only).flatMap((o) => { const s = p.samples.find((x) => x.id === o.id); return s ? [{ s, code: o.code }] : []; });
    return (
        <main className="mx-auto max-w-[40rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="day">
            <Head title="Labels" />
            <div className="print:hidden"><Notice message={useMessage()} /><h1 className="mb-4 text-3xl">Labels of {p.patient.name}</h1><div className="mb-6 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/tests/take/${p.patient.id}`)}>Back to the tubes</Button><Button icon={Printer} className="max-sm:w-full" onClick={() => window.print()}>Print</Button></div></div>
            <div className="grid gap-4 print:block">{rows.map(({ s, code }) => (
                <section key={code} aria-label={`Label for ${tubes[s.tube]}`} className="rounded-2xl border-2 border-ink p-4 print:break-after-page print:rounded-none print:border-0 print:p-1">
                    <p className="font-head text-2xl font-bold break-words">{p.patient.name}</p>
                    <p className="text-xl font-bold">Born {p.born && day(p.born)}</p>
                    <Bars code={code} className="my-2 h-16 w-full" />
                    <p className="flex flex-wrap justify-between gap-x-4 text-lg"><b>{shownSample(code)}</b><span>{tubes[s.tube]}</span></p>
                    <p>{keeps[s.keep]}{s.urgent && <b>. URGENT</b>}</p>
                </section>
            ))}</div>
            <p className="mt-4 text-mute print:hidden">Read name and birth date on the label aloud before you stick it on. In the printer, choose the size of your label paper and no margins.</p>
        </main>
    );
}
