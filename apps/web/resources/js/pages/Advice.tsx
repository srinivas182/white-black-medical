import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { advicePromises, type AdvicePage } from '@bwm/domain/talk';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, KeyRound, LogOut, Phone, Printer, Send, Signature, Siren } from 'lucide-react';
import type { ReactNode } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { OwnLogo, ownStyle } from '@/kit/look';
import { useMessage } from '@/kit/page';
import { ShownFacts, TalkLines, when } from '@/kit/talks';
import { Button, Card, Field, Notice } from '@/kit/ui';

function Door({ title, text, children }: { title: string; text: string; children?: ReactNode }) {
    return (
        <main data-area="support" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="Advice for a doctor" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For doctors who are asked</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">{title}</h1><p className="mt-2 text-lg">{text}</p>{children}</section>
        </main>
    );
}

function NumberStep() {
    const form = useForm({ number: '' });
    return (
        <Door title="A doctor asks for your advice" text="You need no account. First show that it is you.">
            <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/advice/number'); }}>
                <Field label={`Your number at the ${land().offices.council.name}`} htmlFor="number" error={form.errors.number}><input id="number" autoComplete="off" autoCapitalize="characters" maxLength={30} placeholder="MP 0123456" className="font-head !text-2xl !font-bold uppercase" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors(); }} /></Field>
                <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Send me a code</Button>
            </form>
        </Door>
    );
}

function CodeStep({ to, test }: { to: string | null; test: string | null }) {
    const form = useForm({ code: '' });
    return (
        <Door title="Type the code" text={`We sent 6 numbers to ${to ?? 'your phone'}. They work for 10 minutes.`}>
            {test && <p className="mt-4 rounded-2xl border-[1.5px] border-dashed border-line bg-white p-3">Test system: your code is <b data-testid="test-code">{test}</b></p>}
            <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/advice/code'); }}>
                <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="num !text-3xl tracking-widest" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field>
                <Button type="submit" className="min-h-14 text-xl" disabled={form.processing}>Open the question</Button>
            </form>
        </Door>
    );
}

function Open({ p }: { p: AdvicePage }) {
    const ask = useForm({ key: newKey(), words: '' });
    const advice = useForm({ key: newKey(), words: '', read: false as boolean });
    const given = p.state === 'advised';
    return (
        <main data-area="support" style={ownStyle(p.look.colour)} className="mx-auto min-h-dvh w-full max-w-6xl px-4 py-6 sm:px-8"><Head title="Advice for a doctor" />
            <header className="mb-4 flex flex-wrap items-center gap-3">{p.look.logo ? <OwnLogo logo={p.look.logo} /> : <MiniFlower />}<div className="min-w-0 flex-1"><p className="font-head text-xl font-bold break-words">{p.centre}</p><p className="break-words text-mute">You are {p.me}, {p.number}</p></div><Button quiet icon={LogOut} className="print:hidden" onClick={() => router.post('/advice/close')}>Close</Button></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h1 className="text-3xl break-words">{p.asker.name} asks for your advice</h1><p className="mt-1 text-lg break-words">{p.asker.roles.join(', ')}{p.asker.number && `, ${land().offices.council.name} ${p.asker.number}`}. Asked {when(p.at)}{p.until && `, open until ${when(p.until)}`}.</p>
                <a href={`tel:${p.asker.phone}`} className="mt-3 inline-flex min-h-12 items-center gap-2 rounded-2xl bg-white px-5 font-head text-[1.05rem] font-bold print:hidden"><Phone size={20} aria-hidden />Call {p.asker.phone}</a></section>
            {p.urgent && !given && <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#fde7ea] p-4"><Siren aria-hidden className="shrink-0 text-bad" /><span><b>It is needed today.</b> If this person is in danger now, call. Do not write.</span></p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="The question"><p className="mb-4 text-lg break-words whitespace-pre-line">{p.question}</p><TalkLines lines={p.lines} photoAt="/advice/photos" empty="Something is missing? Ask below." />
                        <form noValidate className="mt-4 grid gap-3 print:hidden" onSubmit={(e) => { e.preventDefault(); ask.post('/advice/say', { preserveScroll: true, onSuccess: () => ask.setData({ key: newKey(), words: '' }) }); }}>
                            <Field label="Ask back" htmlFor="back" error={ask.errors.words}><textarea id="back" rows={2} maxLength={2000} value={ask.data.words} onChange={(e) => { ask.setData('words', e.target.value); ask.clearErrors(); }} /></Field><Button quiet type="submit" icon={Send} className="justify-self-start" disabled={ask.processing}>Send</Button>
                        </form></Card>
                    <Card area="money" title={given ? 'Do you want to add something?' : 'Your advice'} note="Signed with your name and number. Nobody can change it afterwards." className="print:hidden">
                        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); advice.post('/advice/advise', { onSuccess: () => { advice.setData({ key: newKey(), words: '', read: advice.data.read }); window.scrollTo(0, 0); } }); }}>
                            <Field label="Advice" htmlFor="advice" error={advice.errors.words}><textarea id="advice" rows={5} maxLength={4000} value={advice.data.words} placeholder="What you would do, and why" onChange={(e) => { advice.setData('words', e.target.value); advice.clearErrors('words'); }} /></Field>
                            <ul className="grid gap-2">{advicePromises.map((x) => <li key={x.title} className="flex items-start gap-3"><Check aria-hidden className="mt-0.5 shrink-0 text-k" /><span><b>{x.title}.</b> {x.text}</span></li>)}</ul>
                            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={advice.data.read} onChange={(e) => { advice.setData('read', e.target.checked); advice.clearErrors('read'); }} className="!size-6 !min-h-0 shrink-0" />I have read this</label>{advice.errors.read && <p role="alert" className="font-semibold text-bad">{advice.errors.read}</p>}
                            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Signature} className="min-h-14" disabled={advice.processing}>Sign the advice</Button>{!given && <Button quiet className="min-h-14" onClick={() => router.post('/advice/decline')}>I cannot help here</Button>}</div>
                        </form>
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="What you may know" note={p.kind === 'nameless' ? 'You are not told who it is. Do not try to find out.' : 'The patient has said yes to this.'}><ShownFacts s={p.shown} /></Card>
                    <Card title="For your own records" note="You have to keep what you read and what you advised." className="print:hidden"><Button quiet icon={Printer} onClick={() => window.print()}>Print or save as PDF</Button></Card>
                </div>
            </div>
        </main>
    );
}

export default function Advice({ step, page, to, test }: { step: 'none' | 'number' | 'code' | 'open'; page: AdvicePage | null; to: string | null; test: string | null }) {
    if (page) return <Open p={page} />;
    if (step === 'number') return <NumberStep />;
    if (step === 'code') return <CodeStep to={to} test={test} />;
    return <Door title="Nothing is open here" text="The question is finished, or the link has ended. If the doctor still needs you, ask for a new link." />;
}
