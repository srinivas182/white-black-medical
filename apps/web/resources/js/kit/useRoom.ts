import type { RoomState } from '@bwm/domain/room';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ask } from './ask';
import type { Message } from './ui';

const every = 3000;

/** The room on this page. It asks again by itself, and each step gives the whole room back. */
export function useRoom<T extends { state: RoomState }>(base: string, first: T) {
    const [room, setRoom] = useState(first);
    const [message, setMessage] = useState<Message | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [away, setAway] = useState(false);
    const steps = useRef(0);
    const over = room.state === 'over' || room.state === 'closed';

    useEffect(() => {
        if (over) return;
        let timer = 0;
        let stop = false;
        const look = async () => {
            const step = steps.current;
            const got = await ask<{ room: T }>('GET', `${base}/now`);
            if (stop) return;
            setAway(!got.ok);
            // An older answer must not take the place of a step that was made meanwhile.
            if (got.ok && step === steps.current) setRoom(got.data.room);
            timer = window.setTimeout(look, document.hidden ? every * 3 : every);
        };
        timer = window.setTimeout(look, every);
        return () => { stop = true; window.clearTimeout(timer); };
    }, [base, over]);

    const step = useCallback(async (path: string, body: Record<string, unknown> | FormData = {}): Promise<boolean> => {
        steps.current++;
        setBusy(true); setErrors({}); setMessage(null);
        const got = await ask<{ room?: T; message?: Message }>('POST', `${base}/${path}`, body);
        steps.current++;
        setBusy(false);
        if (got.ok) { if (got.data.room) setRoom(got.data.room); if (got.data.message) setMessage(got.data.message); } else { setErrors(got.errors); setMessage(got.message); }
        return got.ok;
    }, [base]);

    return { room, step, message, errors, busy, away, fixed: (field: string) => setErrors(({ [field]: _, ...rest }) => rest) };
}
