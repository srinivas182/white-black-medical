import type { ShelfGive } from '@bwm/domain/shelf';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** The label for the box. What stands on it is asked for by the law, so nothing can be left out here. */
export default function MedicineLabel({ give: g, centre_line: c, day: on }: { give: ShelfGive; centre_line: { name: string; address: string; phone: string }; day: string }) {
    return (
        <main className="mx-auto max-w-[40rem] p-4 sm:p-8 print:m-0 print:max-w-none print:p-0" data-area="money">
            <Head title="Label" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/shelf/give/${g.scriptId}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print the label</Button></div>
            <section aria-label="Label" className="rounded-2xl border-2 border-ink p-5 print:rounded-none print:border-0 print:p-1">
                <p className="font-head text-2xl font-bold break-words">{g.patient}</p>
                <h1 className="mt-2 text-xl break-words">{g.item}</h1>
                <p>{g.amount} {g.unit}{g.wrote !== g.item && `, for ${g.wrote}`}</p>
                <p className="mt-2 text-xl font-bold break-words">{g.how}</p>
                <p className="mt-2">{g.batches.map((b) => `Batch ${b.batch}${b.ends ? `, ends ${day(b.ends)}` : ''}`).join('. ')}</p>
                <p className="mt-2 border-t border-ink pt-2">{day(on)}, reference {g.number}-{g.id.slice(-6)}</p>
                <p className="break-words whitespace-pre-line">{c.name}, {c.address}{c.phone && `, ${c.phone}`}</p>
                <p className="mt-2 font-bold">Keep out of reach of children.</p>
            </section>
            <p className="mt-4 text-mute print:hidden">Read it aloud with the patient before you hand it out. {g.state === 'ready' && 'It is not handed out yet.'}</p>
        </main>
    );
}
