import { router, useForm } from '@inertiajs/react';
import { Check, Mail, Trash2 } from 'lucide-react';
import { Door } from '@/kit/Door';
import { Button, Field } from '@/kit/ui';

/** Add an email as a second way to sign in. The phone number stays. */
export default function MyEmail({ now, sentTo, on, team, testCode }: { now: string | null; sentTo: string | null; on: boolean; team: boolean; testCode: string | null }) {
    const mail = useForm({ email: '' });
    const code = useForm({ code: '' });
    return (
        <Door icon={Mail} title="Sign in by email too" text={now ? `You can sign in with ${now} or with your phone number.` : 'Add an email address. Your phone number keeps working.'}>
            {!on ? <p className="rounded-2xl bg-k-tint p-4">We cannot send emails yet. Use your phone number for now.</p> : sentTo ? (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); code.post('/email/code', { onFinish: () => code.reset() }); }}>
                    <p>{team ? 'This is a test system, so no email is sent. Type the test code of your team.' : `We sent 6 numbers to ${sentTo}. Look in the spam folder too.`}</p>
                    {testCode && <p className="rounded-2xl bg-[#fff1cf] p-4">Test system, no email is sent. Your code is <b className="num text-xl" data-testid="code">{testCode}</b></p>}
                    <Field label="Code" htmlFor="code" error={code.errors.code}><input id="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="num !text-3xl tracking-[0.3em]" value={code.data.code} onChange={(e) => code.setData('code', e.target.value.replace(/\D/g, ''))} /></Field>
                    <Button type="submit" icon={Check} className="min-h-14" disabled={code.processing}>Save this email</Button>
                    <Button quiet onClick={() => router.post('/email/other')}>Another address</Button>
                </form>
            ) : (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); mail.post('/email'); }}>
                    <Field label={now ? 'Another email' : 'Email'} htmlFor="email" error={mail.errors.email}><input id="email" type="email" autoComplete="email" autoCapitalize="none" placeholder="name@example.com" className="!text-xl" value={mail.data.email} onChange={(e) => mail.setData('email', e.target.value)} /></Field>
                    <Button type="submit" className="min-h-14" disabled={mail.processing}>Send me a code</Button>
                    {now && <Button quiet icon={Trash2} onClick={() => router.delete('/email')}>Take the email out</Button>}
                </form>
            )}
            <a href="/my-sign-in" className="mt-5 inline-flex min-h-11 min-w-11 items-center font-semibold underline underline-offset-4">Back</a>
        </Door>
    );
}
