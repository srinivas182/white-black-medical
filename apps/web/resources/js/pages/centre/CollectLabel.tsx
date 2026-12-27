import { keeps, shownSample, type Keep } from '@bwm/domain/lab';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { when } from '@/kit/lab';
import { Button } from '@/kit/ui';

interface Label { id: string; lab: string; labPhone: string; keep: Keep; code: string; tubes: number; expected: string; centre: string; phone: string }

/** For the outside of the bag. Whoever finds it learns nothing about a patient. */
export default function CollectLabel({ label: l, picture, address }: { label: Label; picture: string; address: string }) {
    return (
        <main className="mx-auto max-w-[44rem] p-4 sm:p-8 print:p-0" data-area="setup"><Head title="Label for the outside" />
            <div className="mb-5 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/tests/bags/${l.id}`)}>The bag</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print</Button></div>
            <p className="mb-5 rounded-3xl bg-[#fff1cf] p-4 print:hidden"><b>This goes on the outside. The paper with the names goes inside, never on the outside.</b> Ask your laboratory which box and which marks the rules want, such as UN 3373. We do not print that mark for you.</p>
            <article className="rounded-3xl border-2 border-ink p-5 sm:p-7 print:rounded-none">
                <p>To</p><h1 className="text-4xl break-words">{l.lab}</h1>{l.labPhone && <p className="text-lg">{l.labPhone}</p>}
                <p className="mt-4 font-head text-3xl font-bold">{keeps[l.keep]}</p><p className="mt-1 text-lg">{l.tubes} {l.tubes === 1 ? 'tube' : 'tubes'}. There before {when(l.expected)}</p>
                <div className="mt-5 flex flex-wrap items-center gap-5 border-t-2 border-ink pt-5"><div aria-hidden className="size-36 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: picture }} /><p className="min-w-52 flex-1 break-words"><b className="text-lg">Do you carry it now?</b><br />Scan this, or open {address.replace(/^https?:\/\//, '')} and type<br /><b className="font-head text-2xl whitespace-nowrap">{shownSample(l.code)}</b></p></div>
                <p className="mt-5 border-t-2 border-ink pt-4 break-words">From {l.centre}{l.phone && `, ${l.phone}`}. Found it? Please call. Do not open it.</p>
            </article>
        </main>
    );
}
