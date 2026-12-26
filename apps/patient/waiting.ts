import { t } from '@bwm/domain/words';
import { ApiError, type Api } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { useSession } from '@bwm/mobile';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { forget, read, write } from './pocket';

export type Waiting<T> = T & { key: string; at: string; /** Why the server did not take it. */ no: string | null };
interface Kept<P, T> { page: P | null; waiting: Waiting<T>[] }
export interface Pocket<P, T> {
    /** Name of the file on the phone. */ name: string;
    load: (api: Api) => Promise<P>;
    send: (api: Api, tap: T & { key: string; at: string }) => Promise<unknown>;
    /** Only what has to work without internet. Null: nothing of it stays on the phone. */ keep: (page: P) => P | null;
}
/** No line, a broken line, or our server has a bad moment: nothing is wrong with the tap itself. */
const later = (e: unknown): boolean => e instanceof ApiError && (e.status === 0 || e.status === 429 || e.status >= 500);
/** Names of everything that a phone can keep. All of it goes when somebody signs out. */
export const pockets = ['home', 'therapy'] as const;
export const somethingWaits = (name: string): boolean => (read<{ waiting: { no: string | null }[] }>(name)?.waiting ?? []).some((w) => !w.no);

/** A page that also works without internet. A tap is kept first, shown at once, and sent later in the same order. */
export function useWaiting<P, T extends object>(pocket: Pocket<P, T>) {
    const { api, signOut } = useSession();
    const [kept, setKept] = useState<Kept<P, T>>(() => read<Kept<P, T>>(pocket.name) ?? { page: null, waiting: [] });
    const [offline, setOffline] = useState(false);
    const [busy, setBusy] = useState(true);
    const [told, setTold] = useState<ApiError['shown'] | null>(null);
    const now = useRef(kept);
    const sending = useRef(false);
    const save = useCallback((next: Partial<Kept<P, T>>): boolean => {
        now.current = { ...now.current, ...next };
        setKept(now.current);
        const page = now.current.page && pocket.keep(now.current.page);
        if (!page && !now.current.waiting.length) { forget(pocket.name); return true; }
        return write(pocket.name, { page, waiting: now.current.waiting });
    }, [pocket]);
    /** A yes, a no or a stop is never kept for later. So `loud` says when it did not arrive. */
    const run = useCallback(async (work: () => Promise<P>, loud = true): Promise<boolean> => {
        try { save({ page: await work() }); setOffline(false); setTold(null); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (later(e)) { setOffline(true); if (loud) setTold({ kind: 'failed', title: t`This was not sent`, text: t`It did not arrive. Tap it again when you have internet.` }); else if (!now.current.page) setTold(e.shown); } else setTold(e.shown);
            return false;
        }
    }, [save, signOut]);
    const again = useCallback(async () => {
        if (sending.current) return;
        sending.current = true; setBusy(true);
        try {
            for (const tap of now.current.waiting.filter((w) => !w.no)) {
                try { await pocket.send(api, tap); save({ waiting: now.current.waiting.filter((w) => w.key !== tap.key) }); } catch (e) {
                    if (later(e) || (e instanceof ApiError && e.signedOut)) { setOffline(true); break; }
                    save({ waiting: now.current.waiting.map((w) => (w.key === tap.key ? { ...w, no: e instanceof ApiError ? e.shown.text : t`It could not be sent.` } : w)) });
                }
            }
            await run(() => pocket.load(api), false);
        } finally { sending.current = false; setBusy(false); }
    }, [api, pocket, run, save]);
    useEffect(() => {
        void again();
        const timer = setInterval(() => { if (now.current.waiting.some((w) => !w.no)) void again(); }, 20_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        return () => { clearInterval(timer); awake.remove(); };
    }, [again]);
    const tap = async (said: T) => {
        setTold(null);
        // First kept, then sent: also when the phone dies in between.
        if (!save({ waiting: [...now.current.waiting, { ...said, key: newKey(), at: new Date().toISOString(), no: null }] })) setTold({ kind: 'failed', title: t`This phone is full`, text: t`We could not keep it. Make some room and tap again.` });
        else await again();
    };
    return { page: kept.page, waiting: kept.waiting.filter((w) => !w.no), refused: kept.waiting.filter((w) => w.no), offline, busy, told, again, tap, run, drop: (key: string) => save({ waiting: now.current.waiting.filter((w) => w.key !== key) }) };
}
