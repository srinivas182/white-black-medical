import { land } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { KeyRound, MessageSquareText, Smartphone } from 'lucide-react';
import type { FormEvent } from 'react';
import { Door, OpenLinks } from '@/kit/Door';
import { LanguageChoice } from '@/kit/LanguageChoice';
import { KeyButton, Secret } from '@/kit/SignInParts';
import { TestPeople, type TestGroup } from '@/kit/TestPeople';
import { Button, Field } from '@/kit/ui';

interface Props {
    sentTo: string | null; /** What is asked now. */ step: 'password' | 'code' | 'app';
    /** The password was right, this is the second proof. */ after: { works: boolean; app: boolean } | null;
    minutes: number; testCode: string | null; /** A test system where the team has one fixed code. */ team: boolean; /** The person typed an email. */ email: boolean; byEmail: boolean; people?: TestGroup[] | null;
}

/** Only on a test system, so it stays English. */
const onTest = 'This is a test system. All made-up people have the same password. Your team has it.';
const link = 'min-h-11 font-semibold underline underline-offset-4';
const other = () => router.post('/sign-in/other-number');

export default function SignIn(p: Props) {
    if (!p.sentTo) return <Who {...p} />;
    return p.step === 'password' ? <Password {...p} /> : <Code key={p.step} {...p} />;
}

function Who({ byEmail, people }: Props) {
    const form = useForm<{ who: string; phone?: string; email?: string }>({ who: '' });
    // One field for both: whoever types a letter or an @ means an email.
    const mail = byEmail && /[a-z@]/i.test(form.data.who);
    const send = (way: 'password' | 'code') => { form.transform((d) => ({ ...(mail ? { email: d.who } : { phone: d.who }), way }) as never); form.post('/sign-in'); };
    return (
        <Door icon={Smartphone} title={t`Sign in`} text={byEmail ? t`Type your phone number or your email. Then your password.` : t`Type your phone number. Then your password.`}>
            <LanguageChoice />
            <form onSubmit={(e) => { e.preventDefault(); send('password'); }} noValidate className="grid gap-3">
                <Field label={byEmail ? t`Phone number or email` : t`Phone number`} htmlFor="phone" error={form.errors.phone ?? form.errors.email}>
                    <span className="flex items-stretch gap-2">{!mail && <span className="num grid shrink-0 place-items-center rounded-2xl bg-k-tint px-3.5 text-2xl text-k-ink" data-testid="country">+{land().phone.code}</span>}
                        <input id="phone" type={byEmail ? 'text' : 'tel'} autoComplete={byEmail ? 'username' : 'tel'} inputMode={byEmail ? 'email' : 'tel'} autoCapitalize="none" spellCheck={false} autoFocus placeholder={land().phone.example} className={mail ? '!text-xl' : 'num !text-2xl'} value={form.data.who} onChange={(e) => form.setData('who', e.target.value)} /></span>
                </Field>
                <Button type="submit" className="min-h-14" disabled={form.processing}>{t`Continue`}</Button>
            </form>
            <div className="mt-2.5"><KeyButton path="/sign-in/key" /></div>
            <p className="mt-1 flex flex-wrap items-center gap-x-2"><span className="text-mute">{t`New here, or no password?`}</span><button type="button" className={link} disabled={form.processing} onClick={() => send('code')}>{t`Use a code`}</button><span className="text-mute">{t`Patients never pay for the app.`}</span></p>
            {people && <TestPeople groups={people} />}
            <OpenLinks join />
        </Door>
    );
}

function Password({ sentTo, email, team }: Props) {
    const form = useForm({ password: '' });
    return (
        <Door icon={KeyRound} title={t`Type your password`} text={t`For ${sentTo ?? ''}`}>
            <form onSubmit={(e) => { e.preventDefault(); form.post('/sign-in/password', { onFinish: () => form.reset() }); }} noValidate className="grid gap-3.5">
                {/* For the password manager of the browser. */}
                <input type="text" autoComplete="username" value={sentTo ?? ''} readOnly hidden />
                <Secret value={form.data.password} set={(v) => form.setData('password', v)} error={form.errors.password} />
                {team && <p className="rounded-2xl bg-[#fff1cf] p-3">{onTest}</p>}
                <Button type="submit" className="min-h-14" disabled={form.processing}>{t`Continue`}</Button>
            </form>
            <Button quiet icon={MessageSquareText} className="mt-3 w-full" onClick={() => router.post('/sign-in/send-code')}>{t`No password? Use a code`}</Button>
            <button type="button" className={`mt-3 ${link}`} onClick={other}>{email ? t`Another email` : t`Another number`}</button>
        </Door>
    );
}

function Code({ sentTo, step, after, minutes, testCode, team, email }: Props) {
    const app = step === 'app';
    const form = useForm({ code: '', own: false });
    const check = (e: FormEvent) => { e.preventDefault(); form.post(app ? '/sign-in/app' : '/sign-in/code', { onFinish: () => form.reset('code') }); };
    const words = app ? t`Open your authenticator app and type the 6 numbers. A recovery code works too.`
        : team ? 'This is a test system, so no message is sent. Type the test code of your team.'
            : email ? t`If ${sentTo ?? ''} belongs to an account, 6 numbers are on the way. They work for ${minutes} minutes. Look in the spam folder too.` : t`We sent 6 numbers to ${sentTo ?? ''}. They work for ${minutes} minutes.`;
    return (
        <Door icon={app ? KeyRound : MessageSquareText} title={app ? t`Type the code of the app` : t`Type the code`} text={words}>
            {testCode && !app && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4">{t`Test system, no message is sent. Your code is`}{' '}<b className="num text-xl" data-testid="code">{testCode}</b></p>}
            <form onSubmit={check} noValidate className="grid gap-3.5">
                <Field label={t`Code`} htmlFor="code" error={form.errors.code}>
                    <input id="code" inputMode={app ? 'text' : 'numeric'} autoComplete="one-time-code" maxLength={app ? 20 : 6} autoFocus className="num !text-3xl tracking-[0.3em]" value={form.data.code} onChange={(e) => form.setData('code', app ? e.target.value : e.target.value.replace(/\D/g, ''))} />
                </Field>
                {after && <label className="flex min-h-11 items-start gap-3 rounded-2xl bg-k-tint p-3"><input type="checkbox" className="mt-1 size-5 shrink-0" checked={form.data.own} onChange={(e) => form.setData('own', e.target.checked)} />
                    <span><b>{t`This is my own device`}</b><br />{after.works ? t`Then the password is enough here for 30 days. Not on a computer that others use.` : t`Then the password is enough here. Not on a device that others use.`}</span></label>}
                <Button type="submit" icon={KeyRound} className="min-h-14" disabled={form.processing}>{t`Sign in`}</Button>
            </form>
            {!team && <Button quiet className="mt-3 w-full" onClick={() => router.post('/sign-in/send-code')}>{app ? t`Send a code to my phone instead` : t`Send a new code`}</Button>}
            <button type="button" className={`mt-3 ${link}`} onClick={other}>{email ? t`Another email` : t`Another number`}</button>
            <p className="mt-2 text-mute">{t`Never tell this code to anyone. We will not call you to ask for it.`}</p>
        </Door>
    );
}
