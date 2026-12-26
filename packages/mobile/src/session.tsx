import { ApiError, createApi, type Api, type Message, type StoreLinks } from '@bwm/api';
import * as SecureStore from 'expo-secure-store';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';

/** The token stays in the safe of the phone. The browser preview has no safe, so there it is forgotten on reload. */
const safe = {
    read: async () => (Platform.OS === 'web' ? null : SecureStore.getItemAsync('token')),
    write: async (token: string | null) => {
        if (Platform.OS === 'web') return;
        // Only on this phone, only while it is unlocked, and never in a backup of the phone.
        if (token) await SecureStore.setItemAsync('token', token, { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY });
        else await SecureStore.deleteItemAsync('token');
    },
};

interface Session { api: Api; state: 'opening' | 'out' | 'in'; signIn: (token: string) => Promise<void>; signOut: () => Promise<void>; /** Made-up people on another system. Null: this app was built without it. */ look: null | (() => Promise<void>); /** Somebody looks around now. */ looking: boolean; ended: Message | null; /** This app is too old. Where the new one is. */ old: StoreLinks | null }
const SessionContext = createContext<Session | null>(null);

export function SessionProvider({ address, app, lookAddress, children }: { address: string; /** The system with made-up people. It is never the live one. */ lookAddress?: string; /** Name and version, such as patient/1.2.0. */ app: string; children: ReactNode }) {
    const token = useRef<string | null>(null);
    const [state, setState] = useState<Session['state']>('opening');
    const [ended, setEnded] = useState<Message | null>(null);
    const [old, setOld] = useState<StoreLinks | null>(null);
    const [looking, setLooking] = useState(false);
    const api = useMemo(() => createApi({ address: looking && lookAddress ? lookAddress : address, app, token: () => token.current, onOld: setOld }), [address, app, looking, lookAddress]);

    useEffect(() => {
        void safe.read().catch(() => null).then((saved) => { token.current = saved; setState(saved ? 'in' : 'out'); });
    }, []);

    const keep = useCallback(async (next: string | null) => { token.current = next; await safe.write(next); setState(next ? 'in' : 'out'); }, []);
    const value = useMemo<Session>(() => ({
        api, state, ended, old,
        signIn: async (t) => { setEnded(null); await keep(t); },
        signOut: async () => {
            // Without internet the phone still forgets the token. The server ends it later by itself.
            const call = api.signOut().catch((e: unknown) => { if (e instanceof ApiError && e.signedOut) setEnded(e.shown); });
            await Promise.race([call, new Promise((r) => setTimeout(r, 3000))]);
            await keep(null);
            setLooking(false);
        },
        looking,
        look: !lookAddress ? null : async () => {
            const { token: made } = await createApi({ address: lookAddress, app, token: () => null }).lookAround(app.startsWith('care') ? 'care' : 'patient');
            setEnded(null); setLooking(true);
            // Not into the safe of the phone: after a restart the app is the real one again.
            token.current = made; setState('in');
        },
    }), [api, state, ended, old, keep, looking, lookAddress, app]);

    return <SessionContext value={value}>{children}</SessionContext>;
}

export function useSession(): Session {
    const session = useContext(SessionContext);
    if (!session) throw new Error('SessionProvider is missing.');
    return session;
}

/** Loads something for a screen, with a message and a way to try again. */
export function useLoad<T>(load: (api: Api) => Promise<T>, onError?: (e: ApiError) => boolean) {
    const { api, signOut } = useSession();
    const [data, setData] = useState<T | null>(null);
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(true);
    const now = useRef({ load, onError, signOut });
    now.current = { load, onError, signOut };

    const again = useCallback(async () => {
        setBusy(true);
        try {
            setData(await now.current.load(api));
            setMessage(null);
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await now.current.signOut();
            else if (!now.current.onError?.(e)) setMessage(e.shown);
        } finally {
            setBusy(false);
        }
    }, [api]);
    useEffect(() => { void again(); }, [again]);
    return { data, setData, message, busy, again };
}
