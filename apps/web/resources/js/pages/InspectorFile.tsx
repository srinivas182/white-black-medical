import type { FileBody } from '@bwm/domain/inspect';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

/** What stands on it. The same for who releases it and for the inspector. */
export function Entries({ body: b }: { body: FileBody }) {
    return (
        <>
            {b.left > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{b.left} {b.left === 1 ? 'note has' : 'notes have'} an extra lock and {b.left === 1 ? 'is' : 'are'} not here.</b> The centre can say why.</p>}
            <ol className="mt-3 grid gap-3">{b.entries.map((e, i) => <li key={i} className="rounded-2xl border-[1.5px] border-line p-4"><p><b className="font-head text-lg">{day(e.day)}</b> <span className="text-mute">{e.title}</span></p>{e.lines.map((l, n) => <p key={n} className="mt-1.5 break-words whitespace-pre-line">{l}</p>)}</li>)}</ol>
        </>
    );
}

export default function InspectorFile({ file: f }: { file: { number: number; why: string; body: FileBody; centre: string; look: OwnLook } }) {
    return (
        <main className="mx-auto max-w-3xl p-4 sm:p-8" data-area="control" style={ownStyle(f.look.colour)}><Head title={`Patient ${f.number}`} />
            <div className="mb-6"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/inspector')}>Back</Button></div>
            <h1 className="text-3xl break-words">{f.body.who}</h1><p className="mt-1 break-words">{f.centre}. {f.why}</p>
            <div className="mt-5"><Entries body={f.body} /></div>
            <p className="mt-6 text-mute">Your look is written down, and the patient can see it. Only for this inspection.</p>
        </main>
    );
}
