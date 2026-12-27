import { paperKinds, type PaperBody, type PaperKind } from '@bwm/domain/proof';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { ownStyle, OwnLogo, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Body } from '@/kit/proof';
import { Button } from '@/kit/ui';

export interface PaperPage { kind: PaperKind; body: PaperBody; patient: string; member: string; bill: number; day: string; at: string | null; centre: string; look: OwnLook }

/** One paper for a medical aid, as it was released. */
export default function ProofPaper({ paper: p, back, outside }: { paper: PaperPage; back: string; outside?: boolean }) {
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="control" style={ownStyle(p.look.colour)}>
            <Head title={paperKinds[p.kind].title} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button>{!outside && <Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button>}</div>
            <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-5"><OwnLogo logo={p.look.logo} /><div className="min-w-0 sm:text-right"><h1 className="text-3xl break-words">{paperKinds[p.kind].title}</h1><p className="break-words">{p.centre}</p></div></header>
            <dl className="grid gap-4 py-6 sm:grid-cols-3"><div><dt className="text-mute">Patient</dt><dd className="font-semibold break-words">{p.patient}</dd></div><div><dt className="text-mute">Member number</dt><dd className="font-semibold break-words">{p.member}</dd></div><div><dt className="text-mute">Claim</dt><dd className="font-semibold">Bill {p.bill}, {day(p.day)}</dd></div></dl>
            <Body kind={p.kind} body={p.body} />
            <p className="mt-8 border-t border-line pt-4 text-mute">{p.at && <>Released on {day(p.at.slice(0, 10))}, {p.at.slice(11)}. </>}Only for this one claim. Whoever reads it has to keep it secret.</p>
        </main>
    );
}
