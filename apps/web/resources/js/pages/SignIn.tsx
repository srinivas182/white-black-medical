import { land } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Eye, EyeOff, KeyRound, MessageSquareText, Smartphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Door, OpenLinks } from '@/kit/Door';
import { LanguageChoice } from '@/kit/LanguageChoice';
import { TestPeople, type TestGroup } from '@/kit/TestPeople';
import { Button, Field } from '@/kit/ui';

/** Only on a test system, so it stays English. */
const startAgain = 'Start again';
interface Props { sentTo: string | null; minutes: number; testCode: string | null; /** A test system where the team has one fixed code. */ team: boolean; /** The code went to an email. */ email: boolean; byEmail: boolean; /** The code was right. Now the password of the test system. */ password: boolean; people?: TestGroup[] | null }

export default function SignIn({ sentTo, minutes, testCode, team, email, byEmail, password, people }: Props) {
    const form = useForm<{ who: string; phone?: string; email?: string }>({ who: '' });
    const [seen, setSeen] = useState(false);
    const secret = useForm({ password: '' });
    // One field for both: whoever types a letter or an @ means an email.
    const mail = byEmail && /[a-z@]/i.test(form.data.who);
    const code = useForm({ code: '' });
    const send = (e: FormEvent) => { e.preventDefault(); form.transform((d) => (mail ? { email: d.who } : { phone: d.who }) as never); form.post('/sign-in'); };
    const check = (e: FormEvent) => { e.preventDefault(); code.post('/sign-in/code', { onFinish: () => code.reset() }); };

    if (password) {
        return (
            <Door icon={KeyRound} title="Type the password" text="The password of the test system. It is the same for all made-up people.">
                <form onSubmit={(e) => { e.preventDefault(); secret.post('/sign-in/password', { onFinish: () => secret.reset() }); }} noValidate className="grid gap-3.5">
                    <Field label="Password" htmlFor="password" error={secret.errors.password}>
                        <span className="flex items-stretch gap-2"><input id="password" type={seen ? 'text' : 'password'} autoComplete="current-password" autoCapitalize="none" autoFocus className="!text-xl" value={secret.data.password} onChange={(e) => secret.setData('password', e.target.value)} />
                            <button type="button" aria-pressed={seen} aria-label="Show the password" onClick={() => setSeen(!seen)} className="grid w-14 shrink-0 place-items-center rounded-2xl border-[1.5px] border-line">{seen ? <EyeOff size={22} aria-hidden /> : <Eye size={22} aria-hidden />}</button></span>
                    </Field>
                    <Button type="submit" className="min-h-14" disabled={secret.processing}>{t`Sign in`}</Button>
                </form>
                <Button quiet className="mt-3 w-full" onClick={() => router.post('/sign-in/other-number')}>{startAgain}</Button>
            </Door>
        );
    }

    if (!sentTo) {
        return (
            <Door icon={Smartphone} title={t`Sign in`} text={byEmail ? t`Type your phone number or your email. We send you a code.` : t`Type your phone number. We send you a code. No password to remember.`}>
                <LanguageChoice />
                <form onSubmit={send} noValidate className="grid gap-3.5">
                    <Field label={byEmail ? t`Phone number or email` : t`Phone number`} htmlFor="phone" error={form.errors.phone ?? form.errors.email}>
                        <span className="flex items-stretch gap-2">{!mail && <span className="num grid shrink-0 place-items-center rounded-2xl bg-k-tint px-3.5 text-2xl text-k-ink" data-testid="country">+{land().phone.code}</span>}
                            <input id="phone" type={byEmail ? 'text' : 'tel'} autoComplete={byEmail ? 'username' : 'tel'} inputMode={byEmail ? 'email' : 'tel'} autoCapitalize="none" spellCheck={false} autoFocus placeholder={land().phone.example} className={mail ? '!text-xl' : 'num !text-2xl'} value={form.data.who} onChange={(e) => form.setData('who', e.target.value)} /></span>
                    </Field>
                    <Button type="submit" className="min-h-14" disabled={form.processing}>{t`Send me a code`}</Button>
                </form>
                {people && <TestPeople groups={people} />}
                <p className="mt-6 text-mute">{t`New here? It is the same step. Patients never pay for the app.`}</p>
                <OpenLinks />
                <a href="/join" className="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{t`Join with a practice, laboratory or hospital`}</a>
            </Door>
        );
    }

    const words = team ? 'This is a test system, so no message is sent. Type the test code of your team.' : email ? t`If ${sentTo} belongs to an account, 6 numbers are on the way. They work for ${minutes} minutes. Look in the spam folder too.` : t`We sent 6 numbers to ${sentTo}. They work for ${minutes} minutes.`;
    return (
        <Door icon={MessageSquareText} title={t`Type the code`} text={words}>
            {testCode && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4">{t`Test system, no message is sent. Your code is`}{' '}<b className="num text-xl" data-testid="code">{testCode}</b></p>}
            <form onSubmit={check} noValidate className="grid gap-3.5">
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
