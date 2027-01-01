import { land } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { KeyRound, MessageSquareText, Smartphone } from 'lucide-react';
import type { FormEvent } from 'react';
import { Door, OpenLinks } from '@/kit/Door';
import { LanguageChoice } from '@/kit/LanguageChoice';
import { Button, Field } from '@/kit/ui';

export default function SignIn({ sentTo, minutes, testCode, team }: { sentTo: string | null; minutes: number; testCode: string | null; /** A test system where the team has one fixed code. */ team: boolean }) {
    const phone = useForm({ phone: '' });
    const code = useForm({ code: '' });
    const send = (e: FormEvent) => { e.preventDefault(); phone.post('/sign-in'); };
    const check = (e: FormEvent) => { e.preventDefault(); code.post('/sign-in/code', { onFinish: () => code.reset() }); };

    if (!sentTo) {
        return (
            <Door icon={Smartphone} title={t`Sign in`} text={t`Type your phone number. We send you a code. No password to remember.`}>
                <LanguageChoice />
                <form onSubmit={send} noValidate className="grid gap-4">
                    <Field label={t`Phone number`} htmlFor="phone" error={phone.errors.phone}>
                        <span className="flex items-stretch gap-2"><span className="num grid shrink-0 place-items-center rounded-2xl bg-k-tint px-3.5 text-2xl text-k-ink" data-testid="country">+{land().phone.code}</span>
                        <input id="phone" type="tel" autoComplete="tel" inputMode="tel" autoFocus placeholder={land().phone.example} className="num !text-2xl" value={phone.data.phone} onChange={(e) => phone.setData('phone', e.target.value)} /></span>
                    </Field>
                    <Button type="submit" className="min-h-14" disabled={phone.processing}>{t`Send me a code`}</Button>
                </form>
                <p className="mt-6 text-mute">{t`New here? It is the same step. Patients never pay for the app.`}</p>
                <OpenLinks />
                <a href="/join" className="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{t`Join with a practice, laboratory or hospital`}</a>
            </Door>
        );
    }

    return (
        <Door icon={MessageSquareText} title={t`Type the code`} text={team ? 'This is a test system, so no message is sent. Type the test code of your team.' : t`We sent 6 numbers to ${sentTo}. They work for ${minutes} minutes.`}>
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
