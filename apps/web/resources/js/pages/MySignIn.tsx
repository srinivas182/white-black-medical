import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Check, Fingerprint, KeyRound, Laptop, Mail, ShieldCheck, Trash2, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Door } from '@/kit/Door';
import { canPasskey, makeKey } from '@/kit/passkey';
import { Secret } from '@/kit/SignInParts';
import { Button, Notice, type Message } from '@/kit/ui';

interface Props { password: boolean; least: number; keys: { id: string; name: string; last: string | null }[]; devices: { id: string; name: string; last: string; here: boolean }[]; app: boolean; email: string | null; works: boolean; /** A proof of the last ten minutes is there. */ sure: boolean }

function Part({ icon: Icon, title, state, children }: { icon: LucideIcon; title: string; state?: string; children?: ReactNode }) {
    return (
        <section className="rounded-3xl border-[1.5px] border-line p-4">
            <div className="flex items-center gap-3"><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-k-tint text-k-ink"><Icon size={22} aria-hidden /></span><div><h2 className="text-xl">{title}</h2>{state && <p className="text-mute">{state}</p>}</div></div>
            {children && <div className="mt-3 grid gap-2.5">{children}</div>}
        </section>
    );
}

export default function MySignIn({ password, least, keys, devices, app, email, works, sure }: Props) {
    const fresh = useForm({ password: '' });
    const own = useForm({ password: '' });
    const [change, setChange] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const add = async () => {
        setBusy(true); setMessage(null);
        const done = await makeKey('/my-sign-in/keys/options');
        setBusy(false);
        if ('answer' in done) router.post('/my-sign-in/keys', { answer: done.answer }); else setMessage(done.message);
    };
    return (
        <Door icon={KeyRound} title={t`My sign-in`} text={works ? t`At work you show two different things: your password, and a code or your app. Fingerprint or face is enough alone.` : t`Choose what is easy for you. A code to your phone always works.`}>
            <Notice message={message} />
            <div className="grid gap-3">
                {!sure && (password ? (
                    <form noValidate className="grid gap-3 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); fresh.post('/my-sign-in/sure', { onFinish: () => fresh.reset() }); }}>
                        <p>{t`To change something here, type your password first.`}</p>
                        <Secret focus={false} value={fresh.data.password} set={(v) => fresh.setData('password', v)} error={fresh.errors.password} />
                        <Button type="submit" disabled={fresh.processing}>{t`Continue`}</Button>
                    </form>
                ) : <p className="rounded-3xl bg-k-tint p-4">{t`To change something here, sign out and sign in again. Then you have ten minutes.`}</p>)}
                <Part icon={KeyRound} title={t`Password`} state={password ? t`You have one` : t`You have none yet`}>
                    {sure && (change ? (
                        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); own.put('/my-sign-in/password', { onSuccess: (page) => { if ((page.props.message as Message | null)?.kind === 'done') { own.reset(); setChange(false); } } }); }}>
                            <p>{t`Three or four words that only you put together are strong and easy to remember.`}</p>
                            <Secret isNew label={t`New password, ${least} letters or more`} value={own.data.password} set={(v) => own.setData('password', v)} error={own.errors.password} />
                            <Button type="submit" icon={Check} disabled={own.processing}>{t`Save the password`}</Button>
                        </form>
                    ) : <Button quiet onClick={() => setChange(true)}>{password ? t`Choose a new password` : t`Choose a password`}</Button>)}
                </Part>
                <Part icon={Fingerprint} title={t`Fingerprint or face`} state={t`It stays on your device. We never get a picture of it.`}>
                    {keys.map((k) => <p key={k.id} className="flex items-center justify-between gap-3"><span>{k.name}<br /><span className="text-mute">{k.last ? t`Last used ${k.last}` : t`Not used yet`}</span></span>{sure && <Button quiet icon={Trash2} aria-label={t`Take ${k.name} out`} onClick={() => router.delete(`/my-sign-in/keys/${k.id}`)}>{t`Take out`}</Button>}</p>)}
                    {sure && (canPasskey() ? <Button quiet icon={Fingerprint} disabled={busy} onClick={() => void add()}>{t`Add this device`}</Button> : <p className="text-mute">{t`This browser cannot do it.`}</p>)}
                </Part>
                <Part icon={Mail} title={t`Email`} state={email ?? t`You have none yet`}><Button quiet onClick={() => router.visit('/email')}>{email ? t`Change the email` : t`Add an email`}</Button></Part>
                {works && <Part icon={ShieldCheck} title={t`Authenticator app`} state={app ? t`It is connected` : t`Not connected. HQ and owners need it.`} />}
                {devices.length > 0 && <Part icon={Laptop} title={t`My own devices`} state={t`Here the password is enough.`}>
                    {devices.map((d) => <p key={d.id} className="flex items-center justify-between gap-3"><span>{d.name}{d.here && <b> {t`(this one)`}</b>}<br /><span className="text-mute">{t`Last used ${d.last}`}</span></span><Button quiet icon={Trash2} aria-label={t`Forget ${d.name}`} onClick={() => router.delete(`/my-sign-in/devices/${d.id}`)}>{t`Forget`}</Button></p>)}
                </Part>}
            </div>
            <a href="/start" className="mt-4 inline-flex min-h-11 min-w-11 items-center font-semibold underline underline-offset-4">{t`Back`}</a>
        </Door>
    );
}
