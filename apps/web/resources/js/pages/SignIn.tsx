import { land } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { ChevronRight, KeyRound, MessageSquareText, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Door, OpenLinks } from '@/kit/Door';
import { LanguageChoice } from '@/kit/LanguageChoice';
import { Button, Field } from '@/kit/ui';

/** Made-up people of a test system. */
interface Group { title: string; people: { phone: string; email: string; role: string; name: string; words: string; /** Their own page asks for it. */ born: string | null }[] }
interface Props { sentTo: string | null; minutes: number; testCode: string | null; /** A test system where the team has one fixed code. */ team: boolean; /** The code went to an email. */ email: boolean; byEmail: boolean; people?: Group[] | null }

export default function SignIn({ sentTo, minutes, testCode, team, email, byEmail, people }: Props) {
    const [mail, setMail] = useState(false);
    const form = useForm({ phone: '', email: '' });
    const code = useForm({ code: '' });
    const send = (e: FormEvent) => { e.preventDefault(); form.transform((d) => (mail ? { phone: '', email: d.email } : { phone: d.phone, email: '' })); form.post('/sign-in'); };
    const check = (e: FormEvent) => { e.preventDefault(); code.post('/sign-in/code', { onFinish: () => code.reset() }); };

    if (!sentTo) {
        return (
            <Door icon={Smartphone} title={t`Sign in`} text={mail ? 'Type the email address that you added to your account. We send you a code.' : t`Type your phone number. We send you a code. No password to remember.`}>
                <LanguageChoice />
                <form onSubmit={send} noValidate className="grid gap-4">
                    {mail ? (
                        <Field label="Email" htmlFor="email" error={form.errors.email}><input id="email" type="email" autoComplete="email" autoCapitalize="none" autoFocus placeholder="name@example.com" className="!text-xl" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
                    ) : (
                        <Field label={t`Phone number`} htmlFor="phone" error={form.errors.phone}>
                            <span className="flex items-stretch gap-2"><span className="num grid shrink-0 place-items-center rounded-2xl bg-k-tint px-3.5 text-2xl text-k-ink" data-testid="country">+{land().phone.code}</span>
                            <input id="phone" type="tel" autoComplete="tel" inputMode="tel" autoFocus placeholder={land().phone.example} className="num !text-2xl" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></span>
                        </Field>
                    )}
                    <Button type="submit" className="min-h-14" disabled={form.processing}>{t`Send me a code`}</Button>
                    {byEmail && <Button quiet onClick={() => { setMail(!mail); form.clearErrors(); }}>{mail ? 'Use my phone number' : 'Use my email'}</Button>}
                </form>
                {people && (
                    <section className="mt-6 rounded-3xl bg-k-tint p-4" aria-labelledby="try">
                        <h2 id="try" className="text-xl">Try it as somebody</h2><p className="mt-1">A test system with made-up people. Tap a role, then type the test code of your team.</p>
                        <div className="mt-3 grid gap-2">{people.map((g) => (
                            <details key={g.title} className="rounded-2xl bg-white px-3.5"><summary className="flex min-h-12 cursor-pointer items-center justify-between font-semibold">{g.title}<span className="text-mute">{g.people.length}</span></summary>
                                <ul className="grid gap-1 pb-3">{g.people.map((p) => <li key={p.phone}><button type="button" onClick={() => router.post('/sign-in', { phone: p.phone })} className="flex min-h-12 w-full items-center gap-3 rounded-xl px-2 py-1.5 text-left hover:bg-k-tint"><span className="min-w-0 flex-1"><b>{p.role}</b><span className="block text-mute">{p.name}. {p.words}</span><span className="num block text-[1rem]">{p.phone}{p.born && `, born ${p.born}`}</span></span><ChevronRight size={20} aria-hidden /></button></li>)}</ul></details>
                        ))}</div>
                    </section>
                )}
                <p className="mt-6 text-mute">{t`New here? It is the same step. Patients never pay for the app.`}</p>
                <OpenLinks />
                <a href="/join" className="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{t`Join with a practice, laboratory or hospital`}</a>
            </Door>
        );
    }

    const words = team ? 'This is a test system, so no message is sent. Type the test code of your team.' : email ? `If ${sentTo} belongs to an account, 6 numbers are on the way. They work for ${minutes} minutes. Look in the spam folder too.` : t`We sent 6 numbers to ${sentTo}. They work for ${minutes} minutes.`;
    return (
        <Door icon={MessageSquareText} title={t`Type the code`} text={words}>
            {testCode && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4">{t`Test system, no message is sent. Your code is`}{' '}<b className="num text-xl" data-testid="code">{testCode}</b></p>}
            <form onSubmit={check} noValidate className="grid gap-4">
                <Field label={t`Code`} htmlFor="code" error={code.errors.code}>
                    <input id="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} autoFocus className="num !text-3xl tracking-[0.3em]" value={code.data.code} onChange={(e) => code.setData('code', e.target.value.replace(/\D/g, ''))} />
                </Field>
                <Button type="submit" icon={KeyRound} className="min-h-14" disabled={code.processing}>{t`Sign in`}</Button>
            </form>
            <Button quiet className="mt-3 w-full" onClick={() => router.post('/sign-in/other-number')}>{t`Use another number or get a new code`}</Button>
            <p className="mt-6 text-mute">{t`Never tell this code to anyone. We will not call you to ask for it.`}</p>
        </Door>
    );
}
