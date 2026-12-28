import { money } from '@/kit/money';
import { areas, contrast, ink, readable, readableColour } from '@bwm/design';
import { router, useForm, usePage } from '@inertiajs/react';
import { Check, Contrast, CreditCard, ImagePlus, Images, MessageSquareText, Palette, Tag, Trash2, TriangleAlert } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { OwnLogo, ownStyle } from '@/kit/look';
import type { CentreFrame } from '@/kit/page';
import { Logo } from '@/kit/Shell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

type Props = CentreFrame & { own: { registered: string; name: string | null; messageName: string | null }; tellsTooMuch: string | null; address: string | null };

const swatches: [string, string][] = [['Blue', areas.centres.base], ['Green', areas.money.base], ['Pink', areas.support.base], ['Purple', areas.control.base], ['Petrol', areas.setup.base], ['Orange', areas.store.base], ['Gold', areas.day.base], ['Dark blue', ink.menu]];
const isColour = (c: string) => /^#[0-9a-f]{6}$/i.test(c);
const places = { pay: 'Payment page', tv: 'Television', bill: 'Bill' } as const;

/** Small pictures of the real pages, with what is typed now. */
function Preview({ name, registered, logo, colour, address }: { name: string; registered: string; logo: string | null; colour: string | null; address: string | null }) {
    const [at, setAt] = useState<keyof typeof places>('pay');
    return (
        <Card title="This is how it looks" note="Before you save. Only you see it.">
            <div role="group" aria-label="Where" className="mb-4 flex flex-wrap gap-2">{(Object.keys(places) as (keyof typeof places)[]).map((p) => <button key={p} type="button" aria-pressed={at === p} onClick={() => setAt(p)} className={`min-h-11 rounded-full border-2 px-4 font-semibold ${at === p ? 'border-k bg-k text-white' : 'border-line'}`}>{places[p]}</button>)}</div>
            <div data-testid="look-preview" data-area={at === 'pay' ? 'money' : at === 'tv' ? 'support' : 'day'} style={ownStyle(colour)} className="overflow-hidden rounded-3xl border-[1.5px] border-line p-4 sm:p-5">
                {at === 'pay' && (
                    <>
                        <div className="mb-3 flex flex-wrap items-center gap-3"><OwnLogo logo={logo} className="h-12 max-w-40 !p-0" /><div className="min-w-0"><p className="font-head text-xl font-bold break-words">{name}</p>{name !== registered && <p className="text-mute">Registered as {registered}</p>}</div></div>
                        <div className="hero rounded-3xl p-5 text-center"><span className="vivid mx-auto mb-3 grid size-12 place-items-center rounded-2xl text-white"><CreditCard size={24} aria-hidden /></span><p className="font-head text-3xl font-bold">R360 to pay</p><p>Bill 1024</p><span className="mt-4 flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-k font-head text-lg font-bold text-white"><Check size={20} aria-hidden />Pay R360</span></div>
                    </>
                )}
                {at === 'tv' && (
                    <>
                        <div className="mb-3 flex items-center gap-3">{logo ? <OwnLogo logo={logo} className="h-10 max-w-28 !p-0" /> : <span className="rounded-xl bg-ink p-1.5"><Logo size={26} /></span>}<p className="min-w-0 flex-1 font-head text-xl font-bold break-words">{name}</p><p className="num text-xl">09:30</p></div>
                        <div className="hero rounded-3xl p-5 text-center"><p>Number</p><p className="num text-8xl text-k-ink">12</p><p className="font-head text-2xl font-bold">Room 2</p></div>
                        <p className="mt-3 flex items-center justify-between gap-3 rounded-2xl bg-k-tint p-3">Check in with<b className="num text-2xl text-k-ink">4821</b></p>
                    </>
                )}
                {at === 'bill' && (
                    <>
                        <div className={`flex flex-wrap justify-between gap-3 border-b-2 pb-3 ${colour ? 'border-k' : 'border-ink'}`}><div><OwnLogo logo={logo} className="mb-2 h-12 max-w-44 !p-0" /><p className="font-head text-lg font-bold break-words">{registered}</p>{address && <p className="whitespace-pre-line">{address}</p>}</div><div><p className="font-head text-2xl font-bold">Invoice</p><p>Number 1024</p></div></div>
                        <p className="flex justify-between gap-3 py-3"><span>Doctor visit</span><span>{money(56_000)}</span></p><p className="flex justify-between gap-3 border-t border-line pt-3 font-bold"><span>Total</span><span>{money(56_000)}</span></p>
                        {name !== registered && <p className="mt-3 text-mute">Bills keep your registered name, because the tax office reads them.</p>}
                    </>
                )}
            </div>
        </Card>
    );
}

export default function Look({ own, tellsTooMuch, address, ...frame }: Props) {
    const { look } = frame;
    const pick = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const logoError = (usePage().props.errors as Record<string, string>).logo;
    const form = useForm({ name: own.name ?? own.registered, message_name: own.messageName ?? '', colour: look.colour ?? '' });
    const { data, errors } = form;
    const colour = isColour(data.colour) ? data.colour.toLowerCase() : null;
    const ratio = colour ? contrast('#ffffff', colour) : 0;
    const light = colour !== null && ratio < readable;
    const better = colour ? readableColour(colour) : null;
    const name = data.name.trim() || own.registered;
    const send = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (file) router.post('/centre/settings/look/logo', { logo: file }, { forceFormData: true, preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };
    const steps = [look.logo !== null, own.name !== null || own.messageName !== null, look.colour !== null].filter(Boolean).length;
    return (
        <CentreShell at="settings" title="Your look" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{steps === 0 ? 'Make it yours' : 'Patients see you, not us'}</h2><p className="mt-1 text-lg">Your logo, name and colour stand on the payment page, papers, television, menu and when patients book.</p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/centre/settings')}>Settings</Button>
            </section>
            {tellsTooMuch && <p role="alert" className="mt-4 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4"><TriangleAlert aria-hidden className="mt-0.5 shrink-0" /><span><b>Your name says &quot;{tellsTooMuch}&quot;.</b> Whoever sees an SMS on the phone of a patient can read why they come to you. Type a neutral name for messages below.</span></p>}
            <Tiles tiles={[
                { area: 'support', icon: Images, value: look.logo ? 'Yours' : 'None yet', label: 'Logo', note: look.logo ? 'On all pages' : 'PNG, JPG or WebP' },
                { area: 'centres', icon: Tag, value: own.name ? 'Own' : 'Registered', label: 'Name', note: own.name ? 'As patients know you' : 'As in your contract' },
                { area: 'control', icon: MessageSquareText, value: `${(own.messageName ?? own.name ?? own.registered).length}`, label: 'Letters in messages', note: 'Short names make short SMS' },
                { area: 'money', icon: Contrast, value: look.colour ? contrast('#ffffff', look.colour).toFixed(1) : 'Good', label: 'Easy to read', note: look.colour ? 'To 1. It needs 4.5' : 'Standard colours' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.1fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card title="Logo" note="We draw it again, so it is safe and loads fast.">
                        <div className="flex flex-wrap items-center gap-4">
                            {look.logo && <OwnLogo logo={look.logo} className="h-20 max-w-60 border-[1.5px] border-line !p-2" />}
                            <input ref={pick} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label="Logo file" onChange={send} />
                            <Button quiet icon={ImagePlus} disabled={busy} onClick={() => pick.current?.click()}>{busy ? 'One moment' : look.logo ? 'Choose another one' : 'Choose a logo'}</Button>
                            {look.logo && <Button quiet icon={Trash2} disabled={busy} onClick={() => router.delete('/centre/settings/look/logo', { preserveScroll: true, preserveState: true })}>Take off</Button>}
                        </div>
                        {logoError && <p role="alert" className="mt-2 font-semibold text-bad">{logoError}</p>}
                        <p className="mt-3 text-mute">Best with a white or clear background. At most 2 MB.</p>
                    </Card>
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/centre/settings/look', { preserveState: true, onSuccess: () => window.scrollTo(0, 0) }); }}>
                        <Card title="Name">
                            <div className="grid gap-4">
                                <Field label="Name that people see" htmlFor="name" error={errors.name}><input id="name" value={data.name} maxLength={60} autoComplete="off" onChange={(e) => form.setData('name', e.target.value)} /></Field>
                                <Field label="Name in messages" unit="at most 30 letters" htmlFor="message_name" error={errors.message_name}><input id="message_name" value={data.message_name} maxLength={30} autoComplete="off" placeholder={name.slice(0, 30)} onChange={(e) => form.setData('message_name', e.target.value)} /></Field>
                                <p className="rounded-2xl bg-k-tint p-3.5">Others can see a message on the phone. A name without an illness keeps your patients safe.</p>
                            </div>
                        </Card>
                        <Card title="Colour" note="For buttons, numbers and the menu.">
                            <div role="group" aria-label="Colour" className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                                {[['Standard', ''] as [string, string], ...swatches].map(([word, value]) => (
                                    <button key={word} type="button" aria-pressed={data.colour === value} onClick={() => form.setData('colour', value)} className={`grid min-h-20 place-items-center gap-1 rounded-2xl border-2 p-2 ${data.colour === value ? 'border-ink' : 'border-line'}`}>
                                        <span style={value ? { backgroundColor: value } : undefined} className={`grid size-9 place-items-center rounded-full text-white ${value ? '' : 'bg-ink'}`}>{data.colour === value ? <Check size={20} aria-hidden /> : !value && <Palette size={18} aria-hidden />}</span>{word}
                                    </button>
                                ))}
                            </div>
                            <div className="mt-4 flex items-end gap-2.5">
                                <div className="min-w-0 flex-1"><Field label="Or your own colour" unit="code, like #0b7450" htmlFor="colour" error={errors.colour}><input id="colour" value={data.colour} maxLength={7} autoComplete="off" spellCheck={false} onChange={(e) => form.setData('colour', e.target.value.trim())} /></Field></div>
                                <input type="color" aria-label="Pick a colour" value={colour ?? areas.centres.base} onChange={(e) => form.setData('colour', e.target.value)} className="!w-16 shrink-0 cursor-pointer !p-1.5" />
                            </div>
                            {light && better && (
                                <div role="alert" className="mt-4 rounded-2xl bg-[#fff1cf] p-4">
                                    <p><b>White words on this colour are hard to read.</b> Contrast {ratio.toFixed(1)} to 1. It needs {readable}.</p>
                                    <p className="my-3 flex flex-wrap gap-5 font-semibold"><span className="flex items-center gap-2"><span style={{ backgroundColor: colour }} className="size-9 rounded-full" />Yours</span><span className="flex items-center gap-2"><span style={{ backgroundColor: better }} className="size-9 rounded-full" />A bit darker</span></p>
                                    <Button quiet onClick={() => form.setData('colour', better)}>Use the darker one</Button>
                                </div>
                            )}
                        </Card>
                        <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing || light}>Save my look</Button>
                    </form>
                </div>
                <div className="min-w-0 lg:sticky lg:top-4"><Preview name={name} registered={own.registered} logo={look.logo} colour={better} address={address} /></div>
            </div>
        </CentreShell>
    );
}
