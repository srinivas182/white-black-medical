import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { Eye, EyeOff, Fingerprint } from 'lucide-react';
import { useState } from 'react';
import { canPasskey, showKey } from './passkey';
import { Button, Field, Notice, type Message } from './ui';

/** A password with a button to see it: fewer mistakes on a small keyboard. */
export function Secret({ value, set, error, isNew, label, focus = true }: { value: string; set: (v: string) => void; error?: string; /** A new one, so the browser offers a strong one. */ isNew?: boolean; label?: string; focus?: boolean }) {
    const [seen, setSeen] = useState(false);
    return (
        <Field label={label ?? t`Password`} htmlFor="password" error={error}>
            <span className="flex items-stretch gap-2"><input id="password" type={seen ? 'text' : 'password'} autoComplete={isNew ? 'new-password' : 'current-password'} autoCapitalize="none" spellCheck={false} autoFocus={focus} className="!text-xl" value={value} onChange={(e) => set(e.target.value)} />
                <button type="button" aria-pressed={seen} aria-label={t`Show the password`} onClick={() => setSeen(!seen)} className="grid w-14 shrink-0 place-items-center rounded-2xl border-[1.5px] border-line">{seen ? <EyeOff size={22} aria-hidden /> : <Eye size={22} aria-hidden />}</button></span>
        </Field>
    );
}

/** Fingerprint, face or the lock of the device. Not shown where the browser cannot do it. */
export function KeyButton({ path }: { path: string }) {
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    if (!canPasskey()) return null;
    const go = async () => {
        setBusy(true); setMessage(null);
        const done = await showKey(`${path}/options`);
        setBusy(false);
        if ('answer' in done) router.post(path, { answer: done.answer }); else setMessage(done.message);
    };
    return <><Notice message={message} /><Button quiet icon={Fingerprint} className="w-full" disabled={busy} onClick={() => void go()}>{t`Fingerprint or face`}</Button></>;
}
