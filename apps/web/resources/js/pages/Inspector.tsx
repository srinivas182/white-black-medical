import { newKey } from '@bwm/domain/bill';
import { fileParts, inspectRules, type InspectorPage } from '@bwm/domain/inspect';
import { Head, router, useForm } from '@inertiajs/react';
import { Eye, FileText, FolderLock, KeyRound, LogOut, MessageCircleQuestion, Plus, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { FindingCard, FindingForm, Judge } from '@/kit/inspect';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle } from '@/kit/look';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field, IconBox, Notice, Pill } from '@/kit/ui';

function Door() {
    const form = useForm({ code: '' });
    return (
        <main data-area="control" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="For inspectors" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For inspectors</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">Your inspection</h1><p className="mt-2 text-lg">First open the link that you got. Then type the code that the centre told you.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/inspector/open'); }}>
                    <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>This page is a help. It takes nothing away from what the law lets you see or ask at the centre itself.</span></p>
        </main>
    );
}

function Ask() {
    const form = useForm({ words: '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/inspector/ask', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ words: '', key: newKey() }); } }); }}>
            <Field label="What do you need?" htmlFor="ask" error={form.errors.words}><textarea id="ask" rows={2} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" quiet icon={MessageCircleQuestion} className="sm:justify-self-start" disabled={form.processing}>Ask the centre</Button>
        </form>
    );
}

/** Lists, files one by one, questions and findings of one inspection. */
export default function Inspector({ open: o }: { open: InspectorPage | null }) {
    const message = useMessage();
    const [add, setAdd] = useState(false);
    if (!o) return <Door />;
    const row = (key: string, title: string, about: string, to: string, icon: typeof FileText) => <li key={key}><button type="button" aria-label={title} onClick={() => router.visit(to)} className="flex min-h-16 w-full items-center gap-4 rounded-3xl border-[1.5px] border-line bg-white p-3.5 text-left"><IconBox icon={icon} area="control" /><span className="min-w-0 flex-1 break-words"><b className="font-head text-lg">{title}</b><span className="block text-mute">{about}</span></span><Eye aria-hidden className="shrink-0 text-k" /></button></li>;
    return (
        <main data-area="control" style={ownStyle(o.look.colour)} className="mx-auto min-h-dvh w-full max-w-6xl px-4 py-6 sm:px-8"><Head title="Your inspection" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><OwnLogo logo={o.look.logo} /><b className="font-head text-xl break-words">{o.centre}</b></div><Button quiet icon={LogOut} onClick={() => router.post('/inspector/close')}>Close it</Button></header>
            <Notice message={message} />
            <section className="hero rounded-3xl p-5 lg:p-7"><p>{o.about.name}, {o.about.office}</p><h1 className="mt-1 text-3xl break-words">{o.about.why}</h1><p className="mt-1 text-lg break-words">{o.about.law}. Records from {day(o.recordsFrom)} to {day(o.recordsUntil)}</p><p className="mt-2"><Pill area="day">Until {day(o.until)}</Pill></p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.2fr]">
                <div className="grid gap-4">
                    <Card title="Lists" note="As the centre keeps them, now">{o.lists.length ? <ul className="grid gap-2.5">{o.lists.map((l) => row(l.key, l.title, l.about, `/inspector/lists/${l.key}`, FileText))}</ul> : <p>No list was chosen. Ask for what you need.</p>}</Card>
                    <Card title="Files of patients" note="Only the ones that you asked for">{o.files.length ? <ul className="grid gap-2.5">{o.files.map((f) => row(f.id, `Patient ${f.number}`, `${f.parts.map((p) => fileParts[p]).join(', ')}, ${day(f.from)} to ${day(f.until)}`, `/inspector/files/${f.id}`, FolderLock))}</ul> : <p>None. Say below which file you need, and why.</p>}</Card>
                    <Card title="Something is missing?" note="The centre answers here">{o.asks.length > 0 && <ul className="grid gap-2">{o.asks.map((a) => <li key={a.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{a.words}</b><span className="block text-mute">{when(a.at)}</span><span className="mt-1 block">{a.answer ?? 'No answer yet.'}</span></li>)}</ul>}<Ask /></Card>
                </div>
                <Card area="day" title="What you found" note="The centre sees each one at once, and answers here">
                    {add ? <FindingForm path="/inspector/find" today={o.today} onDone={() => setAdd(false)} /> : <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdd(true)}>Write a finding</Button>}
                    {o.findings.length > 0 && <ul className="mt-4 grid gap-3">{o.findings.map((f) => <FindingCard key={`${f.id}${f.state}`} f={f}>{f.state === 'done' && <Judge path={`/inspector/findings/${f.id}`} need={false} />}</FindingCard>)}</ul>}
                </Card>
            </div>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Each list and file that you open is written down. The page closes after {inspectRules.openMinutes} minutes. Use the code again to come back. It takes nothing away from what the law lets you see at the centre itself.</span></p>
        </main>
    );
}
