import type { SignedPaper } from '@bwm/domain/local-rules';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { day } from '@/kit/money';
import { useMessage, type CentreFrame } from '@/kit/page';
import { WordsForm } from '@/kit/special';
import { Button, Notice } from '@/kit/ui';

/** The signed paper, as it stood on that day. */
export default function LocalPaper({ paper: p }: CentreFrame & { paper: SignedPaper }) {
    const [back, setBack] = useState(false);
    const b = p.body;
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="support">
            <Head title={`${b.title}, number ${p.number}`} />
            <div className="mb-6 print:hidden"><Notice message={useMessage()} /><div className="flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/patients/${p.patient}/local-papers`)}>Back</Button>{!p.back && <Button icon={Printer} onClick={() => window.print()}>Print or save</Button>}{p.mayBack && !back && <Button quiet onClick={() => setBack(true)}>Take it back</Button>}</div>
                {back && <WordsForm path={`/centre/local-papers/${p.id}/back`} name="words" label="Why is it taken back?" button="Take it back" onDone={() => setBack(false)} />}</div>
            {p.back && <p role="status" className="mb-5 rounded-2xl border-2 border-bad p-4 text-lg"><b>Taken back.</b> {p.back.why} {p.back.by}, {at(p.back.at)}</p>}
            <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-5"><div className="min-w-0"><p className="font-head text-lg font-bold break-words">{b.centre}</p>{b.address && <p className="break-words whitespace-pre-line text-mute">{b.address}</p>}</div><p>Number <b>{p.number}</b></p></header>
            <h1 className="mt-5 text-3xl break-words">{b.title}</h1>
            <dl className="mt-4 grid gap-x-6 gap-y-2 rounded-2xl border-[1.5px] border-line p-4 sm:grid-cols-2">{([['Name', b.patient.name], ['Birth date', day(b.patient.born)], ['Number of the person', b.patient.id ?? 'Not in the file'], ['File', String(b.patient.file)]] as const).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="text-lg font-semibold break-words">{v}</dd></div>)}</dl>
            <dl className="mt-5 grid gap-4">{b.fields.map((f, i) => <div key={i} className="break-inside-avoid"><dt className="text-mute">{f.label}</dt><dd className="text-lg break-words whitespace-pre-line">{f.value === '' ? 'Left empty' : f.kind === 'date' ? day(f.value) : f.value}</dd></div>)}</dl>
            <footer className="mt-8 break-inside-avoid border-t-2 border-ink pt-4"><p className="text-lg"><b>{b.signer}</b>, {b.work}</p><p>{b.register ? `Number at the council: ${b.register}` : 'No number at the council stands here.'}</p><p>Signed on {at(p.at)}</p><p className="mt-3 text-mute break-words">{b.source}</p></footer>
        </main>
    );
}
