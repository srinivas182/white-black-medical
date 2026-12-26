import { t } from '@bwm/domain/words';
import { ApiError, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { Button, Card, Door, Field, T, useSession } from '@bwm/mobile';
import { ShieldCheck } from '@bwm/mobile/icons';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { ActivityIndicator } from 'react-native';
import { DateBoxes, iso } from './parts';

/** Phone numbers change hands. Once per phone, the birth date keeps the next owner of a number out. */
export function BirthDate({ children }: { children: ReactNode }) {
    const { api, signOut } = useSession();
    const [door, setDoor] = useState<{ open: boolean; own: boolean } | null>(null);
    const [date, setDate] = useState({ d: '', m: '', y: '' });
    const [message, setMessage] = useState<Message | null>(null);
    const [error, setError] = useState('');
    const [stuck, setStuck] = useState(false);
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const step = useCallback(async (work: () => Promise<{ open: boolean; own: boolean }>) => {
        setBusy(true); setMessage(null); setError('');
        try { setDoor(await work()); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (e.fields.birth_date) setError(e.fields.birth_date); else setMessage(e.fields.code ? { kind: 'stopped', title: t`Not yet`, text: e.fields.code } : e.shown);
        } finally { setBusy(false); }
    }, [signOut]);
    // Only at the start: a new sign-in shows a new gate.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { void step(() => api.door()); }, []);
    if (door?.open) return children;
    if (!door) return message ? <Door icon={ShieldCheck} title={t`One moment`} text={t`We could not reach the server.`} message={message}><Button label={t`Try again`} busy={busy} onPress={() => void step(() => api.door())} /><Button quiet label={t`Sign out`} onPress={() => void signOut()} /></Door> : <ActivityIndicator size="large" color={ink.menu} accessibilityLabel={t`One moment`} style={{ flex: 1 }} />;
    return (
        <Door icon={ShieldCheck} title={t`Is it really you?`} text={door.own ? t`Type your birth date. A phone number can change hands, your health story must not.` : t`Type the birth date of one person in your family here.`} message={message}>
            <DateBoxes label={door.own ? t`Your birth date` : t`Birth date`} value={date} onChange={(c) => setDate((d) => ({ ...d, ...c }))} error={error} />
            <Button label={t`Open`} busy={busy} onPress={() => void step(() => api.openDoor(iso(date)))} />
            {!stuck && <Button quiet label={t`I cannot get in`} onPress={() => setStuck(true)} />}
            {stuck && (
                <>
                    <Card title={t`My date does not work`} note={t`Go to the desk of your centre with your ID. They give you 8 numbers.`}>
                        <Field label={t`Code from the desk`} keyboardType="number-pad" maxLength={11} value={code} onChangeText={setCode} />
                        <Button quiet label={t`Use this code`} busy={busy} onPress={() => void step(() => api.doorCode(code))} />
                    </Card>
                    <Card title={t`This number is new to me`}><T>{t`Somebody else had it before you. Sign in on our website and tap I cannot get in. After 7 days you start with your own empty page.`}</T></Card>
                </>
            )}
            <Button quiet label={t`Sign out`} onPress={() => void signOut()} />
        </Door>
    );
}
