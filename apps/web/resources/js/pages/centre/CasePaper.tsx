import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Copy, Printer } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { PaperHead } from '@/kit/employers';
import { ownStyle, type OwnLook } from '@/kit/look';
import { daysIn } from '@/kit/money';
import { Button } from '@/kit/ui';

interface Paper { stay: string; look: OwnLook; centre: string; address: string | null; lines: { label: string; text: string }[]; by: string; made: string }

/** For a medical aid. A person prints it, or copies the words into their page. The program sends it to nobody. */
export default function CasePaper({ paper: p }: { paper: Paper }) {
    const [copied, setCopied] = useState<'' | 'yes' | 'no'>('');
    const copy = () => void navigator.clipboard.writeText(p.lines.map((l) => `${l.label}: ${daysIn(l.text)}`).join('\n')).then(() => setCopied('yes'), () => setCopied('no'));
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="money" style={ownStyle(p.look.colour)}>
            <Head title="Summary for the medical aid" />
            <div className="mb-6 print:hidden"><div className="flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${p.stay}/case`)}>Back</Button><Button quiet icon={Copy} onClick={copy}>Copy the words</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button></div>
                {copied && <p role={copied === 'yes' ? 'status' : 'alert'} className="mt-3 font-semibold">{copied === 'yes' ? 'Copied. Put it only into the page of the medical aid.' : 'Your browser does not allow it. Mark the words and copy them.'}</p>}<p className="mt-3 text-mute">Nothing was sent. You decide where it goes.</p></div>
            <header className="flex flex-wrap justify-between gap-5 border-b-2 border-ink pb-5"><PaperHead look={p.look} centre={p.centre} address={p.address} /><div className="sm:text-right"><h1 className="text-3xl">Summary of a stay</h1><p>{at(p.made)}</p></div></header>
            <dl className="py-5">{p.lines.map((l) => <div key={l.label} className="grid gap-1 border-b border-line py-2.5 sm:grid-cols-[14rem_1fr]"><dt className="text-mute">{l.label}</dt><dd className="min-w-0 font-semibold break-words whitespace-pre-wrap">{daysIn(l.text)}</dd></div>)}</dl>
            <p className="text-mute">Made by {p.by}. Confidential.</p>
        </main>
    );
}
