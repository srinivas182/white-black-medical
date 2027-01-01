import { router, useForm } from '@inertiajs/react';
import { Check, Copy, ShieldCheck } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Door } from '@/kit/Door';
import { signOut } from '@/kit/Shell';
import { KeyButton, Secret } from '@/kit/SignInParts';
import { Button, Field } from '@/kit/ui';

type Way = 'test' | 'key' | 'app' | 'password' | 'code' | 'choose' | 'setup' | 'none';
interface Props { way: Way; ways: Way[]; /** HQ and owners: the app or the fingerprint is needed. */ strong: boolean; setup: { secret: string; picture: string } | null; recoveryCodes: string[] | null; sentTo: string | null; testCode: string | null }

const asks: Record<Way, { title: string; text: string; to: string; other: string }> = {
    test: { title: 'One more step', text: 'This is a test system. Type the test code of your team.', to: '/second-step', other: '' },
    key: { title: 'One more step', text: 'Show your fingerprint or your face.', to: '', other: 'Fingerprint or face' },
    app: { title: 'One more step', text: 'Open your authenticator app and type the 6 numbers. A recovery code works too.', to: '/second-step', other: 'Authenticator app' },
    password: { title: 'Type your password', text: 'You work with data of patients. So we ask for two different things.', to: '/second-step/password', other: 'Password' },
    code: { title: 'A code to your phone', text: 'We send 6 numbers to your phone.', to: '/second-step/code', other: 'Code to my phone' },
    choose: { title: 'Choose a password', text: 'You work with data of patients. So you sign in with a password and a code.', to: '/second-step/choose', other: 'Choose a password' },
    setup: { title: 'Connect an authenticator app', text: 'Open an app such as Google or Microsoft Authenticator on your phone and scan the picture.', to: '/second-step/set-up', other: 'Authenticator app' },
    none: { title: 'Ask for help', text: 'You have a password, and a code alone is not enough at work. Ask the owner of your centre: under Team they can let you choose a new password.', to: '', other: '' },
};

export default function SecondStep({ way, ways, strong, setup, recoveryCodes, sentTo, testCode }: Props) {
    const form = useForm({ code: '', password: '' });
    const [copied, setCopied] = useState(false);
    const ask = asks[way];
    const go = (e: FormEvent) => { e.preventDefault(); form.post(ask.to, { onFinish: () => form.reset() }); };

    if (recoveryCodes) {
        const copy = () => navigator.clipboard?.writeText(recoveryCodes.join('\n')).then(() => setCopied(true), () => undefined);
        return (
            <Door icon={ShieldCheck} title="Keep these codes safe" text="Lost your phone? Each code lets you in once. We show them only now. Print them or write them down.">
                <ul className="grid grid-cols-2 gap-2.5">{recoveryCodes.map((c) => <li key={c} className="num rounded-2xl bg-k-tint p-3 text-center text-lg">{c}</li>)}</ul>
                <div className="mt-5 grid gap-2.5 sm:grid-cols-2">
                    <Button quiet icon={copied ? Check : Copy} onClick={copy}>{copied ? 'Copied' : 'Copy the codes'}</Button>
                    <Button onClick={() => router.visit('/start')}>I have saved them</Button>
                </div>
            </Door>
        );
    }

    const field: ReactNode = way === 'password' || way === 'choose'
        ? <Secret isNew={way === 'choose'} label={way === 'choose' ? 'New password, 10 letters or more' : 'Password'} value={form.data.password} set={(v) => form.setData('password', v)} error={form.errors.password} />
        : <Field label={way === 'app' || way === 'setup' ? 'Code from the app' : 'Code'} htmlFor="code" error={form.errors.code}>
            <input id="code" autoComplete="one-time-code" inputMode={way === 'app' ? 'text' : 'numeric'} autoFocus className="num !text-2xl tracking-widest" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
        </Field>;
    const button = { test: 'Continue', app: 'Continue', password: 'Continue', code: 'Continue', choose: 'Save the password', setup: 'Connect the app' } as Partial<Record<Way, string>>;
    const others = ways.filter((w) => w !== way);
    const unsent = way === 'code' && !sentTo;

    return (
        <Door icon={ShieldCheck} title={ask.title} text={way === 'code' && sentTo ? `We sent 6 numbers to ${sentTo}.` : strong && way === 'setup' ? `You can change money and people here. So a code to the phone is not enough. ${ask.text}` : ask.text}>
            {setup && (
                <div className="mb-4 flex flex-wrap items-center gap-4 rounded-3xl bg-k-tint p-3">
                    <img src={setup.picture} alt="Picture to scan with the authenticator app" width={148} height={148} className="rounded-2xl bg-white p-2" />
                    <div className="min-w-44 flex-1"><p className="font-semibold">Cannot scan? Type this key:</p><p className="mt-1 break-all" data-testid="secret">{setup.secret.match(/.{1,4}/g)?.join(' ')}</p></div>
                </div>
            )}
            {way === 'choose' && <p className="mb-3 rounded-2xl bg-k-tint p-3">Three or four words that only you put together are strong and easy to remember.</p>}
            {testCode && way === 'code' && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-4">Test system, no message is sent. Your code is <b className="num text-xl" data-testid="code">{testCode}</b></p>}
            {way === 'key' ? <KeyButton path="/second-step/key" /> : unsent ? <Button className="min-h-14 w-full" onClick={() => router.post('/second-step/send-code')}>Send me a code</Button> : way !== 'none' && (
                <form onSubmit={go} noValidate className="grid gap-3.5">{field}<Button type="submit" className="min-h-14" disabled={form.processing}>{button[way]}</Button></form>
            )}
            {others.length > 0 && <div className="mt-4"><p className="text-mute">Another way</p><div className="mt-1.5 flex flex-wrap gap-2.5">{others.map((w) => <Button key={w} quiet onClick={() => router.visit(`/second-step?way=${w}`)}>{asks[w].other}</Button>)}</div></div>}
            <button type="button" onClick={signOut} className="mt-3 min-h-11 font-semibold underline underline-offset-4">Sign out</button>
        </Door>
    );
}
