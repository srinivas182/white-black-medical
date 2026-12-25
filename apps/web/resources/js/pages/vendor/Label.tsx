import { coldWords } from '@bwm/domain/delivery';
import type { Delivery } from '@bwm/domain/order';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Button } from '@/kit/ui';

/** One label for each box. Nothing on it says what is inside. */
export default function Label({ order, number, boxes, cold, centre, door, from, pictures }: { order: string; number: number; boxes: number; cold: boolean; centre: string; door: Delivery; from: { name: string; branch: string | null; phone: string }; pictures: string[] }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0">
            <Head title={`Labels BW${number}`} />
            <div className="mb-6 flex flex-wrap items-center gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/vendor/orders/${order}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print {boxes} {boxes === 1 ? 'label' : 'labels'}</Button></div>
            <h1 className="sr-only">Labels of order {number}</h1>
            <ol className="grid gap-5">{pictures.map((svg, i) => (
                <li key={i} className="grid grid-cols-[minmax(0,1fr)_auto] gap-5 border-2 border-ink p-5 break-inside-avoid">
                    <div className="min-w-0"><p>To</p><p className="font-head text-2xl font-bold break-words">{centre}</p><p className="text-lg break-words whitespace-pre-line">{door.address}</p><p className="break-words">{door.person}, {door.phone}</p>{door.note && <p className="break-words">{door.note}</p>}
                        {cold && <p className="mt-2 border-2 border-ink p-2 font-bold">Keep cold: {coldWords}</p>}
                        <p className="mt-3 text-mute break-words">From {from.name}{from.branch && `, ${from.branch}`}, {from.phone}</p></div>
                    <div className="text-center"><span className="block size-32 [&_svg]:size-full" role="img" aria-label={`Code of box ${i + 1}`} dangerouslySetInnerHTML={{ __html: svg }} /><p className="font-head text-2xl font-bold">BW{number}</p><p>Box {i + 1} of {boxes}</p></div>
                </li>
            ))}</ol>
        </main>
    );
}
