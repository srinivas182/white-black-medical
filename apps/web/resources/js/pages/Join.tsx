import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { useForm } from '@inertiajs/react';
import { Building2, Clock, FlaskConical, Handshake, Hospital, PartyPopper, PhoneCall, Rocket, Send, ShieldCheck, Stethoscope, type LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { Door } from '@/kit/Door';
import { Button, Choice, Field, IconBox } from '@/kit/ui';

const looks: Record<string, [LucideIcon, Area]> = { 'solo-gp': [Stethoscope, 'support'], centre: [Building2, 'centres'], diagnostics: [FlaskConical, 'setup'], hospital: [Hospital, 'control'] };
const next: [LucideIcon, Area, string][] = [
    [ShieldCheck, 'money', 'We check your practice number.'],
    [PhoneCall, 'centres', 'We call you to answer your questions and sign the agreement.'],
    [Building2, 'store', 'Your centre opens. You sign in with the phone number you gave us.'],
];

const begin: [LucideIcon, Area, string][] = [
    [Clock, 'day', 'Set your prices and hours, and practise a visit with made-up patients.'],
    [ShieldCheck, 'money', 'Type your two numbers. A person looks them up and calls you.'],
    [Building2, 'store', 'We open your practice. Then real patients can come, and the free days begin.'],
];

export default function Join({ packages, sent, alone, own, partner = null, agent = null, chosen = '' }: { /** Who told this practice about us. */ partner?: { name: string; code: string } | null; agent?: { name: string; code: string } | null; /** From the website: the package somebody tapped there. */ chosen?: string; packages: { key: string; title: string; for?: string }[]; sent: boolean; /** Doctors who work alone may begin at once. */ alone: { package: string; freeDays: number } | null; own: boolean }) {
    const form = useForm({ package: chosen, centre_name: '', town: '', practice_number: '', contact_name: '', phone: '', email: '', by: (partner ?? agent)?.code ?? '' });
    const { data, errors } = form;
    type Key = keyof typeof data;
    const change = (key: Key, value: string) => { form.setData(key, value); form.clearErrors(key); };
    const text = (key: Key) => ({ id: key, value: data[key], onChange: (e: { target: { value: string } }) => change(key, e.target.value) });

    if (sent && own) {
        return (
            <Door icon={Rocket} title="You can begin now" text="Sign in with the phone number that you gave us. Then:">
                <ol className="grid gap-3">{begin.map(([icon, area, words]) => <li key={words} data-area={area} className="flex items-center gap-4 rounded-3xl bg-k-tint p-4"><IconBox icon={icon} /><span className="text-lg">{words}</span></li>)}</ol>
                <a href="/sign-in" className="mt-6 flex min-h-14 items-center justify-center rounded-2xl bg-k px-5 font-head text-lg font-bold text-white">Sign in and begin</a>
            </Door>
        );
    }
    if (sent) {
        return (
            <Door icon={PartyPopper} title="We have your request" text="This happens next:">
                <ol className="grid gap-3">{next.map(([icon, area, words]) => <li key={words} data-area={area} className="flex items-center gap-4 rounded-3xl bg-k-tint p-4"><IconBox icon={icon} /><span className="text-lg">{words}</span></li>)}</ol>
                <p className="mt-6">You can sign in with your phone number to see how far it is.</p>
                <a href="/sign-in" className="mt-4 flex min-h-14 items-center justify-center rounded-2xl bg-k px-5 font-head text-lg font-bold text-white">Sign in</a>
            </Door>
        );
    }
    return (
        <Door icon={Handshake} title="Join with your practice" text="A few short answers. No payment and no contract on this page.">
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/join'); }} noValidate className="grid gap-5">
                <fieldset>
                    <legend className="mb-2 font-semibold">What are you?</legend>
                    <div className="grid gap-2.5 sm:grid-cols-2">{packages.map((p) => <Choice key={p.key} on={data.package === p.key} onPick={() => change('package', p.key)} title={p.title} icon={looks[p.key]?.[0]} area={looks[p.key]?.[1]} />)}</div>
                    {errors.package && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.package}</p>}
                </fieldset>
                {alone && data.package === alone.package && <p className="flex items-start gap-3 rounded-3xl bg-[#e2f6ec] p-4"><Rocket aria-hidden className="mt-0.5 shrink-0" /><span><b className="font-head text-lg">You can begin today</b><span className="block">Set up and practise at once. {alone.freeDays > 0 && `${alone.freeDays} days are free after we open your practice. `}No card, and no invoice without your yes.</span></span></p>}
                <Field label="Name of the practice or centre" htmlFor="centre_name" error={errors.centre_name}><input {...text('centre_name')} autoComplete="organization" /></Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Town or suburb" htmlFor="town" error={errors.town}><input {...text('town')} autoComplete="address-level2" /></Field>
                    <Field label="Practice number" unit="if known" htmlFor="practice_number" error={errors.practice_number}><input {...text('practice_number')} inputMode="numeric" autoComplete="off" placeholder="7 numbers" /></Field>
                    <Field label="Your name" htmlFor="contact_name" error={errors.contact_name}><input {...text('contact_name')} autoComplete="name" /></Field>
                    <Field label="Your phone number" htmlFor="phone" error={errors.phone}><input {...text('phone')} type="tel" inputMode="tel" autoComplete="tel" placeholder={land().phone.example} /></Field>
                    <Field label="Your email" unit="if you have one" htmlFor="email" error={errors.email}><input {...text('email')} type="email" autoComplete="email" autoCapitalize="none" placeholder="name@example.com" /></Field>
                </div>
                {partner && <div className="rounded-3xl bg-[#e8ecfe] p-4"><p className="font-head text-lg font-bold break-words">{partner.name} told you about us</p>
                    <p className="mt-1 break-words">This company gets a fee from us when your centre has paid for its package. You do not pay more. It sees the name and place of your practice, if it is open, and its own fee. It never sees patients or bills of patients.</p>
                    <label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={data.by === ''} onChange={(e) => change('by', e.target.checked ? '' : partner.code)} className="!size-6 !min-h-0 shrink-0" />Nobody sent me. Leave this company out</label></div>}
                {!partner && agent && <div className="rounded-3xl bg-[#e8ecfe] p-4"><p className="font-head text-lg font-bold break-words">{agent.name} told you about us</p>
                    <p className="mt-1 break-words">This person gets a commission from us when your centre has paid for its package. You do not pay more. The agent sees the name and town of your practice, and if it is open. Never patients, and never bills of patients.</p>
                    <label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={data.by === ''} onChange={(e) => change('by', e.target.checked ? '' : agent.code)} className="!size-6 !min-h-0 shrink-0" />Nobody sent me. Leave this person out</label></div>}
                <Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>Send my request</Button>
                <p>Do you sell equipment or supplies? <a href="/sell" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Open a shop</a></p>
                <p className="text-mute">We use your name and number only to answer this request.</p>
            </form>
        </Door>
    );
}
