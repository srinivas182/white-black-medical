import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { useForm } from '@inertiajs/react';
import { Building2, FlaskConical, Handshake, Hospital, PartyPopper, PhoneCall, Send, ShieldCheck, Stethoscope, type LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { Door } from '@/kit/Door';
import { Button, Choice, Field, IconBox } from '@/kit/ui';

const looks: Record<string, [LucideIcon, Area]> = { 'solo-gp': [Stethoscope, 'support'], centre: [Building2, 'centres'], diagnostics: [FlaskConical, 'setup'], hospital: [Hospital, 'control'] };
const next: [LucideIcon, Area, string][] = [
    [ShieldCheck, 'money', 'We check your practice number.'],
    [PhoneCall, 'centres', 'We call you to answer your questions and sign the agreement.'],
    [Building2, 'store', 'Your centre opens. You sign in with the phone number you gave us.'],
];

export default function Join({ packages, sent }: { packages: { key: string; title: string }[]; sent: boolean }) {
    const form = useForm({ package: '', centre_name: '', town: '', practice_number: '', contact_name: '', phone: '' });
    const { data, errors } = form;
    type Key = keyof typeof data;
    const change = (key: Key, value: string) => { form.setData(key, value); form.clearErrors(key); };
    const text = (key: Key) => ({ id: key, value: data[key], onChange: (e: { target: { value: string } }) => change(key, e.target.value) });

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
        <Door icon={Handshake} title="Join with your practice" text="Six short answers. No payment and no contract on this page.">
            <form onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/join'); }} noValidate className="grid gap-5">
                <fieldset>
                    <legend className="mb-2 font-semibold">What are you?</legend>
                    <div className="grid gap-2.5 sm:grid-cols-2">{packages.map((p) => <Choice key={p.key} on={data.package === p.key} onPick={() => change('package', p.key)} title={p.title} icon={looks[p.key]?.[0]} area={looks[p.key]?.[1]} />)}</div>
                    {errors.package && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.package}</p>}
                </fieldset>
                <Field label="Name of the practice or centre" htmlFor="centre_name" error={errors.centre_name}><input {...text('centre_name')} autoComplete="organization" /></Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Town or suburb" htmlFor="town" error={errors.town}><input {...text('town')} autoComplete="address-level2" /></Field>
                    <Field label="Practice number" unit="if known" htmlFor="practice_number" error={errors.practice_number}><input {...text('practice_number')} inputMode="numeric" autoComplete="off" placeholder="7 numbers" /></Field>
                    <Field label="Your name" htmlFor="contact_name" error={errors.contact_name}><input {...text('contact_name')} autoComplete="name" /></Field>
                    <Field label="Your phone number" htmlFor="phone" error={errors.phone}><input {...text('phone')} type="tel" inputMode="tel" autoComplete="tel" placeholder={land().phone.example} /></Field>
                </div>
                <Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>Send my request</Button>
                <p>Do you sell equipment or supplies? <a href="/sell" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Open a shop</a></p>
                <p className="text-mute">We use your name and number only to answer this request.</p>
            </form>
        </Door>
    );
}
