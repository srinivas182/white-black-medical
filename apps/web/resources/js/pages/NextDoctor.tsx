import { afterRules, type NextReport, type NextTalk } from '@bwm/domain/after-home';
import { newKey } from '@bwm/domain/bill';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, KeyRound, LogOut, MessageCircleQuestion, Printer, ShieldCheck } from 'lucide-react';
import { ReportWords } from '@/kit/afterhome';
import { MiniFlower } from '@/kit/Flower';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

interface Open { who: { name: string; practice: string }; until: string; centre: string; look: OwnLook; patient: { name: string; birthDate: string; number: number }; from: string | null; gone: string | null; report: NextReport; took: boolean; talk: NextTalk[] }

function Door() {
    const form = useForm({ code: '' });
    return (
        <main data-area="control" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="A report for you" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For the next doctor</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">A report for you</h1><p className="mt-2 text-lg">First open the link that you got. Then type the code that the hospital told you by phone.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/next/open'); }}>
                    <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Only for the doctor whom the patient has named. Each time it is opened is written down, and the patient sees if you have read it.</span></p>
        </main>
    );
}

function Took({ name }: { name: string }) {
    const form = useForm({ by: name, key: newKey() });
    return <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/next/took', { preserveScroll: true }); }}><Field label="Your name" htmlFor="took-by" error={form.errors.by}><input id="took-by" maxLength={100} value={form.data.by} onChange={(e) => { form.setData('by', e.target.value); form.clearErrors(); }} /></Field><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>I have read it, and I go on with the care</Button></form>;
}

function Ask() {
    const form = useForm({ words: '', key: newKey() });
    return <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/next/ask', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ words: '', key: newKey() }); } }); }}><Field label="Your question" htmlFor="ask" error={form.errors.words}><textarea id="ask" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field><Button quiet type="submit" icon={MessageCircleQuestion} className="sm:justify-self-start" disabled={form.processing}>Send the question</Button></form>;
}

/** One signed report, one named doctor. No account is needed. */
export default function NextDoctor({ open: o }: { open: Open | null }) {
    const message = useMessage();
    if (!o) return <Door />;
    return (
        <main data-area="control" style={ownStyle(o.look.colour)} className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="A report for you" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><OwnLogo logo={o.look.logo} /><b className="font-head text-xl break-words">{o.centre}</b></div><div className="flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={Printer} onClick={() => window.print()}>Print</Button><Button quiet icon={LogOut} onClick={() => router.post('/next/close')}>Close it</Button></div></header>
            <Notice message={message} />
            <section className="hero rounded-3xl p-5 lg:p-7"><p>For {o.who.name}, {o.who.practice}</p><h1 className="mt-1 text-3xl break-words">{o.patient.name}</h1><p className="mt-1 text-lg">Born {day(o.patient.birthDate)}, file {o.patient.number} at {o.centre}</p>{o.from && <p>In hospital from {day(o.from)}{o.gone && ` until ${day(o.gone)}`}</p>}<p className="mt-2 print:hidden"><Pill area="day">Open until {when(o.until)}</Pill></p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="The report" note={`Signed by ${o.report.signed!.by}, ${day(o.report.signed!.at.slice(0, 10))}`}><ReportWords r={o.report} /></Card>
                <div className="grid min-w-0 gap-4 print:hidden"><Card area="money" title={o.took ? 'The hospital knows that you have it' : 'Tell the hospital that you have it'}>{o.took ? <p className="flex items-center gap-2"><Check aria-hidden className="text-good" />Thank you.</p> : <Took name={o.who.name} />}</Card>
                    <Card title="Something is not clear?" note="Is it urgent? Then call">{o.talk.length > 0 && <ul className="grid gap-2">{o.talk.map((q) => <li key={q.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{q.words}</b><span className="mt-1 block">{q.reply ? `${q.reply.words} (${q.reply.by})` : 'No answer yet.'}</span></li>)}</ul>}<Ask /></Card></div>
            </div>
            <p className="mt-5 flex items-start gap-3 print:hidden"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>The page closes after {afterRules.openMinutes} minutes. Use the code again to come back. You have to keep secret what you read here.</span></p>
        </main>
    );
}
