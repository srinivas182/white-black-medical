import { ApiError, type Message } from '@bwm/api';
import { useSession } from '@bwm/mobile';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { addPhoto } from './photo';
import { dropPhoto, keepPhoto, read, write } from './pocket';

type Said = Record<string, string | null | Record<string, string>>;
/** One thing that happened, with a key: however often it is sent, it counts once. */
export interface Step { key: string; crew: string; path: string; at: string; title: string; said: Said; photo: string | null; /** Why the server did not take it. A person has to look. */ no: string | null }
interface Steps { waiting: Step[]; refused: Step[]; /** Null: it is done, or kept. Else what to correct. */ send: (step: { crew: string; path: string; title: string; said: Said; photo: string | null }) => Promise<{ kept: boolean; answer: unknown }>; again: () => Promise<void>; drop: (key: string) => void }

const Context = createContext<Steps | null>(null);
export const useSteps = (): Steps => { const s = useContext(Context); if (!s) throw new Error('StepsProvider is missing.'); return s; };

/** Names a step. Nobody has to guess it, it only has to be another one each time. */
const newKey = (): string => 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));

async function form(step: Step, late: boolean): Promise<FormData> {
    const data = new FormData();
    data.append('key', step.key); data.append('at', step.at); data.append('late', late ? '1' : '0');
    for (const [name, value] of Object.entries(step.said)) {
        if (typeof value === 'string') data.append(name, value);
        else if (value) for (const [k, v] of Object.entries(value)) data.append(`${name}[${k}]`, v);
    }
    if (step.photo) await addPhoto(data, step.photo);
    return data;
}

/** No line, a broken line, or our server has a bad moment: nothing is wrong with the step itself. */
const later = (e: unknown): boolean => e instanceof ApiError && (e.status === 0 || e.status === 429 || e.status >= 500);

export function StepsProvider({ children }: { children: ReactNode }) {
    const { api, state } = useSession();
    const [list, setList] = useState<Step[]>(() => read<Step[]>('steps') ?? []);
    const now = useRef(list);
    const busy = useRef(false);
    const save = useCallback((next: Step[]): boolean => { now.current = next; setList(next); return write('steps', next); }, []);

    const again = useCallback(async () => {
        if (busy.current) return;
        busy.current = true;
        try {
            // In the order in which they happened.
            for (const step of now.current.filter((s) => !s.no)) {
                try {
                    await api.crewStep(step.crew, step.path, await form(step, true));
                    save(now.current.filter((s) => s.key !== step.key));
                    if (step.photo) dropPhoto(step.photo);
                } catch (e) {
                    // Signed out: it waits until the same person is back.
                    if (later(e) || (e instanceof ApiError && e.signedOut)) return;
                    save(now.current.map((s) => (s.key === step.key ? { ...s, no: e instanceof ApiError ? e.shown.text : 'The phone could not read it any more.' } : s)));
                }
            }
        } finally { busy.current = false; }
    }, [api, save]);

    const some = list.some((s) => !s.no);
    useEffect(() => {
        if (state !== 'in' || !some) return;
        const timer = setInterval(() => void again(), 20_000);
        const awake = AppState.addEventListener('change', (to) => { if (to === 'active') void again(); });
        void again();
        return () => { clearInterval(timer); awake.remove(); };
    }, [state, some, again]);

    const send = useCallback<Steps['send']>(async (made) => {
        const step: Step = { ...made, key: newKey(), at: new Date().toISOString(), no: null };
        try { return { kept: false, answer: await api.crewStep(step.crew, step.path, await form(step, false)) }; } catch (e) {
            if (!later(e)) throw e;
            const photo = step.photo ? await keepPhoto(step.photo, step.key).catch(() => null) : null;
            const lost: Message = { kind: 'failed', title: 'This phone is full', text: 'We could not keep the step. Make some room, or go where there is internet, and try again.' };
            if ((step.photo && !photo) || !save([...now.current, { ...step, photo }])) { save(now.current.filter((s) => s.key !== step.key)); throw new ApiError(507, lost); }
            return { kept: true, answer: null };
        }
    }, [api, save]);

    const drop = useCallback((key: string) => { const gone = now.current.find((s) => s.key === key); save(now.current.filter((s) => s.key !== key)); if (gone?.photo) dropPhoto(gone.photo); }, [save]);
    const value = useMemo(() => ({ waiting: list.filter((s) => !s.no), refused: list.filter((s) => s.no), send, again, drop }), [list, send, again, drop]);
    return <Context value={value}>{children}</Context>;
}
