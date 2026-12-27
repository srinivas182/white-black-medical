import { newKey } from '@bwm/domain/bill';
import { collectRules, type CarryPage } from '@bwm/domain/collect';
import { keeps, shownSample } from '@bwm/domain/lab';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, LogOut, PackageCheck, Phone, ShieldCheck, Truck } from 'lucide-react';
import { useState } from 'react';
import { Hands, Warm, warmSaid } from '@/kit/collect';
import { MiniFlower } from '@/kit/Flower';
import { when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { useMessage } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

function Door({ code }: { code: string }) {
    const form = useForm({ code: code ? shownSample(code) : '' });
    return (
        <main data-area="setup" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="For couriers" />
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For couriers</p></div></header>
            <Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">You carry a bag?</h1><p className="mt-2 text-lg">You need no account. Say that you have it, and later who took it.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/carry/open'); }}>
                    <Field label="Code on the outside of the bag" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wide uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button>
                </form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>You see where the bag goes, for {collectRules.carryMinutes} minutes. You see nothing about the people whose samples are in it.</span></p>
        </main>
    );
}

function Give({ path, label, button, start, o, icon, area }: { path: string; label: string; button: string; start: string; o: CarryPage; icon: typeof Truck; area: 'setup' | 'money' }) {
    const form = useForm({ key: newKey(), who: start, degrees: '', no_temp: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const id = path.slice(1).replace('/', '-');
    return (
        <Card area={area} title={button}><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ...warmSaid(d) }) as never); form.post(path, { preserveScroll: 'errors', onSuccess: (p) => { if (taken(p)) form.setData({ key: newKey(), who: start, degrees: '', no_temp: '' }); } }); }}>
            <Field label={label} htmlFor={`${id}-who`} error={errors.who}><input id={`${id}-who`} maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>
            <Warm id={`${id}-warm`} data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors(); }} error={errors.degrees} low={o.low} high={o.high} />
            <Button type="submit" icon={icon} className="min-h-14" disabled={form.processing}>{button}</Button></form></Card>
    );
}

/** One bag for whoever carries it. No patient, no test. */
export default function Carry({ open: o, code, who }: { open: (CarryPage & { look: OwnLook }) | null; code: string; who: string }) {
    const message = useMessage();
    const [next, setNext] = useState(false);
    if (!o) return <Door code={code} />;
    // Whoever has just said "I have it" is not asked again.
    const mine = who !== '' && o.hands.at(-1)?.taker === who && !next;
    const call = (name: string, phone: string) => phone && <a href={`tel:${phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={19} aria-hidden />{name}, {phone}</a>;
    return (
        <main data-area="setup" style={ownStyle(o.look.colour)} className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="One bag" />
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><OwnLogo logo={o.look.logo} /><b className="font-head text-xl break-words">{o.centre}</b></div><Button quiet icon={LogOut} onClick={() => router.post('/carry/close')}>Close</Button></header>
            <Notice message={message} />
            <section className="hero rounded-3xl p-5 lg:p-7"><p>To</p><h1 className="text-3xl break-words">{o.lab}</h1><p className="mt-1 text-lg">{o.tubes} {o.tubes === 1 ? 'tube' : 'tubes'}. {keeps[o.keep]}.</p><p className="mt-2">{o.there ? <Pill area="money">It has arrived</Pill> : <Pill area={o.late ? 'support' : 'day'}>There before {when(o.expected)}</Pill>}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {!o.there && <div className="grid gap-4">{!mine && <Give key={`t${o.hands.length}`} path="/carry/take" label="Your name" button="I have it now" start={next ? '' : who} o={o} icon={Truck} area="setup" />}<Give key={`g${o.hands.length}`} path="/carry/give" label="Who took it at the laboratory?" button="I gave it to the laboratory" start="" o={o} icon={PackageCheck} area="money" />{mine && <Button quiet icon={Truck} onClick={() => setNext(true)}>Another courier has it now</Button>}</div>}
                <div className="grid gap-4"><Card title="Who had it"><Hands rows={o.hands} /></Card><Card area="support" title="Something is wrong?" note="Call before you open anything"><div className="grid">{call(o.centre, o.phone)}{call(o.lab, o.labPhone)}</div></Card></div>
            </div>
        </main>
    );
}
