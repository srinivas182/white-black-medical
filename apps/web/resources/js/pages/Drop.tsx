import { misses, repeatRules, type DropPage, type MissKey } from '@bwm/domain/repeat';
import { shownCode } from '@bwm/domain/script';
import { Head, router, useForm } from '@inertiajs/react';
import { CircleCheck, HandHelping, KeyRound, LogOut, PackageX, Phone, ShieldCheck, Snowflake } from 'lucide-react';
import { useState } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { useMessage } from '@/kit/page';
import { Tick } from '@/kit/parcel';
import { Chips, taken } from '@/kit/special';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

function Door({ code }: { code: string }) {
    const form = useForm({ code: code ? shownCode(code) : '' });
    return (
        <main data-area="setup" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="You bring something?" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For whoever brings something to a home</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">You bring something?</h1><p className="mt-2 text-lg">You need no account. Open it when you stand at the door.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/drop/open'); }}>
                    <Field label="Code on the outside" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wide uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>It stays open for {repeatRules.carryMinutes} minutes. You see nothing about the person or about what is inside.</span></p>
        </main>
    );
}

function Hand({ o }: { o: DropPage }) {
    const form = useForm({ named: false as boolean, code: '', old: false as boolean });
    return (
        <Card area="money" title="Give it to the right person"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/drop/hand', { preserveScroll: 'errors', onSuccess: (p) => { if (taken(p)) window.scrollTo(0, 0); else form.setData('code', ''); } }); }}>
            <Chips label="Who stands in front of you?" options={[['me', 'The person on the address'], ...(o.receiver ? [['other', o.receiver] as ['other', string]] : [])]} value={form.data.named ? 'other' : 'me'} onPick={(k) => form.setData('named', k === 'other')} />
            <Field label="Six numbers. Ask, never show" htmlFor="six" error={form.errors.code}><input id="six" inputMode="numeric" autoComplete="off" maxLength={6} placeholder="482913" className="font-head !text-3xl !font-bold tracking-widest" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value.replace(/\D/g, '')); form.clearErrors('code'); }} /></Field>
            <Tick on={form.data.old} set={(v) => { form.setData('old', v); form.clearErrors('old'); }} error={form.errors.old}>This person is older than 14. I said that medicine is inside{o.cold && ', and that it has to stay cold'}</Tick>
            <Button type="submit" icon={HandHelping} className="min-h-14 text-lg" disabled={form.processing}>I hand it over</Button></form></Card>
    );
}

function Miss() {
    const form = useForm({ why: '' as MissKey | '' });
    return <Card area="support" title="It does not work" note="Then it goes back to the pharmacy. Leave it with nobody"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/drop/miss', { preserveScroll: 'errors', onSuccess: () => window.scrollTo(0, 0) }); }}><Chips label="What happened?" options={Object.entries(misses) as [MissKey, string][]} value={form.data.why} onPick={(k) => { form.setData('why', k); form.clearErrors(); }} error={form.errors.why} /><Button quiet type="submit" icon={PackageX} disabled={form.processing}>I bring it back</Button></form></Card>;
}

/** One parcel for whoever brings it. No patient, no medicine. */
export default function Drop({ open: o, code }: { open: DropPage | null; code: string }) {
    const message = useMessage();
    const [help, setHelp] = useState(false);
    if (!o) return <Door code={code} />;
    const head = { sent: ['At the door', 'Ask for the six numbers first. Then hand it over.'], done: ['It is handed over', 'You are finished with this one. Thank you.'], miss: ['Bring it back', `To ${o.pharmacy}. Leave it with nobody.`], back: ['The pharmacy has it again', 'You are finished with this one.'], ready: ['Not on the way yet', 'Ask the pharmacy.'] }[o.state];
    return (
        <main data-area="setup" className="mx-auto min-h-dvh w-full max-w-4xl px-4 py-6 sm:px-8"><Head title="One parcel" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><MiniFlower /><b className="font-head text-xl break-words">{o.pharmacy}</b></div><Button quiet icon={LogOut} onClick={() => router.post('/drop/close')}>Close</Button></header>
            <Notice message={message} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h1 className="flex items-center gap-3 text-3xl">{o.state === 'done' && <CircleCheck aria-hidden className="shrink-0 text-good" />}{head![0]}</h1><p className="mt-1 text-lg break-words">{head![1]}</p>{o.cold && o.state !== 'done' && <p className="mt-2"><Pill area="setup" icon={Snowflake}>Has to stay cold</Pill></p>}</section>
            {o.state === 'sent' && <div className="mt-4 grid items-start gap-4 md:grid-cols-2">{o.locked ? <Card area="support" title="Too many wrong numbers"><p>Bring it back. Only the pharmacy can hand it over now.</p></Card> : <Hand o={o} />}<Miss /></div>}
            {o.state !== 'done' && <div className="mt-4">{help ? <Card title="Call the pharmacy"><a href={`tel:${o.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 text-lg font-bold underline underline-offset-4"><Phone size={20} aria-hidden />{o.phone}</a></Card> : <Button quiet icon={Phone} onClick={() => setHelp(true)}>Something is wrong?</Button>}</div>}
        </main>
    );
}
