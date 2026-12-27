import { newKey } from '@bwm/domain/bill';
import { keeps, plainSample, shownSample, tubes, type DoorBag } from '@bwm/domain/lab';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, LogOut, Phone, ShieldCheck } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Warm, warmSaid } from '@/kit/collect';
import { MiniFlower } from '@/kit/Flower';
import { AnswerTube, Cap, StatePill, when } from '@/kit/lab';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { Button, Card, Field, Notice, Pill } from '@/kit/ui';

function Frame({ children, colour }: { children: ReactNode; colour?: string | null }) {
    return <main data-area="setup" style={ownStyle(colour)} className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="Samples for your laboratory" />{children}</main>;
}

function Door({ code }: { code: string }) {
    const form = useForm({ code: code ? shownSample(code) : '' });
    return (
        <Frame>
            <div className="mx-auto max-w-xl">
                <header className="mb-4 flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">For laboratories</p></div></header>
                <Notice message={useMessage()} />
                <section className="hero rounded-3xl p-6 sm:p-8">
                    <h1 className="text-4xl">What came in the bag?</h1><p className="mt-2 text-lg">You need no account. Say which tubes are there, and the centre knows it at once.</p>
                    <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/lab/open'); }}>
                        <Field label="Code on the paper" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wide uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                        <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open the bag</Button>
                    </form>
                </section>
                <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>You see one bag, for half an hour. Results are not sent here.</span></p>
            </div>
        </Frame>
    );
}

function Arrived({ who }: { who: string }) {
    const form = useForm({ key: newKey(), degrees: '', no_temp: '' });
    const errors = form.errors as Record<string, string | undefined>;
    return <Card area="setup" title="First, the box"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ...warmSaid(d), who }) as never); form.post('/lab/warm', { preserveScroll: 'errors' }); }}><Warm id="arrived" data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors(); }} error={errors.degrees ?? errors.who} /><Button type="submit" disabled={form.processing}>Write it down</Button></form></Card>;
}

export default function Lab({ open, code, who: before }: { open: { bag: DoorBag; look: OwnLook } | null; code: string; who: string }) {
    const [who, setWho] = useState(before);
    const [scan, setScan] = useState('');
    const all = useForm({ counted: '' });
    const message = useMessage();
    if (!open) return <Door code={code} />;
    const { bag: b, look } = open;
    const left = b.tubes.filter((t) => t.state === 'sent');
    const plain = plainSample(scan);
    const shown = plain ? b.tubes.filter((t) => t.code.includes(plain)) : b.tubes;
    const errors = all.errors as Record<string, string | undefined>;
    return (
        <Frame colour={look.colour}>
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-4"><OwnLogo logo={look.logo} className="h-14 max-w-48 !p-0" /><div className="min-w-0"><h1 className="text-3xl break-words">{left.length ? `${left.length} ${left.length === 1 ? 'tube' : 'tubes'} to look at` : 'All done. Thank you'}</h1><p className="break-words">From {b.centre} for {b.lab}. Left {when(b.sent)} with {b.carrier}. {keeps[b.keep]}.</p></div></div><Button quiet icon={LogOut} onClick={() => router.post('/lab/close')}>Close</Button></header>
            <Notice message={message} />
            <div className="grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="Tubes" note="Compare name and birth date with the tube" className="max-lg:order-2">
                    <div className="mb-3"><Field label="Find a tube" unit="scan it" htmlFor="scan"><input id="scan" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={40} value={scan} onChange={(e) => setScan(e.target.value)} /></Field></div>
                    {shown.length === 0 && <p className="rounded-2xl bg-[#fff1cf] p-4"><b>This tube is not on the list of this bag.</b> Call the centre.</p>}
                    <ul className="grid gap-3">{shown.map((t) => <li key={t.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-3"><span className="flex min-w-0 items-center gap-3"><Cap tube={t.tube} /><span className="min-w-0"><b className="block font-head text-lg break-words">{t.patient}</b><span className="block">Born {day(t.born)}</span><span className="block text-mute">{shownSample(t.code, t.code.length !== 10)}, {tubes[t.tube].toLowerCase()}, taken {when(t.taken)}</span></span></span>{t.state === 'sent' ? t.late && <Pill area="support">Late</Pill> : <StatePill s={t} />}</div>{t.problem && <p className="break-words">{t.problem}</p>}{t.state === 'sent' && <AnswerTube path="/lab/answer" more={{ tube: t.id, who }} about={t.patient} lost="Not in the bag" />}</li>)}</ul>
                </Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="day" title="You"><Field label="Your name" htmlFor="who" error={errors.who}><input id="who" maxLength={80} autoComplete="name" value={who} onChange={(e) => { setWho(e.target.value); all.clearErrors(); }} /></Field></Card>
                    {b.warm && <Arrived who={who} />}
                    {left.length > 0 && <Card area="money" title="All are there and fine"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); all.transform((d) => ({ ...d, who })); all.post('/lab/all', { preserveScroll: 'errors' }); }}><Field label="Count the tubes. How many?" htmlFor="counted" error={errors.counted}><input id="counted" inputMode="numeric" maxLength={3} value={all.data.counted} onChange={(e) => { all.setData('counted', e.target.value.replace(/\D/g, '')); all.clearErrors('counted'); }} /></Field><Button type="submit" disabled={all.processing}>All received</Button></form></Card>}
                    {b.phone && <Card area="support" title="Call the centre"><a href={`tel:${b.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={19} aria-hidden />{b.phone}</a></Card>}
                </div>
            </div>
        </Frame>
    );
}
