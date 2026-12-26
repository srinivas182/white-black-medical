import { t } from '@bwm/domain/words';
import type { Api, ApiError, Message } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import type { RoomLine, RoomState } from '@bwm/domain/room';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { Image, View } from 'react-native';
import { Send } from './icons';
import { Button, Card, Field, T } from './parts';
import { useSession } from './session';

const every = 3000;

/** The room of an online visit. It asks again by itself, and each step gives the whole room back. */
export function useRoomNow<R extends { state: RoomState }>(look: (api: Api) => Promise<{ room: R }>, refused?: (e: ApiError) => boolean) {
    const { api, signOut } = useSession();
    const [room, setRoom] = useState<R | null>(null);
    const [told, setTold] = useState<Message | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [working, setWorking] = useState(false);
    const now = useRef({ look, refused, signOut });
    now.current = { look, refused, signOut };
    const steps = useRef(0);
    const over = room?.state === 'over' || room?.state === 'closed';

    const wrong = useCallback(async (e: unknown, loud: boolean) => {
        const known = e as ApiError;
        if (typeof known?.shown !== 'object') throw e;
        if (known.signedOut) await now.current.signOut();
        else if (!now.current.refused?.(known) && loud) { setTold(known.shown); setErrors(known.fields); }
    }, []);

    useEffect(() => {
        if (over) return;
        let stop = false;
        let timer: ReturnType<typeof setTimeout>;
        let first = true;
        const ask = async () => {
            const step = steps.current;
            try { const got = await now.current.look(api); if (!stop && step === steps.current) setRoom(got.room); } catch (e) { if (!stop) await wrong(e, first); }
            first = false;
            if (!stop) timer = setTimeout(() => void ask(), every);
        };
        void ask();
        return () => { stop = true; clearTimeout(timer); };
    }, [api, over, wrong]);

    const step = async (work: (api: Api) => Promise<{ room?: R; message?: Message } | undefined>): Promise<boolean> => {
        steps.current++;
        setWorking(true); setTold(null); setErrors({});
        try { const got = await work(api); if (got?.room) setRoom(got.room); if (got?.message) setTold(got.message); return true; } catch (e) { await wrong(e, true); return false; } finally { steps.current++; setWorking(false); }
    };
    const fixed = (field: string) => setErrors(({ [field]: _, ...rest }) => rest);
    return { room, told, errors, working, step, fixed };
}

function Photo({ line, open }: { line: RoomLine; open: () => Promise<{ picture: string }> }) {
    const [shown, setShown] = useState<{ uri: string; ratio: number } | null>(null);
    const [busy, setBusy] = useState(false);
    const load = async () => { setBusy(true); try { const { picture } = await open(); Image.getSize(picture, (w, h) => setShown({ uri: picture, ratio: w / h }), () => setShown({ uri: picture, ratio: 1 })); } catch { /* The button stays, so the person can try again. */ } finally { setBusy(false); } };
    return shown ? <Image source={{ uri: shown.uri }} accessibilityLabel={t`Photo, ${line.time}`} style={{ width: 240, maxWidth: '100%', aspectRatio: shown.ratio, borderRadius: 14 }} resizeMode="contain" /> : <Button quiet busy={busy} label={t`Photo of ${line.time}, open it`} onPress={() => void load()} />;
}

/** Messages of one online visit. A photo is loaded only when somebody taps it: data costs money. */
export function RoomTalk({ lines, mayWrite, other, working, error, onSend, photo, children }: { lines: RoomLine[]; mayWrite: boolean; other: string; working: boolean; error?: string; onSend: (words: string, key: string) => Promise<boolean>; photo: (id: string) => Promise<{ picture: string }>; children?: ReactNode }) {
    const [words, setWords] = useState('');
    const key = useRef(newKey());
    const send = async () => { if (await onSend(words, key.current)) { setWords(''); key.current = newKey(); } };
    return (
        <Card title={t`Messages and photos`} note={t`They stay in the file.`}>
            {lines.length === 0 && <T>{mayWrite ? t`Write to ${other}.` : t`Nothing was written.`}</T>}
            {lines.map((l) => (
                <View key={l.id} style={{ alignSelf: l.mine ? 'flex-end' : 'flex-start', maxWidth: '88%', backgroundColor: l.mine ? areas.store.tint : '#f1f4fa', borderRadius: 18, padding: 12, gap: 6 }}>
                    {l.picture && <Photo line={l} open={() => photo(l.id)} />}
                    {!!l.words && <T style={{ color: ink.text }}>{l.words}</T>}
                    <T look="mute">{l.mine ? l.time : `${l.by}, ${l.time}`}</T>
                </View>
            ))}
            {mayWrite && <>
                <Field label={t`Your message`} value={words} onChangeText={setWords} multiline maxLength={2000} autoComplete="off" error={error} />
                {children}
                <Button icon={Send} label={t`Send`} busy={working} onPress={() => void send()} />
            </>}
        </Card>
    );
}
