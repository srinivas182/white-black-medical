import { ApiError, type Message } from '@bwm/api';
import { useSession } from '@bwm/mobile';
import { useState } from 'react';

export type Api = ReturnType<typeof useSession>['api'];

/** One step that the server may refuse: words for the person, and what is wrong in each field. */
export function useStep() {
    const { api, signOut } = useSession();
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const step = async <R,>(work: (api: Api) => Promise<R>, done?: Message): Promise<R | null> => {
        setWorking(true); setTold(null); setErrors({});
        try { const r = await work(api); setTold(done ?? null); return r; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else { setTold(e.shown); setErrors(e.fields); }
            return null;
        } finally { setWorking(false); }
    };
    /** Repaired by the person: the red words go away at once. */
    const fixed = (field: string) => setErrors(({ [field]: _, ...rest }) => rest);
    return { told, working, errors, step, fixed };
}
