import { ApiError } from '@bwm/api';
import type { HomePage, Tick } from '@bwm/domain/home-care';
import { newKey } from '@bwm/domain/bill';
import { useSession } from '@bwm/mobile';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { forget, read, write } from './pocket';

interface Waiting extends Tick { list: string; /** Why the server did not take it. */ no: string | null }
interface Kept { page: HomePage | null; waiting: Waiting[] }
/** No line, a broken line, or our server has a bad moment: nothing is wrong with the tap itself. */
const later = (e: unknown): boolean => e instanceof ApiError && (e.status === 0 || e.status === 429 || e.status >= 500);

/** The lists at home. A tap without internet is kept, shown at once, and sent later. */
export function useHome() {
    const { api, signOut } = useSession();
    const [kept, setKept] = useState<Kept>(() => read<Kept>('home') ?? { page: null, waiting: [] });
    const [offline, setOffline] = useState(false);
    const [busy, setBusy] = useState(true);
    const [told, setTold] = useState<ApiError['shown'] | null>(null);
    const now = useRef(kept);
    const sending = useRef(false);
    const save = useCallback((next: Partial<Kept>): boolean => {
        now.current = { ...now.current, ...next };
        setKept(now.current);
        // Only what somebody helps with has to work without internet. The rest does not stay on the phone.
        const page = now.current.page && { ...now.current.page, given: [], people: [] };
        if (!page?.helping.length && !now.current.waiting.length) { forget('home'); return true; }
        return write('home', { page, waiting: now.current.waiting });
    }, []);
    const run = useCallback(async (work: () => Promise<{ home: HomePage }>): Promise<boolean> => {
        try { save({ page: (await work()).home }); setOffline(false); setTold(null); return true; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (later(e)) { setOffline(true); if (!now.current.page) setTold(e.shown); } else setTold(e.shown);
            return false;
        }
    }, [save, signOut]);
    const again = useCallback(async () => {
        if (sending.current) return;
        sending.current = true; setBusy(true);
        try {
            // In the order in which they were tapped.
            for (const { list, no: _, ...tick } of now.current.waiting.filter((w) => !w.no)) {
                try { await api.tickHome(list, tick); save({ waiting: now.current.waiting.filter((w) => w.key !== tick.key) }); } catch (e) {
                    if (later(e) || (e instanceof ApiError && e.signedOut)) { setOffline(true); break; }
                    save({ waiting: now.current.waiting.map((w) => (w.key === tick.key ? { ...w, no: e instanceof ApiError ? e.shown.text : 'It could not be sent.' } : w)) });
                }
            }
            await run(() => api.homeCare());
        } finally { sending.current = false; setBusy(false); }
    }, [api, run, save]);
    useEffect(() => {
        void again();
        const timer = setInterval(() => { if (now.current.waiting.some((w) => !w.no)) void again(); }, 20_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        return () => { clearInterval(timer); awake.remove(); };
    }, [again]);
    const tick = async (list: string, said: Omit<Tick, 'key' | 'at'>) => {
        const made = { ...said, key: newKey(), at: new Date().toISOString() };
        // First kept, then sent: also when the phone dies in between.
        if (!save({ waiting: [...now.current.waiting, { ...made, list, no: null }] })) setTold({ kind: 'failed', title: 'This phone is full', text: 'We could not keep it. Make some room and tap again.' });
        else await again();
    };
    return { page: kept.page, waiting: kept.waiting.filter((w) => !w.no), refused: kept.waiting.filter((w) => w.no), offline, busy, told, again, tick, run, drop: (key: string) => save({ waiting: now.current.waiting.filter((w) => w.key !== key) }) };
}
