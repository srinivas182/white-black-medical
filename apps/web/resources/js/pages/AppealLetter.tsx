import type { Letter } from '@bwm/domain/proof';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, FilePenLine, Printer } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Notice } from '@/kit/ui';

/** A letter that asks to look again. Read first, then signed by a person. */
export default function AppealLetter({ letter: l, sign, back, outside }: { letter: Letter & { look: OwnLook }; sign: boolean; back: string; outside?: boolean }) {
    const form = useForm({ seen: l.seen ?? '', looked: false });
    const h = l.head;
    return (
        <main className="mx-auto max-w-[48rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="control" style={ownStyle(l.look.colour)}>
            <Head title="Letter" />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>Back</Button>{!outside && !sign && <Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button>}</div>
            <div className="print:hidden"><Notice message={useMessage()} /></div>
            {sign && <p className="mb-5 rounded-3xl bg-[#fff1cf] p-4 text-lg print:hidden"><b>This is a draft.</b> Read every sentence. You sign for it, not the program.</p>}
            <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-5"><OwnLogo logo={l.look.logo} /><p className={`min-w-0 break-words ${l.look.logo ? 'sm:text-right' : ''}`}><b>{h.centre}</b><span className="block whitespace-pre-line">{h.address}</span>{h.practice && <span className="block">Practice number {h.practice}</span>}</p></header>
            <div className="mt-6 grid gap-4 text-lg break-words">
                <p>{day((l.signedAt ?? l.today).slice(0, 10))}</p><p><b>{l.to || 'To the medical aid'}</b></p>
                <h1 className="text-2xl">Please look at this claim again</h1>
                <p>Patient {h.patient}, member number {h.member}{h.dependant && `, dependant ${h.dependant}`}.{l.step === 2 && l.scheme && ` Medical aid: ${l.scheme}.`} Bill {h.bill} for {day(h.day)}, {money(h.total)}: {h.lines.map((x) => x.name).join(', ')}.</p>
                <p>{l.step === 1 ? 'You answered' : 'The medical aid answered'} on {day(h.answered)}{h.reference && `, reference ${h.reference}`}{l.reason ? <>: “{l.reason}”</> : ', without a reason.'} Still open: <b>{money(l.cents)}</b>.</p>
                {l.parts.map((p) => <p key={p.key}>{p.words}</p>)}
                {l.own && <p className="whitespace-pre-line">{l.own}</p>}
                <p>{l.step === 1 ? `Please pay the open ${money(l.cents)}, or tell us in writing why not, and which rule says so.` : `We think that the open ${money(l.cents)} has to be paid.`}</p>
                <p>Kind regards</p><p><b>{l.signer || 'Not signed yet'}</b><span className="block">{h.centre}</span></p>
            </div>
            {sign && <form noValidate className="mt-8 grid gap-3 rounded-3xl bg-k-tint p-4 print:hidden" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/claims/appeals/${l.id}/sign`); }}>
                <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors(); }} /><span>I have read it, and every sentence is true</span></label>{wrong(form.errors.looked)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit(back)}>Change it</Button><Button type="submit" icon={FilePenLine} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Sign the letter</Button></div>
            </form>}
        </main>
    );
}
