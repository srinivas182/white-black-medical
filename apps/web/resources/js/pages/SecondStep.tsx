import { router, useForm } from '@inertiajs/react';
import { Check, Copy, ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Door } from '@/kit/Door';
import { signOut } from '@/kit/Shell';
import { Button, Field } from '@/kit/ui';

export default function SecondStep({ setup, recoveryCodes }: { setup: { secret: string; picture: string } | null; recoveryCodes: string[] | null }) {
    const form = useForm({ code: '' });
    const [copied, setCopied] = useState(false);
    const go = (e: FormEvent) => { e.preventDefault(); form.post(setup ? '/second-step/set-up' : '/second-step', { onFinish: () => form.reset() }); };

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

    return (
        <Door icon={ShieldCheck} title={setup ? 'Protect your patients' : 'Second step'} text={setup ? 'Staff sign in with two steps. Open an authenticator app, such as Google or Microsoft Authenticator, and scan the picture.' : 'Open your authenticator app and type the 6 numbers. A recovery code works too.'}>
            {setup && (
                <div className="mb-4 flex flex-wrap items-center gap-4 rounded-3xl bg-k-tint p-3">
                    <img src={setup.picture} alt="Picture to scan with the authenticator app" width={148} height={148} className="rounded-2xl bg-white p-2" />
                    <div className="min-w-44 flex-1"><p className="font-semibold">Cannot scan? Type this key:</p><p className="mt-1 break-all" data-testid="secret">{setup.secret.match(/.{1,4}/g)?.join(' ')}</p></div>
                </div>
            )}
            <form onSubmit={go} noValidate className="grid gap-3.5">
                <Field label="Code from the app" htmlFor="code" error={form.errors.code}>
                    <input id="code" autoComplete="one-time-code" inputMode={setup ? 'numeric' : 'text'} autoFocus className="num !text-2xl tracking-widest" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                </Field>
                <div className="flex flex-wrap-reverse gap-2.5 *:flex-auto"><Button quiet onClick={signOut}>Sign out</Button><Button type="submit" disabled={form.processing}>{setup ? 'Turn on the second step' : 'Continue'}</Button></div>
            </form>
        </Door>
    );
}
