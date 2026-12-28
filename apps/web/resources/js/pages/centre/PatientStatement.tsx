import type { StatementPage } from '@bwm/domain/matching';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer, Send } from 'lucide-react';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { Notice, Button } from '@/kit/ui';
import { useMessage } from '@/kit/page';

/** One paper with all bills that a patient still pays. It does not say what was done. */
export default function PatientStatement({ page: p }: { page: StatementPage & { look: OwnLook } }) {
    const message = useMessage();
    return (
        <main className="mx-auto max-w-[52rem] p-4 sm:p-8 print:max-w-none print:p-0" data-area="store" style={ownStyle(p.look.colour)}>
            <Head title={`Overview for ${p.patient.name}`} />
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/plans')}>Back</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print or save</Button>{p.rows.length > 0 && <Button icon={Send} onClick={() => router.post(`/centre/plans/statement/${p.patient.id}`, {}, { preserveScroll: true })}>Tell the patient</Button>}</div>
            <div className="mb-4 print:hidden"><Notice message={message} /></div>
            <header className="border-b-2 border-ink pb-5"><OwnLogo logo={p.look.logo} className="mb-2 h-16 max-w-64 !p-0" /><p className="font-head text-2xl font-bold break-words">{p.centre}</p>{p.address && <p className="whitespace-pre-line text-mute">{p.address}</p>}<h1 className="mt-3 text-3xl">Your bills on {day(p.day)}</h1><p className="mt-1 text-lg break-words">{p.patient.name}, file {p.patient.file}</p></header>
            {p.rows.length === 0 ? <p className="mt-6 text-xl">Nothing is open. Thank you.</p> : <>
                <ul className="mt-5 grid gap-3">{p.rows.map((r) => <li key={r.id} className="break-inside-avoid rounded-2xl border-[1.5px] border-line p-4"><div className="flex flex-wrap items-baseline justify-between gap-2"><b className="font-head text-lg">Bill {r.number}, {day(r.day)}</b><b className="num text-xl">{money(r.due)}</b></div><p className="text-mute">The bill was {money(r.total)}.{r.aid > 0 && ` Your medical aid paid ${money(r.aid)}.`}{r.paid > 0 && ` You paid ${money(r.paid)}.`}</p></li>)}</ul>
                <p className="mt-5 flex flex-wrap items-baseline justify-between gap-2 border-t-2 border-ink pt-4 font-head text-2xl font-bold"><span>{p.plan ? 'Still open' : 'To pay now'}</span><span className="num">{money(p.total)}</span></p>
                {p.plan && <section className="mt-6 break-inside-avoid"><h2 className="text-xl">You pay in parts</h2><ul className="mt-2 grid gap-1">{p.plan.days.map((d) => <li key={d.due} className="flex justify-between gap-3 border-b border-line py-1.5"><span>{day(d.due)}{d.state === 'paid' && ', paid'}</span><b>{money(d.cents)}</b></li>)}</ul></section>}
                {p.bank && <section className="mt-6 break-inside-avoid"><h2 className="text-xl">Pay by bank transfer</h2><p className="mt-1 whitespace-pre-line break-words">{p.bank}</p><p className="mt-1">Write your file number {p.patient.file} on it.</p></section>}
                <p className="mt-6">Is it too much at once, or is something not right? Tell us.{!p.plan && ' You can pay in parts, and it costs nothing extra.'}</p></>}
        </main>
    );
}
