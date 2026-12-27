import { newKey } from '@bwm/domain/bill';
import { paperKinds, proofRules, type PaperKind } from '@bwm/domain/proof';
import { Head, router, useForm } from '@inertiajs/react';
import { Eye, FileText, KeyRound, LogOut, MailOpen, MessageCircleQuestion, ShieldCheck } from 'lucide-react';
import { MiniFlower } from '@/kit/Flower';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day, money } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field, IconBox, Notice, Pill } from '@/kit/ui';

interface Open { who: { name: string; company: string }; until: string; centre: string; look: OwnLook; claim: { bill: number; day: string; patient: string; member: string; dependant: string; scheme: string; cents: number }; papers: { id: string; kind: PaperKind }[]; letter: boolean; questions: { id: string; words: string; answer: string | null; at: string }[] }

function Door() {
    const form = useForm({ code: '' });
    return (
        <main data-area="control" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="Papers for a claim" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For medical aids</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">Papers for one claim</h1><p className="mt-2 text-lg">First open the link that you got. Then type the code that the medical centre told you.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/scheme/open'); }}>
                    <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>This is only for the person whom the centre has named. Each time you open something is written down, and the patient sees it.</span></p>
        </main>
    );
}

function Ask() {
    const form = useForm({ words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/scheme/ask', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ words: '', key: newKey() }); } }); }}>
            <Field label="Your question" htmlFor="ask" error={form.errors.words}><textarea id="ask" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" icon={MessageCircleQuestion} className="sm:justify-self-start" disabled={form.processing}>Send the question</Button>
        </form>
    );
}

/** One claim, chosen papers, one named person. Look only. */
export default function Scheme({ open: o }: { open: Open | null }) {
    const message = useMessage();
    if (!o) return <Door />;
    const row = (key: string, title: string, to: string, icon: typeof FileText) => <li key={key}><button type="button" onClick={() => router.visit(to)} className="flex min-h-16 w-full items-center gap-4 rounded-3xl border-[1.5px] border-line bg-white p-3.5 text-left"><IconBox icon={icon} area="control" /><b className="min-w-0 flex-1 font-head text-lg break-words">{title}</b><Eye aria-hidden className="shrink-0 text-k" /></button></li>;
    return (
        <main data-area="control" style={ownStyle(o.look.colour)} className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="Papers for a claim" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><OwnLogo logo={o.look.logo} /><b className="font-head text-xl break-words">{o.centre}</b></div><Button quiet icon={LogOut} onClick={() => router.post('/scheme/close')}>Close it</Button></header>
            <Notice message={message} />
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0"><p>For {o.who.name}, {o.who.company}</p><h1 className="mt-1 text-3xl break-words">{o.claim.patient}</h1><p className="mt-1 text-lg break-words">Member number {o.claim.member}{o.claim.dependant && `, dependant ${o.claim.dependant}`}. Bill {o.claim.bill}, {day(o.claim.day)}</p><p className="mt-2"><Pill area="day">Until {when(o.until)}</Pill></p></div><p className="num text-4xl">{money(o.claim.cents)}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="What you may read" note="Only this claim. The patient sees each time you open one"><ul className="grid gap-2.5">{o.letter && row('letter', 'Please look again', '/scheme/letter', MailOpen)}{o.papers.map((p) => row(p.id, paperKinds[p.kind].title, `/scheme/papers/${p.id}`, FileText))}</ul></Card>
                <Card title="Something is missing?" note="The desk of the centre answers here">{o.questions.length > 0 && <ul className="grid gap-2">{o.questions.map((q) => <li key={q.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{q.words}</b><span className="block text-mute">{when(q.at)}</span><span className="mt-1 block">{q.answer ?? 'No answer yet.'}</span></li>)}</ul>}<Ask /></Card>
            </div>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>The page closes after {proofRules.openMinutes} minutes. Use the code again to come back. You have to keep secret what you read here.</span></p>
        </main>
    );
}
